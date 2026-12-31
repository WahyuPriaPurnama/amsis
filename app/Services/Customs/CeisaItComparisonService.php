<?php

namespace App\Services\Customs;

use Illuminate\Support\Collection;

class CeisaItComparisonService
{
    private const NUMERIC_EPSILON = 0.01;
    private const MIN_VALID_YEAR = 1990;
    private const MAX_VALID_YEAR = 2100;

    /**
     * @param  Collection<int, array<string, mixed>>  $ceisaHeaders  Dari CEISA (HEADER)
     * @param  Collection<int, array<string, mixed>>  $ceisaBarang   Dari CEISA (BARANG)
     * @param  Collection<int, array<string, mixed>>  $smartOneRows  Dari SmartOne (Laporan Pemasukan, Sheet1)
     * @return array<int, array<string, mixed>>
     */
    public function compare(Collection $ceisaHeaders, Collection $ceisaBarang, Collection $smartOneRows): array
    {
        $findings = [];

        $ceisaByAju = $ceisaHeaders->groupBy(fn(array $h) => trim((string) ($h['nomor_aju'] ?? '')));
        $s1ByAju = $smartOneRows->groupBy(fn(array $r) => trim((string) ($r['nomor_aju'] ?? '')));

        $matchedAjus = $ceisaByAju->keys()
            ->intersect($s1ByAju->keys())
            ->filter(fn($aju) => (string) $aju !== '')
            ->flip();

        $docByAju = $ceisaByAju->map(fn(Collection $rows) => $rows->first()['nomor_daftar'] ?? null);

        $this->appendPresenceFindings($findings, $ceisaHeaders, $smartOneRows, $ceisaByAju, $s1ByAju);
        $this->appendDateFindings($findings, $ceisaByAju, $s1ByAju, $matchedAjus);
        $this->appendQuantityAndWeightFindings($findings, $ceisaHeaders, $ceisaBarang, $smartOneRows, $docByAju, $matchedAjus);
        $this->appendUnitFindings($findings, $ceisaBarang, $smartOneRows);

        return $findings;
    }

