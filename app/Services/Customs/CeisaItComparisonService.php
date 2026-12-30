<?php

namespace App\Services\Customs;

use Illuminate\Support\Collection;

class CeisaItComparisonService
{
    private const SPECIAL_BC41_DOCS = ['000168', '000169'];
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

        $ceisaByAju = $ceisaHeaders->groupBy(fn (array $h) => trim((string) ($h['nomor_aju'] ?? '')));
        $s1ByAju = $smartOneRows->groupBy(fn (array $r) => trim((string) ($r['nomor_aju'] ?? '')));

        $docByAju = $ceisaByAju->map(fn (Collection $rows) => $rows->first()['nomor_daftar'] ?? null);

        $this->appendPresenceFindings($findings, $ceisaHeaders, $smartOneRows, $ceisaByAju, $s1ByAju);
        $this->appendDateFindings($findings, $ceisaByAju, $s1ByAju);
        $this->appendQuantityAndWeightFindings($findings, $ceisaHeaders, $ceisaBarang, $smartOneRows, $docByAju);
        $this->appendUnitFindings($findings, $ceisaBarang, $smartOneRows);
        $this->appendSpecialDocFindings($findings, $ceisaHeaders, $smartOneRows);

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
            ->unique(fn (array $h) => trim((string) ($h['nomor_aju'] ?? '')));

        if ($missingInS1->isEmpty()) {
            $findings[] = $this->makeFinding('CEISA_NOT_IN_SMARTONE', 'Ada di CEISA (HEADER), tidak ada di SmartOne (potensi bypass)', null, null, null, null, '0 dokumen bypass terdeteksi', 'OK');
        } else {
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
        }

        // 1b. Ada di SmartOne (Laporan Pemasukan), tidak ada di CEISA (ekstra / beda export)
        $missingInCeisa = $smartOneRows
            ->filter(function (array $row) use ($ceisaByAju, $ceisaDocsNorm): bool {
                $aju = trim((string) ($row['nomor_aju'] ?? ''));
                $doc = $this->normalizeDocNumber((string) ($row['nomor_dokumen'] ?? ''));

                return ! $this->hasKey($ceisaByAju, $aju) && ! $this->hasKey($ceisaDocsNorm, $doc);
            })
            ->unique(fn (array $r) => trim((string) ($r['nomor_aju'] ?? '')));

        if ($missingInCeisa->isEmpty()) {
            $findings[] = $this->makeFinding('SMARTONE_NOT_IN_CEISA', 'Ada di SmartOne (Laporan Pemasukan), tidak ada di CEISA (ekstra / beda export)', null, null, null, null, '0 dokumen berlebih di SmartOne', 'OK');
        } else {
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
        }

        // 1c. Key mismatch: AJU sama tetapi Nomor Daftar / Nomor Dokumen berbeda
        $keyMismatches = [];
        foreach ($ceisaByAju as $aju => $cRows) {
            if ($aju === '' || ! $s1ByAju->has($aju)) {
                continue;
            }

            $cDaftar = $this->normalizeDocNumber((string) ($cRows->first()['nomor_daftar'] ?? ''));
            $sDoc = $this->normalizeDocNumber((string) ($s1ByAju->get($aju)->first()['nomor_dokumen'] ?? ''));

            if ($cDaftar !== '' && $sDoc !== '' && $cDaftar !== $sDoc) {
                $keyMismatches[] = [
                    'aju'      => (string) $aju,
                    'kode_dok' => $cRows->first()['kode_dokumen'] ?? null,
                    'c_daftar' => $cDaftar,
                    's_doc'    => $sDoc,
                ];
            }
        }

