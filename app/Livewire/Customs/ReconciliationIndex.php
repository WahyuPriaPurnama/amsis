<?php

namespace App\Livewire\Customs;

use App\Models\Customs\CeisaReconciliation;
use App\Models\Customs\CeisaReconciliationFinding;
use App\Services\Customs\CeisaItComparisonService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReconciliationIndex extends Component
{
    use WithFileUploads;
    use WithPagination;

    protected string $paginationTheme = 'bootstrap';

    public $ceisaFile = null;
    public $smartOneFile = null;
    public ?string $periodStart = null;
    public ?string $periodEnd = null;

    public ?int $selectedBatchId = null;

    public string $statusFilter = '';
    public string $findingCodeFilter = '';
    public string $search = '';
    public bool $onlyOpen = false;
    public bool $showNonFindings = false;

    public function mount(): void
    {
        $this->selectedBatchId = CeisaReconciliation::query()
            ->latest('id')
            ->value('id');
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }
    public function updatedFindingCodeFilter(): void
    {
        $this->resetPage();
    }
    public function updatedSearch(): void
    {
        $this->resetPage();
    }
    public function updatedOnlyOpen(): void
    {
        $this->resetPage();
    }
    public function updatedShowNonFindings(): void
    {
        $this->resetPage();
    }

    public function selectBatch(int $batchId): void
    {
        $this->selectedBatchId = $batchId;
        $this->resetPage();
    }

    public function resolveFinding(int $findingId): void
    {
        $finding = CeisaReconciliationFinding::query()->find($findingId);
        if (! $finding) {
            session()->flash('error', 'Data temuan tidak ditemukan.');
            return;
        }

        $finding->markResolved();
        $finding->reconciliation?->recalculateOpenFindings();
        session()->flash('success', 'Temuan berhasil ditandai selesai.');
    }

    public function runReconciliation(CeisaItComparisonService $service): void
    {
        $this->validate([
            'ceisaFile'    => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'smartOneFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'periodStart'  => ['nullable', 'date'],
            'periodEnd'    => ['nullable', 'date', 'after_or_equal:periodStart'],
        ]);

        $ceisaStored = $this->ceisaFile->store('tmp/ceisa-reconciliations', 'local');
        $s1Stored = $this->smartOneFile->store('tmp/ceisa-reconciliations', 'local');

        $ceisaPath = Storage::disk('local')->path($ceisaStored);
        $s1Path = Storage::disk('local')->path($s1Stored);

        try {
            [$ceisaHeaders, $ceisaBarang] = $this->parseCeisaWorkbook($ceisaPath);
            $smartOneRows = $this->parseSmartOneWorkbook($s1Path);

            if ($this->periodStart || $this->periodEnd) {
                $ceisaHeaders = $ceisaHeaders->filter(function (array $row): bool {
                    $tgl = $row['tanggal_daftar'] ?? null;
                    if (! $tgl) {
                        return true;
                    }
                    if ($this->periodStart && $tgl < $this->periodStart) {
                        return false;
                    }
                    if ($this->periodEnd && $tgl > $this->periodEnd) {
                        return false;
                    }
                    return true;
                })->values();

                $allowedAjus = $ceisaHeaders->pluck('nomor_aju')->filter()->flip();
                $ceisaBarang = $ceisaBarang->filter(
                    fn(array $row): bool => $allowedAjus->has($row['nomor_aju'] ?? '')
                )->values();
            }

            $findingsData = $service->compare($ceisaHeaders, $ceisaBarang, $smartOneRows);

            $batch = DB::transaction(function () use ($findingsData): CeisaReconciliation {
                $totalFindings = count($findingsData);
                $openFindings = collect($findingsData)
                    ->filter(fn(array $f): bool => ($f['status'] ?? '') === 'TEMUAN' && empty($f['resolved_at']))
                    ->count();

                $user = auth()->user();

                $batch = CeisaReconciliation::create([
                    'subsidiary_id'  => $user?->subsidiary_id ?? null,
                    'uploaded_by'    => $user?->id,
                    'ceisa_filename' => $this->ceisaFile->getClientOriginalName(),
                    'it_filename'    => $this->smartOneFile->getClientOriginalName(),
                    'period_start'   => $this->periodStart ?: null,
                    'period_end'     => $this->periodEnd ?: null,
                    'total_findings' => $totalFindings,
                    'open_findings'  => $openFindings,
                ]);

                $now = now();
                $rowsToInsert = array_map(
                    fn(array $f): array => [
                        'reconciliation_id' => $batch->id,
                        'finding_code'      => $f['finding_code'],
                        'temuan'            => $f['temuan'],
                        'nomor_aju'         => $f['nomor_aju'],
                        'kode_dokumen'      => $f['kode_dokumen'],
                        'nomor_dokumen'     => $f['nomor_dokumen'],
                        'kode_satuan'       => $f['kode_satuan'],
                        'detail'            => $f['detail'],
                        'status'            => $f['status'],
                        'resolved_at'       => $f['resolved_at'],
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ],
                    $findingsData
                );

                foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                    CeisaReconciliationFinding::insert($chunk);
                }

                return $batch;
            });

            $this->selectedBatchId = $batch->id;
            $this->reset(['ceisaFile', 'smartOneFile']);
            $this->resetPage();

            session()->flash('success', "Rekonsiliasi batch #{$batch->id} selesai diproses.");
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', 'Gagal memproses rekonsiliasi: ' . $e->getMessage());
        } finally {
            Storage::disk('local')->delete([$ceisaStored, $s1Stored]);
        }
    }

    public function exportFindings(): StreamedResponse
    {
        $batch = $this->resolveSelectedBatch();
        abort_unless($batch, 404);

        $filename = "rekonsiliasi-ceisa-smartone-batch-{$batch->id}.csv";

        return response()->streamDownload(function () use ($batch): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Kode Temuan', 'Temuan', 'Nomor AJU', 'Kode Dokumen', 'Nomor Dokumen', 'Satuan', 'Detail', 'Status', 'Resolved At']);

            $this->buildFindingsQuery($batch->id)
                ->orderBy('id')
                ->chunk(500, function ($rows) use ($out): void {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->finding_code,
                            $row->temuan,
                            $row->nomor_aju,
                            $row->kode_dokumen,
                            $row->nomor_dokumen,
                            $row->kode_satuan,
                            $row->detail,
                            $row->status,
                            $row->resolved_at?->format('Y-m-d H:i:s'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function buildFindingsQuery(int $reconciliationId): Builder
    {
        $query = CeisaReconciliationFinding::query()
            ->where('reconciliation_id', $reconciliationId);

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        } elseif (
            ! $this->showNonFindings
            && ! $this->onlyOpen
            && $this->findingCodeFilter === ''
            && trim($this->search) === ''
        ) {
            $query->where('status', 'TEMUAN');
        }

        if ($this->findingCodeFilter !== '') {
            $query->where('finding_code', $this->findingCodeFilter);
        }

        if ($this->onlyOpen) {
            $query->where('status', 'TEMUAN')->whereNull('resolved_at');
        }

        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('nomor_aju', 'like', $term)
                    ->orWhere('nomor_dokumen', 'like', $term)
                    ->orWhere('temuan', 'like', $term);
            });
        }

        return $query;
    }

    private function resolveSelectedBatch(): ?CeisaReconciliation
    {
        return $this->selectedBatchId
            ? CeisaReconciliation::query()->find($this->selectedBatchId)
            : CeisaReconciliation::query()->latest('id')->first();
    }

    /**
     * CEISA = Multi-sheet (HEADER & BARANG)
     * @return array{0: Collection, 1: Collection}
     */
    private function parseCeisaWorkbook(string $path): array
    {
        $spreadsheet = IOFactory::load($path);

        $headerSheet = $spreadsheet->getSheetByName('HEADER');
        if (! $headerSheet) {
            throw new \RuntimeException('Sheet HEADER tidak ditemukan pada file CEISA.');
        }

        $headerMatrix = $headerSheet->toArray(null, true, false, false);
        $headerRow = $this->detectHeaderRow($headerMatrix, ['NOMOR AJU', 'NOMOR DAFTAR'], 1);
        $headerRows = $this->matrixToAssocRows($headerMatrix, $headerRow);

        $headers = collect($headerRows)
            ->filter(fn(array $r): bool => $this->looksLikeAju((string) ($r['NOMOR AJU'] ?? '')))
            ->map(fn(array $r): array => [
                'nomor_aju'      => trim((string) ($r['NOMOR AJU'] ?? '')),
                'kode_dokumen'   => $this->cleanCode($r['KODE DOKUMEN'] ?? ''),
                'nomor_daftar'   => $this->cleanDoc($r['NOMOR DAFTAR'] ?? ''),
                'tanggal_daftar' => $this->normalizeDate($r['TANGGAL DAFTAR'] ?? null),
                'netto'          => $this->normalizeNumber($r['NETTO'] ?? 0),
            ])
            ->values();

        $barang = collect();
        $barangSheet = $spreadsheet->getSheetByName('BARANG');
        if ($barangSheet) {
            $barangMatrix = $barangSheet->toArray(null, true, false, false);
            $barangHeaderRow = $this->detectHeaderRow($barangMatrix, ['NOMOR AJU', 'KODE SATUAN'], 1);
            $barangRows = $this->matrixToAssocRows($barangMatrix, $barangHeaderRow);

            $barang = collect($barangRows)
                ->filter(fn(array $r): bool => $this->looksLikeAju((string) ($r['NOMOR AJU'] ?? '')))
                ->map(fn(array $r): array => [
                    'nomor_aju'     => trim((string) ($r['NOMOR AJU'] ?? '')),
                    'kode_satuan'   => strtoupper(trim((string) ($r['KODE SATUAN'] ?? ''))),
                    'jumlah_satuan' => $this->normalizeNumber($r['JUMLAH SATUAN'] ?? 0),
                    'netto'         => $this->normalizeNumber($r['NETTO'] ?? 0),
                ])
                ->values();
        }

        return [$headers, $barang];
    }

    /**
     * SmartOne = Laporan Pemasukan (Sheet1, header di baris ke-3)
     */
    private function parseSmartOneWorkbook(string $path): Collection
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('Sheet1') ?? $spreadsheet->getSheet(0);
        $matrix = $sheet->toArray(null, true, false, false);

        $headerRow = $this->detectHeaderRow($matrix, ['NOMOR AJU', 'NOMOR DOKUMEN'], 3);
        $rows = $this->matrixToAssocRows($matrix, $headerRow);

        return collect($rows)
            ->filter(fn(array $r): bool => $this->looksLikeAju((string) ($r['NOMOR AJU'] ?? '')))
            ->map(fn(array $r): array => [
                'nomor_aju'       => trim((string) ($r['NOMOR AJU'] ?? '')),
                'kode_dokumen'    => $this->cleanCode($r['KODE DOKUMEN'] ?? ''),
                'nomor_dokumen'   => $this->cleanDoc($r['NOMOR DOKUMEN'] ?? ''),
                'tanggal_dokumen' => $this->normalizeDate($r['TANGGAL DOKUMEN'] ?? null),
                'kode_satuan'     => strtoupper(trim((string) ($r['KODE SATUAN'] ?? ''))),
                'quantity'        => $this->normalizeNumber($r['QUANTITY'] ?? 0),
                'netto'           => $this->normalizeNumber($r['NETTO'] ?? 0),
            ])
            ->values();
    }

    private function detectHeaderRow(array $matrix, array $expectedColumns, int $fallbackRow): int
    {
        foreach ($matrix as $index => $row) {
            $upper = array_map(fn($v) => strtoupper(trim((string) $v)), $row);
            $matches = 0;
            foreach ($expectedColumns as $col) {
                if (in_array(strtoupper($col), $upper, true)) {
                    $matches++;
                }
            }
            if ($matches >= count($expectedColumns)) {
                return $index + 1;
            }
        }

        return $fallbackRow;
    }

    private function matrixToAssocRows(array $matrix, int $headerRow): array
    {
        if (count($matrix) < $headerRow) {
            return [];
        }

        $headers = array_map(fn($h) => strtoupper(trim((string) $h)), $matrix[$headerRow - 1]);
        $result = [];

        for ($i = $headerRow, $total = count($matrix); $i < $total; $i++) {
            $row = $matrix[$i];
            $hasValue = false;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string) $cell) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if (! $hasValue) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $idx => $key) {
                if ($key !== '') {
                    $assoc[$key] = $row[$idx] ?? null;
                }
            }
            $result[] = $assoc;
        }

        return $result;
    }

    private function looksLikeAju(string $value): bool
    {
        $clean = strtoupper(trim($value));
        return $clean !== '' && ! str_starts_with($clean, 'TOTAL') && strlen($clean) >= 10;
    }

    private function cleanCode(mixed $value): string
    {
        $s = trim((string) $value);
        return str_ends_with($s, '.0') ? substr($s, 0, -2) : $s;
    }

    private function cleanDoc(mixed $value): string
    {
        $s = trim((string) $value);
        if (str_ends_with($s, '.0')) {
            $s = substr($s, 0, -2);
        }
        return ctype_digit($s) ? str_pad($s, 6, '0', STR_PAD_LEFT) : $s;
    }

    private function normalizeNumber(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $clean = str_replace(' ', '', trim((string) $value));
        if ($clean === '' || strtoupper($clean) === 'NAN') {
            return 0.0;
        }

        if (str_contains($clean, '.') && str_contains($clean, ',')) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean)) {
            $clean = str_replace('.', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_numeric($value)) {
            $num = (float) $value;
            if ($num > 20000 && $num < 80000) {
                return gmdate('Y-m-d', ExcelDate::excelToTimestamp($num));
            }
        }

        $clean = trim((string) $value);
        if ($clean === '' || strtoupper($clean) === 'NAN') {
            return null;
        }

        $clean = preg_split('/[\sT]+/', $clean)[0] ?? $clean;

        if (preg_match('/^00(\d{2})-(\d{2})-(\d{2})$/', $clean, $m)) {
            return "20{$m[1]}-{$m[2]}-{$m[3]}";
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'Y/m/d', 'm/d/Y'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $clean);
            if ($dt !== false && $dt->format($fmt) === $clean) {
                return $dt->format('Y-m-d');
            }
        }

        foreach (['d-m-y', 'd/m/y'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $clean);
            if ($dt !== false && $dt->format($fmt) === $clean) {
                return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($clean);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    public function render()
    {
        $batches = CeisaReconciliation::query()
            ->latest('id')
            ->limit(20)
            ->get();

        $selectedReconciliation = $this->selectedBatchId
            ? ($batches->firstWhere('id', $this->selectedBatchId) ?? CeisaReconciliation::query()->find($this->selectedBatchId))
            : $batches->first();

        $findings = $selectedReconciliation
            ? $this->buildFindingsQuery($selectedReconciliation->id)->orderBy('id')->paginate(15)
            : CeisaReconciliationFinding::query()->whereRaw('1 = 0')->paginate(15);

        return view('livewire.customs.reconciliation-index', [
            'batches'                => $batches,
            'selectedReconciliation' => $selectedReconciliation,
            'findings'               => $findings,
        ]);
    }
}