    private function appendPresenceFindings(
        array &$findings,
        Collection $ceisaHeaders,
        Collection $smartOneRows,
        Collection $ceisaByAju,
        Collection $s1ByAju
    ): void {
        $s1DocsNorm = $this->indexNormalizedDocs($smartOneRows, 'nomor_dokumen');
        $ceisaDocsNorm = $this->indexNormalizedDocs($ceisaHeaders, 'nomor_daftar');

        // 1a. Ada di CEISA (HEADER), tidak ada di SmartOne (potensi bypass)
        $missingInS1 = $ceisaHeaders
            ->filter(function (array $hdr) use ($s1ByAju, $s1DocsNorm): bool {
                $aju = trim((string) ($hdr['nomor_aju'] ?? ''));
                $daftar = $this->normalizeDocNumber((string) ($hdr['nomor_daftar'] ?? ''));

                return ! $this->hasKey($s1ByAju, $aju) && ! $this->hasKey($s1DocsNorm, $daftar);
            })
            ->unique(fn(array $h) => trim((string) ($h['nomor_aju'] ?? '')));

        foreach ($missingInS1 as $hdr) {
            $findings[] = $this->makeFinding(
                'CEISA_NOT_IN_SMARTONE',
                'Ada di CEISA (HEADER), tidak ada di SmartOne (potensi bypass)',
                $hdr['nomor_aju'] ?? null,
                $hdr['kode_dokumen'] ?? null,
                $hdr['nomor_daftar'] ?? null,
                null,
                sprintf('Tanggal daftar CEISA: %s | Netto: %.2f', $hdr['tanggal_daftar'] ?? '-', (float) ($hdr['netto'] ?? 0)),
                'TEMUAN'
            );
        }

        // 1b. Ada di SmartOne (Laporan Pemasukan), tidak ada di CEISA (ekstra / beda export)
        $missingInCeisa = $smartOneRows
            ->filter(function (array $row) use ($ceisaByAju, $ceisaDocsNorm): bool {
                $aju = trim((string) ($row['nomor_aju'] ?? ''));
                $doc = $this->normalizeDocNumber((string) ($row['nomor_dokumen'] ?? ''));

                return ! $this->hasKey($ceisaByAju, $aju) && ! $this->hasKey($ceisaDocsNorm, $doc);
            })
            ->unique(fn(array $r) => trim((string) ($r['nomor_aju'] ?? '')));

        foreach ($missingInCeisa as $row) {
            $findings[] = $this->makeFinding(
                'SMARTONE_NOT_IN_CEISA',
                'Ada di SmartOne (Laporan Pemasukan), tidak ada di CEISA (ekstra / beda export)',
                $row['nomor_aju'] ?? null,
                $row['kode_dokumen'] ?? null,
                $row['nomor_dokumen'] ?? null,
                $row['kode_satuan'] ?? null,
                sprintf('Tanggal SmartOne: %s | Netto: %.2f', $row['tanggal_dokumen'] ?? '-', (float) ($row['netto'] ?? 0)),
                'TEMUAN'
            );
        }

        // 1c. Key mismatch: AJU sama tetapi Nomor Daftar / Nomor Dokumen berbeda
        foreach ($ceisaByAju as $aju => $cRows) {
            $ajuKey = (string) $aju;
            if ($ajuKey === '' || ! $s1ByAju->has($ajuKey)) {
                continue;
            }

            $cDaftar = $this->normalizeDocNumber((string) ($cRows->first()['nomor_daftar'] ?? ''));
            $sDoc = $this->normalizeDocNumber((string) ($s1ByAju->get($ajuKey)->first()['nomor_dokumen'] ?? ''));

            if ($cDaftar !== '' && $sDoc !== '' && $cDaftar !== $sDoc) {
                $findings[] = $this->makeFinding(
                    'DOC_NUMBER_MISMATCH',
                    'Nomor daftar/dokumen berbeda pada AJU sama',
                    $ajuKey,
                    $cRows->first()['kode_dokumen'] ?? null,
                    $cDaftar,
                    null,
                    sprintf('CEISA: %s vs SmartOne: %s', $cDaftar, $sDoc),
                    'TEMUAN'
                );
            }
        }
    }

    private function appendDateFindings(
        array &$findings,
        Collection $ceisaByAju,
        Collection $s1ByAju,
        Collection $matchedAjus
    ): void {
        $diffRows = [];

        foreach ($matchedAjus->keys() as $aju) {
            $ajuKey = (string) $aju;
            if ($ajuKey === '' || ! $ceisaByAju->has($ajuKey) || ! $s1ByAju->has($ajuKey)) {
                continue;
            }

            $cRows = $ceisaByAju->get($ajuKey);
            $sRows = $s1ByAju->get($ajuKey);

            $tglCeisa = $cRows->first()['tanggal_daftar'] ?? null;
            $tglS1 = $sRows->first()['tanggal_dokumen'] ?? null;

            if (! $this->isValidDate($tglCeisa) || ! $this->isValidDate($tglS1)) {
                continue;
            }

            $days = (int) abs((strtotime((string) $tglCeisa) - strtotime((string) $tglS1)) / 86400);
            if ($days > 0) {
                $diffRows[] = [
                    'aju'      => $ajuKey,
                    'kode_dok' => $cRows->first()['kode_dokumen'] ?? null,
                    'no_dok'   => $cRows->first()['nomor_daftar'] ?? null,
                    'ceisa'    => (string) $tglCeisa,
                    's1'       => (string) $tglS1,
                    'days'     => $days,
                ];
            }
        }

        $this->pushDateDiffFindings($findings, 'DATE_DIFF', 'Tanggal daftar berbeda', $diffRows);
    }