        if ($keyMismatches === []) {
            $findings[] = $this->makeFinding('DOC_NUMBER_MISMATCH', 'Nomor daftar/dokumen berbeda pada AJU sama', null, null, null, null, '0 ketidaksesuaian nomor dokumen', 'OK');
        } else {
            foreach ($keyMismatches as $m) {
                $findings[] = $this->makeFinding(
                    'DOC_NUMBER_MISMATCH',
                    'Nomor daftar/dokumen berbeda pada AJU sama',
                    $m['aju'],
                    $m['kode_dok'],
                    $m['c_daftar'],
                    null,
                    sprintf('CEISA: %s vs SmartOne: %s', $m['c_daftar'], $m['s_doc']),
                    'TEMUAN'
                );
            }
        }
    }

    private function appendDateFindings(array &$findings, Collection $ceisaByAju, Collection $s1ByAju): void
    {
        $diffRows = [];
        $diff7Rows = [];

        foreach ($ceisaByAju as $aju => $cRows) {
            if ($aju === '' || ! $s1ByAju->has($aju)) {
                continue;
            }

            $tglCeisa = $cRows->first()['tanggal_daftar'] ?? null;
            $tglS1 = $s1ByAju->get($aju)->first()['tanggal_dokumen'] ?? null;

            if (! $this->isValidDate($tglCeisa) || ! $this->isValidDate($tglS1)) {
                continue;
            }

            $days = (int) abs((strtotime((string) $tglCeisa) - strtotime((string) $tglS1)) / 86400);
            if ($days > 0) {
                $item = [
                    'aju'      => (string) $aju,
                    'kode_dok' => $cRows->first()['kode_dokumen'] ?? null,
                    'no_dok'   => $cRows->first()['nomor_daftar'] ?? null,
                    'ceisa'    => (string) $tglCeisa,
                    's1'       => (string) $tglS1,
                    'days'     => $days,
                ];
                $diffRows[] = $item;
                if ($days >= 7) {
                    $diff7Rows[] = $item;
                }
            }
        }

        $this->pushDateDiffFindings($findings, 'DATE_DIFF', 'Tanggal daftar berbeda', $diffRows, '0 dokumen berbeda tanggal');
        $this->pushDateDiffFindings($findings, 'DATE_DIFF_7D', 'Tanggal berbeda cukup besar (>= 7 hari)', $diff7Rows, '0 dokumen dengan selisih >= 7 hari');
    }

    private function appendQuantityAndWeightFindings(
        array &$findings,
        Collection $ceisaHeaders,
        Collection $ceisaBarang,
        Collection $smartOneRows,
        Collection $docByAju
    ): void {
        // BC 4.0 NETTO (dengan deteksi skala ~1000x / Ton)
        $ceisa40Netto = $this->sumByAju($ceisaHeaders->where('kode_dokumen', '40'), 'nomor_aju', 'netto');
        $s140Netto = $this->sumByAju($smartOneRows->where('kode_dokumen', '40'), 'nomor_aju', 'netto');
        $this->pushBc40NettoFindings($findings, $ceisa40Netto, $s140Netto, $docByAju);

        // BC 4.0 PCE
        $aju40Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '40');
        $this->pushNumericDiffFindings(
            $findings,
            'BC40_PCE_DIFF',
            'Selisih jumlah BC 4.0 (PCE)',
            $this->sumByAju($this->filterBarangByCodeAndUnit($ceisaBarang, $aju40Ceisa, 'PCE'), 'nomor_aju', 'jumlah_satuan'),
            $this->sumByAju($this->filterByCodeAndUnit($smartOneRows, 'kode_dokumen', '40', 'PCE'), 'nomor_aju', 'quantity'),
            $docByAju,
            '40',
            'PCE',
            'Tidak ada selisih jumlah BC 4.0 (PCE)'
        );

        // BC 2.5 TNE
        $aju25Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '25');
        $ceisa25Tne = $this->sumByAju($this->filterBarangByCodeAndUnit($ceisaBarang, $aju25Ceisa, 'TNE'), 'nomor_aju', 'jumlah_satuan');
        $s125Tne = $this->sumByAju($this->filterByCodeAndUnit($smartOneRows, 'kode_dokumen', '25', 'TNE'), 'nomor_aju', 'quantity');

        if ($ceisa25Tne->isEmpty() && $s125Tne->isEmpty()) {
            $findings[] = $this->makeFinding('BC25_TNE_DIFF', 'Selisih BC 2.5 satuan ton (TNE)', null, '25', null, 'TNE', 'Tidak ada data BC 2.5 / TNE pada file', 'NO_DATA');
        } else {
            $this->pushNumericDiffFindings($findings, 'BC25_TNE_DIFF', 'Selisih BC 2.5 satuan ton (TNE)', $ceisa25Tne, $s125Tne, $docByAju, '25', 'TNE', 'Tidak ada selisih BC 2.5 (TNE)');
        }

        // BC 4.1 (CT, PCE, Total Qty)
        $aju41Ceisa = $this->ajuSetByDocCode($ceisaHeaders, '41');
        $ceisa41Barang = $ceisaBarang->filter(fn (array $r) => $aju41Ceisa->has(trim((string) ($r['nomor_aju'] ?? ''))));
        $s141 = $smartOneRows->where('kode_dokumen', '41');

        if ($ceisa41Barang->isEmpty() && $s141->isEmpty()) {
            foreach ([
                ['BC41_CT_DIFF', 'Selisih BC 4.1 satuan karton (CT)', 'CT'],
                ['BC41_PCE_DIFF', 'Selisih BC 4.1 satuan PCE', 'PCE'],
                ['BC41_QTY_DIFF', 'Dokumen BC 4.1 dengan jumlah berbeda', null],
            ] as [$code, $label, $unit]) {
                $findings[] = $this->makeFinding($code, $label, null, '41', null, $unit, 'Tidak ada data BC 4.1 pada file', 'NO_DATA');
            }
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
                '41',
                $unit,
                "Tidak ada selisih BC 4.1 ({$unit})"
            );
        }

        $this->pushNumericDiffFindings(
            $findings,
            'BC41_QTY_DIFF',
            'Dokumen BC 4.1 dengan jumlah berbeda',
            $this->sumByAju($ceisa41Barang, 'nomor_aju', 'jumlah_satuan'),
            $this->sumByAju($s141, 'nomor_aju', 'quantity'),
            $docByAju,
            '41',
            null,
            'Tidak ada selisih jumlah BC 4.1'
        );
    }

    private function pushBc40NettoFindings(
        array &$findings,
        Collection $ceisaMap,
        Collection $s1Map,
        Collection $docByAju
    ): void {
        $allAjus = $ceisaMap->keys()->merge($s1Map->keys())->unique();
        $scaleDiffs = [];
        $diffs = [];

        foreach ($allAjus as $aju) {
            $cVal = (float) ($ceisaMap->get($aju) ?? 0);
            $sVal = (float) ($s1Map->get($aju) ?? 0);
            $diff = $cVal - $sVal;

            if (abs($diff) <= self::NUMERIC_EPSILON) {
                continue;
            }

            if ($sVal > 0 && $cVal >= 1000 && abs(($cVal / $sVal) - 1000) <= 200) {
                $scaleDiffs[] = [(string) $aju, $cVal, $sVal, $diff];
            } else {
                $diffs[] = [(string) $aju, $cVal, $sVal, $diff];
            }
        }

        if ($diffs === []) {
            $findings[] = $this->makeFinding('BC40_NETTO_DIFF', 'Selisih berat BC 4.0 (KGM)', null, '40', null, 'KGM', 'Tidak ada selisih berat BC 4.0', 'OK');
        } else {
            foreach ($diffs as [$aju, $cVal, $sVal, $diff]) {
                $findings[] = $this->makeFinding(
                    'BC40_NETTO_DIFF',
                    'Selisih berat BC 4.0 (KGM)',
                    $aju,
                    '40',
                    $docByAju->get($aju),
                    'KGM',
                    sprintf('CEISA: %.2f vs SmartOne: %.2f (selisih %.2f)', $cVal, $sVal, $diff),
                    'TEMUAN'
                );
            }
        }

        foreach ($scaleDiffs as [$aju, $cVal, $sVal, $diff]) {
            $findings[] = $this->makeFinding(
                'BC40_NETTO_SCALE_DIFF',
                'Indikasi skala/satuan berat BC 4.0 (~1000x / Ton)',
                $aju,
                '40',
                $docByAju->get($aju),
                'KGM',
                sprintf('CEISA: %.2f vs SmartOne: %.2f (rasio %.2fx, selisih %.2f)', $cVal, $sVal, $sVal > 0 ? $cVal / $sVal : 0, $diff),
                'TEMUAN'
            );
        }
    }

    private function appendUnitFindings(array &$findings, Collection $ceisaBarang, Collection $smartOneRows): void
    {
        $satCeisa = $ceisaBarang->pluck('kode_satuan')->filter()->map(fn ($u) => strtoupper(trim((string) $u)))->unique();
        $satS1 = $smartOneRows->pluck('kode_satuan')->filter()->map(fn ($u) => strtoupper(trim((string) $u)))->unique();

        $onlyCeisaUnits = $satCeisa->diff($satS1)->values();
        if ($onlyCeisaUnits->isEmpty()) {
            $findings[] = $this->makeFinding('UNIT_ONLY_CEISA', 'Kode satuan hanya muncul di CEISA', null, null, null, null, 'Tidak ada', 'OK');
        } else {
            foreach ($onlyCeisaUnits as $unit) {
                $findings[] = $this->makeFinding('UNIT_ONLY_CEISA', 'Kode satuan hanya muncul di CEISA', null, null, null, $unit, "Satuan {$unit} hanya ada di CEISA", 'TEMUAN');
            }
        }

        $emptyS1Units = $smartOneRows->filter(fn (array $r) => trim((string) ($r['kode_satuan'] ?? '')) === '');
        $onlyS1Units = $satS1->diff($satCeisa)->values();

        if ($emptyS1Units->isEmpty() && $onlyS1Units->isEmpty()) {
            $findings[] = $this->makeFinding('UNIT_EMPTY_OR_ONLY_SMARTONE', 'Satuan kosong di SmartOne atau hanya ada di SmartOne', null, null, null, null, 'Tidak ada', 'OK');
        } else {
            foreach ($emptyS1Units as $row) {
                $findings[] = $this->makeFinding('UNIT_EMPTY_OR_ONLY_SMARTONE', 'Satuan kosong di SmartOne atau hanya ada di SmartOne', $row['nomor_aju'] ?? null, $row['kode_dokumen'] ?? null, $row['nomor_dokumen'] ?? null, null, 'KODE SATUAN kosong di SmartOne', 'TEMUAN');
            }
            foreach ($onlyS1Units as $unit) {
                $findings[] = $this->makeFinding('UNIT_EMPTY_OR_ONLY_SMARTONE', 'Satuan kosong di SmartOne atau hanya ada di SmartOne', null, null, null, $unit, "Satuan {$unit} hanya ada di SmartOne", 'TEMUAN');
            }
        }
    }

    private function appendSpecialDocFindings(array &$findings, Collection $ceisaHeaders, Collection $smartOneRows): void
    {
        $ceisaSpecial = $ceisaHeaders
            ->filter(fn (array $h) => in_array($this->normalizeDocNumber((string) ($h['nomor_daftar'] ?? '')), self::SPECIAL_BC41_DOCS, true))
            ->keyBy(fn (array $h) => $this->normalizeDocNumber((string) ($h['nomor_daftar'] ?? '')));

        $s1Special = $smartOneRows
            ->filter(fn (array $r) => in_array($this->normalizeDocNumber((string) ($r['nomor_dokumen'] ?? '')), self::SPECIAL_BC41_DOCS, true))
            ->keyBy(fn (array $r) => $this->normalizeDocNumber((string) ($r['nomor_dokumen'] ?? '')));

        $allDocs = $ceisaSpecial->keys()->merge($s1Special->keys())->unique()->values();

        if ($allDocs->isEmpty()) {
            $findings[] = $this->makeFinding('SPECIAL_BC41_DOCS', 'Nomor 000168 dan 000169 (BC 4.1)', null, '41', '000168 / 000169', null, 'Tidak ditemukan di CEISA maupun SmartOne', 'NO_DATA');
            return;
        }

        foreach ($allDocs as $doc) {
            $inCeisa = $ceisaSpecial->has($doc);
            $inS1 = $s1Special->has($doc);

            if ($inCeisa && $inS1) {
                $aju = $ceisaSpecial->get($doc)['nomor_aju'] ?? ($s1Special->get($doc)['nomor_aju'] ?? null);
                $findings[] = $this->makeFinding('SPECIAL_BC41_DOCS', 'Nomor 000168 dan 000169 (BC 4.1)', $aju, '41', $doc, null, 'Ditemukan di CEISA dan SmartOne', 'OK');
            } elseif ($inCeisa) {
                $hdr = $ceisaSpecial->get($doc);
                $findings[] = $this->makeFinding('SPECIAL_BC41_DOCS', 'Nomor 000168 dan 000169 (BC 4.1)', $hdr['nomor_aju'] ?? null, '41', $doc, null, 'Hanya ada di CEISA (belum ada di SmartOne)', 'TEMUAN');
            } else {
                $row = $s1Special->get($doc);
                $findings[] = $this->makeFinding('SPECIAL_BC41_DOCS', 'Nomor 000168 dan 000169 (BC 4.1)', $row['nomor_aju'] ?? null, '41', $doc, null, 'Hanya ada di SmartOne (tidak ada di CEISA)', 'TEMUAN');
            }
        }
    }

    private function pushDateDiffFindings(array &$findings, string $code, string $label, array $rows, string $okText): void
    {
        if ($rows === []) {
            $findings[] = $this->makeFinding($code, $label, null, null, null, null, $okText, 'OK');
            return;
        }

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
        ?string $kodeDok,
        ?string $unit,
        string $okText
    ): void {
        $allAjus = $ceisaMap->keys()->merge($s1Map->keys())->unique();
        $diffs = [];

        foreach ($allAjus as $aju) {
            $cVal = (float) ($ceisaMap->get($aju) ?? 0);
            $sVal = (float) ($s1Map->get($aju) ?? 0);
            $diff = $cVal - $sVal;

            if (abs($diff) > self::NUMERIC_EPSILON) {
                $diffs[] = [(string) $aju, $cVal, $sVal, $diff];
            }
        }

        if ($diffs === []) {
            $findings[] = $this->makeFinding($code, $label, null, $kodeDok, null, $unit, $okText, 'OK');
            return;
        }

        foreach ($diffs as [$aju, $cVal, $sVal, $diff]) {
            $findings[] = $this->makeFinding(
                $code,
                $label,
                $aju,
                $kodeDok,
                $docByAju->get($aju),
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
            ->filter(fn (array $r) => $this->normalizeDocNumber((string) ($r[$field] ?? '')) !== '')
            ->groupBy(fn (array $r) => $this->normalizeDocNumber((string) ($r[$field] ?? '')));
    }

    private function ajuSetByDocCode(Collection $headers, string $code): Collection
    {
        return $headers
            ->where('kode_dokumen', $code)
            ->pluck('nomor_aju')
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->flip();
    }

    private function filterByCodeAndUnit(Collection $rows, string $codeField, string $code, string $unit): Collection
    {
        return $rows->filter(
            fn (array $r) => trim((string) ($r[$codeField] ?? '')) === $code
                && strtoupper(trim((string) ($r['kode_satuan'] ?? ''))) === $unit
        );
    }

    private function filterBarangByCodeAndUnit(Collection $barang, Collection $ajuSet, string $unit): Collection
    {
        return $barang->filter(
            fn (array $r) => $ajuSet->has(trim((string) ($r['nomor_aju'] ?? '')))
                && strtoupper(trim((string) ($r['kode_satuan'] ?? ''))) === $unit
        );
    }

    private function sumByAju(Collection $rows, string $keyField, string $valueField): Collection
    {
        return $rows
            ->groupBy(fn (array $r) => trim((string) ($r[$keyField] ?? '')))
            ->map(fn (Collection $g) => (float) $g->sum(fn (array $r) => (float) ($r[$valueField] ?? 0)));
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