    private function appendQuantityAndWeightFindings(
        array &$findings,
        Collection $ceisaHeaders,
        Collection $ceisaBarang,
        Collection $smartOneRows,
        Collection $docByAju,
        Collection $matchedAjus
    ): void {
        // BC 4.0 NETTO (hanya AJU yang ada di kedua sistem + deteksi skala ~1000x / Ton)
        $ceisa40Netto = $this->sumByAju($ceisaHeaders->where('kode_dokumen', '40'), 'nomor_aju', 'netto');
        $s140Netto = $this->sumByAju($smartOneRows->where('kode_dokumen', '40'), 'nomor_aju', 'netto');
        $this->pushBc40NettoFindings($findings, $ceisa40Netto, $s140Netto, $docByAju, $matchedAjus);

        // BC 4.0 PCE
        $aju40Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '40');
        $this->pushNumericDiffFindings(
            $findings,
            'BC40_PCE_DIFF',
            'Selisih jumlah BC 4.0 (PCE)',
            $this->sumByAju($this->filterBarangByCodeAndUnit($ceisaBarang, $aju40Ceisa, 'PCE'), 'nomor_aju', 'jumlah_satuan'),
            $this->sumByAju($this->filterByCodeAndUnit($smartOneRows, 'kode_dokumen', '40', 'PCE'), 'nomor_aju', 'quantity'),
            $docByAju,
            $matchedAjus,
            '40',
            'PCE'
        );

        // BC 2.5 TNE
        $aju25Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '25');
        $ceisa25Tne = $this->sumByAju($this->filterBarangByCodeAndUnit($ceisaBarang, $aju25Ceisa, 'TNE'), 'nomor_aju', 'jumlah_satuan');
        $s125Tne = $this->sumByAju($this->filterByCodeAndUnit($smartOneRows, 'kode_dokumen', '25', 'TNE'), 'nomor_aju', 'quantity');

        if (! ($ceisa25Tne->isEmpty() && $s125Tne->isEmpty())) {
            $this->pushNumericDiffFindings($findings, 'BC25_TNE_DIFF', 'Selisih BC 2.5 satuan ton (TNE)', $ceisa25Tne, $s125Tne, $docByAju, $matchedAjus, '25', 'TNE');
        }

        // BC 4.1 (CT, PCE, Total Qty)
        $aju41Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '41');
        $ceisa41Barang = $ceisaBarang->filter(fn(array $r) => $aju41Ceisa->has(trim((string) ($r['nomor_aju'] ?? ''))));
        $s141 = $smartOneRows->where('kode_dokumen', '41');

        if ($ceisa41Barang->isEmpty() && $s141->isEmpty()) {
            return;
        }

        foreach (['CT' => 'BC41_CT_DIFF', 'PCE' => 'BC41_PCE_DIFF'] as $unit => $code) {
            $this->pushNumericDiffFindings(
                $findings,
                $code,
                "Selisih BC 4.1 satuan {$unit}",
                $this->sumByAju($ceisa41Barang->where('kode_satuan', $unit), 'nomor_aju', 'jumlah_satuan'),
                $this->sumByAju($s141->where('kode_satuan', $unit), 'nomor_aju', 'quantity'),
                $docByAju,
                $matchedAjus,
                '41',
                $unit
            );
        }

        $this->pushNumericDiffFindings(
            $findings,
            'BC41_QTY_DIFF',
            'Dokumen BC 4.1 dengan jumlah berbeda',
            $this->sumByAju($ceisa41Barang, 'nomor_aju', 'jumlah_satuan'),
            $this->sumByAju($s141, 'nomor_aju', 'quantity'),
            $docByAju,
            $matchedAjus,
            '41',
            null
        );
    }

    private function pushBc40NettoFindings(
        array &$findings,
        Collection $ceisaMap,
        Collection $s1Map,
        Collection $docByAju,
        Collection $matchedAjus
    ): void {
        $commonAjus = $ceisaMap->keys()
            ->intersect($s1Map->keys())
            ->filter(fn($aju) => $matchedAjus->has($aju));

        foreach ($commonAjus as $aju) {
            $ajuKey = (string) $aju;
            $cVal = (float) ($ceisaMap->get($ajuKey) ?? 0);
            $sVal = (float) ($s1Map->get($ajuKey) ?? 0);
            $diff = $cVal - $sVal;

            if (abs($diff) <= self::NUMERIC_EPSILON) {
                continue;
            }

            if ($sVal > 0 && $cVal >= 1000 && abs(($cVal / $sVal) - 1000) <= 200) {
                $findings[] = $this->makeFinding(
                    'BC40_NETTO_SCALE_DIFF',
                    'Indikasi skala/satuan berat BC 4.0 (~1000x / Ton)',
                    $ajuKey,
                    '40',
                    $docByAju->get($ajuKey),
                    'KGM',
                    sprintf('CEISA: %.2f vs SmartOne: %.2f (rasio %.2fx, selisih %.2f)', $cVal, $sVal, $cVal / $sVal, $diff),
                    'TEMUAN'
                );
            } else {
                $findings[] = $this->makeFinding(
                    'BC40_NETTO_DIFF',
                    'Selisih berat BC 4.0 (KGM)',
                    $ajuKey,
                    '40',
                    $docByAju->get($ajuKey),
                    'KGM',
                    sprintf('CEISA: %.2f vs SmartOne: %.2f (selisih %.2f)', $cVal, $sVal, $diff),
                    'TEMUAN'
                );
            }
        }
    }

    private function appendUnitFindings(array &$findings, Collection $ceisaBarang, Collection $smartOneRows): void
    {
        $satCeisa = $ceisaBarang->pluck('kode_satuan')->filter()->map(fn($u) => strtoupper(trim((string) $u)))->unique();
        $satS1 = $smartOneRows->pluck('kode_satuan')->filter()->map(fn($u) => strtoupper(trim((string) $u)))->unique();

        foreach ($satCeisa->diff($satS1)->values() as $unit) {
            $findings[] = $this->makeFinding(
                'UNIT_ONLY_CEISA',
                'Kode satuan hanya muncul di CEISA',
                null,
                null,
                null,
                $unit,
                "Satuan {$unit} hanya ada di CEISA",
                'TEMUAN'
            );
        }

        $emptyS1Units = $smartOneRows->filter(fn(array $r) => trim((string) ($r['kode_satuan'] ?? '')) === '');
        foreach ($emptyS1Units as $row) {
            $findings[] = $this->makeFinding(
                'UNIT_EMPTY_OR_ONLY_SMARTONE',
                'Satuan kosong di SmartOne atau hanya ada di SmartOne',
                $row['nomor_aju'] ?? null,
                $row['kode_dokumen'] ?? null,
                $row['nomor_dokumen'] ?? null,
                null,
                'KODE SATUAN kosong di SmartOne',
                'TEMUAN'
            );
        }

        foreach ($satS1->diff($satCeisa)->values() as $unit) {
            $findings[] = $this->makeFinding(
                'UNIT_EMPTY_OR_ONLY_SMARTONE',
                'Satuan kosong di SmartOne atau hanya ada di SmartOne',
                null,
                null,
                null,
                $unit,
                "Satuan {$unit} hanya ada di SmartOne",
                'TEMUAN'
            );
        }
    }

    private function pushDateDiffFindings(array &$findings, string $code, string $label, array $rows): void
    {
        foreach ($rows as $row) {
            $findings[] = $this->makeFinding(
                $code,
                $label,
                $row['aju'],
                $row['kode_dok'],
                $row['no_dok'],
                null,
                sprintf('CEISA: %s vs SmartOne: %s (selisih %d hari)', $row['ceisa'], $row['s1'], $row['days']),
                'TEMUAN'
            );
        }
    }

    private function pushNumericDiffFindings(
        array &$findings,
        string $code,
        string $label,
        Collection $ceisaMap,
        Collection $s1Map,
        Collection $docByAju,
        Collection $matchedAjus,
        ?string $kodeDok,
        ?string $unit
    ): void {
        $commonAjus = $ceisaMap->keys()
            ->intersect($s1Map->keys())
            ->filter(fn($aju) => $matchedAjus->has($aju));

        foreach ($commonAjus as $aju) {
            $ajuKey = (string) $aju;
            $cVal = (float) ($ceisaMap->get($ajuKey) ?? 0);
            $sVal = (float) ($s1Map->get($ajuKey) ?? 0);
            $diff = $cVal - $sVal;

            if (abs($diff) <= self::NUMERIC_EPSILON) {
                continue;
            }

            $findings[] = $this->makeFinding(
                $code,
                $label,
                $ajuKey,
                $kodeDok,
                $docByAju->get($ajuKey),
                $unit,
                sprintf('CEISA: %.2f vs SmartOne: %.2f (selisih %.2f)', $cVal, $sVal, $diff),
                'TEMUAN'
            );
        }
    }

    private function isValidDate(mixed $date): bool
    {
        if (! is_string($date) || $date === '') {
            return false;
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        $year = (int) $m[1];
        return $year >= self::MIN_VALID_YEAR && $year <= self::MAX_VALID_YEAR;
    }

    private function indexNormalizedDocs(Collection $rows, string $field): Collection
    {
        return $rows
            ->filter(fn(array $r) => $this->normalizeDocNumber((string) ($r[$field] ?? '')) !== '')
            ->groupBy(fn(array $r) => $this->normalizeDocNumber((string) ($r[$field] ?? '')));
    }

    private function ajuSetByDocCode(Collection $headers, string $code): Collection
    {
        return $headers
            ->where('kode_dokumen', $code)
            ->pluck('nomor_aju')
            ->map(fn($v) => trim((string) $v))
            ->filter()
            ->flip();
    }

    private function filterByCodeAndUnit(Collection $rows, string $codeField, string $code, string $unit): Collection
    {
        return $rows->filter(
            fn(array $r) => trim((string) ($r[$codeField] ?? '')) === $code
                && strtoupper(trim((string) ($r['kode_satuan'] ?? ''))) === $unit
        );
    }

    private function filterBarangByCodeAndUnit(Collection $barang, Collection $ajuSet, string $unit): Collection
    {
        return $barang->filter(
            fn(array $r) => $ajuSet->has(trim((string) ($r['nomor_aju'] ?? '')))
                && strtoupper(trim((string) ($r['kode_satuan'] ?? ''))) === $unit
        );
    }

    private function sumByAju(Collection $rows, string $keyField, string $valueField): Collection
    {
        return $rows
            ->groupBy(fn(array $r) => trim((string) ($r[$keyField] ?? '')))
            ->map(fn(Collection $g) => (float) $g->sum(fn(array $r) => (float) ($r[$valueField] ?? 0)));
    }

    private function hasKey(Collection $grouped, string $key): bool
    {
        return $key !== '' && $grouped->has($key);
    }

    private function normalizeDocNumber(string $value): string
    {
        $clean = trim($value);
        if ($clean === '' || strtoupper($clean) === 'NAN') {
            return '';
        }

        if (str_ends_with($clean, '.0')) {
            $clean = substr($clean, 0, -2);
        }

        return ctype_digit($clean) ? str_pad($clean, 6, '0', STR_PAD_LEFT) : $clean;
    }

    private function makeFinding(
        string $code,
        string $temuan,
        ?string $nomorAju,
        ?string $kodeDok,
        ?string $nomorDok,
        ?string $satuan,
        string $detail,
        string $status
    ): array {
        return [
            'finding_code'  => $code,
            'temuan'        => $temuan,
            'nomor_aju'     => $nomorAju,
            'kode_dokumen'  => $kodeDok,
            'nomor_dokumen' => $nomorDok,
            'kode_satuan'   => $satuan,
            'detail'        => $detail,
            'status'        => $status,
            'resolved_at'   => null,
        ];
    }
}
