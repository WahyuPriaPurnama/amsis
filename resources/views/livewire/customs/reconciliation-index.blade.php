<div class="container-fluid mt-3">
    @component('components.card')
        @slot('header')
            Rekonsiliasi CEISA vs SmartOne
        @endslot

        <div class="d-flex justify-content-end gap-2 mb-3">
            @if ($selectedReconciliation)
                <button
                    type="button"
                    wire:click="exportFindings"
                    wire:loading.attr="disabled"
                    class="btn btn-outline-success btn-sm">
                    <i class="bi bi-file-earmark-excel me-1"></i>
                    Export Temuan
                </button>
            @endif
        </div>

        @if (session()->has('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle me-1"></i>
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if (session()->has('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i>
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        {{-- Form Upload & Proses Rekonsiliasi --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-transparent fw-semibold">
                <i class="bi bi-upload me-1"></i> Upload File & Jalankan Rekonsiliasi
            </div>
            <div class="card-body">
                <form wire:submit="runReconciliation" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">File CEISA — Multi-sheet (`.xlsx`)</label>
                        <input type="file" wire:model="ceisaFile" accept=".xlsx,.xls" class="form-control @error('ceisaFile') is-invalid @enderror">
                        @error('ceisaFile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">File SmartOne — Laporan Pemasukan (`.xlsx`)</label>
                        <input type="file" wire:model="smartOneFile" accept=".xlsx,.xls" class="form-control @error('smartOneFile') is-invalid @enderror">
                        @error('smartOneFile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Periode Mulai</label>
                        <input type="date" wire:model="periodStart" class="form-control @error('periodStart') is-invalid @enderror">
                        @error('periodStart') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Periode Akhir</label>
                        <input type="date" wire:model="periodEnd" class="form-control @error('periodEnd') is-invalid @enderror">
                        @error('periodEnd') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12 d-flex justify-content-end align-items-center gap-2">
                        <span wire:loading wire:target="ceisaFile,smartOneFile" class="text-muted small">
                            Mengunggah file...
                        </span>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="runReconciliation"
                            class="btn btn-primary">
                            <span wire:loading wire:target="runReconciliation" class="spinner-border spinner-border-sm me-1"></span>
                            Proses Rekonsiliasi
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Ringkasan Batch Terpilih --}}
        @if ($selectedReconciliation)
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Batch Aktif</div>
                            <div class="fw-semibold">#{{ $selectedReconciliation->id }}</div>
                            <div class="small text-muted">
                                {{ $selectedReconciliation->ceisa_filename }} vs {{ $selectedReconciliation->it_filename }}
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Total Temuan / Baris Hasil</div>
                            <div class="fs-4 fw-bold">{{ $selectedReconciliation->total_findings }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Temuan Terbuka (Open)</div>
                            <div class="fs-4 fw-bold text-danger">{{ $selectedReconciliation->open_findings }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- Filter & Tabel Hasil Temuan --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <select wire:model.live="statusFilter" class="form-select form-select-sm w-auto">
                        <option value="">Semua Status</option>
                        <option value="TEMUAN">TEMUAN</option>
                        <option value="OK">OK</option>
                        <option value="NO_DATA">NO_DATA</option>
                    </select>

                    <select wire:model.live="findingCodeFilter" class="form-select form-select-sm w-auto">
                        <option value="">Semua Jenis Temuan</option>
                        <option value="CEISA_NOT_IN_SMARTONE">Bypass: CEISA belum di SmartOne</option>
                        <option value="SMARTONE_NOT_IN_CEISA">SmartOne tidak ada di CEISA</option>
                        <option value="DOC_NUMBER_MISMATCH">Nomor daftar/dokumen beda</option>
                        <option value="DATE_DIFF">Tanggal daftar berbeda</option>
                        <option value="DATE_DIFF_7D">Selisih tanggal >= 7 hari</option>
                        <option value="BC40_NETTO_DIFF">Selisih berat BC 4.0 (KGM)</option>
                        <option value="BC40_PCE_DIFF">Selisih jumlah BC 4.0 (PCE)</option>
                        <option value="BC25_TNE_DIFF">Selisih BC 2.5 (TNE)</option>
                        <option value="BC41_CT_DIFF">Selisih BC 4.1 (CT)</option>
                        <option value="BC41_PCE_DIFF">Selisih BC 4.1 (PCE)</option>
                        <option value="BC41_QTY_DIFF">Selisih jumlah BC 4.1</option>
                        <option value="UNIT_ONLY_CEISA">Satuan hanya di CEISA</option>
                        <option value="UNIT_EMPTY_OR_ONLY_SMARTONE">Satuan kosong / hanya di SmartOne</option>
                        <option value="SPECIAL_BC41_DOCS">Nomor 000168 & 000169</option>
                    </select>

                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari No. AJU / No. Dokumen..."
                        class="form-control form-control-sm w-auto">
                </div>

                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="onlyOpenSwitch" wire:model.live="onlyOpen">
                    <label class="form-check-label small" for="onlyOpenSwitch">Hanya belum resolved</label>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Temuan</th>
                            <th>No. AJU</th>
                            <th>Dokumen</th>
                            <th>Satuan</th>
                            <th>Detail</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($findings as $finding)
                            <tr>
                                <td class="fw-medium">{{ $finding->temuan }}</td>
                                <td class="font-monospace small">{{ $finding->nomor_aju ?? '-' }}</td>
                                <td class="small">
                                    @if ($finding->kode_dokumen || $finding->nomor_dokumen)
                                        BC {{ $finding->kode_dokumen ?? '-' }} / {{ $finding->nomor_dokumen ?? '-' }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="small">{{ $finding->kode_satuan ?? '-' }}</td>
                                <td class="small">{{ $finding->detail }}</td>
                                <td>
                                    @if ($finding->status === 'TEMUAN' && is_null($finding->resolved_at))
                                        <span class="badge text-bg-danger">OPEN</span>
                                    @elseif ($finding->status === 'TEMUAN')
                                        <span class="badge text-bg-secondary">RESOLVED</span>
                                    @elseif ($finding->status === 'OK')
                                        <span class="badge text-bg-success">OK</span>
                                    @else
                                        <span class="badge text-bg-warning">NO DATA</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($finding->status === 'TEMUAN' && is_null($finding->resolved_at))
                                        <button
                                            type="button"
                                            wire:click="resolveFinding({{ $finding->id }})"
                                            class="btn btn-sm btn-outline-primary">
                                            Tandai Selesai
                                        </button>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                    Data temuan rekonsiliasi tidak ditemukan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($findings instanceof \Illuminate\Contracts\Pagination\Paginator && $findings->hasPages())
                <div class="card-footer bg-transparent">
                    {{ $findings->links() }}
                </div>
            @endif
        </div>

        {{-- Riwayat Batch --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent fw-semibold">
                Riwayat Proses Rekonsiliasi
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>ID</th>
                            <th>Tanggal Proses</th>
                            <th>File CEISA</th>
                            <th>File SmartOne</th>
                            <th>Open / Total</th>
                            <th class="text-end">Pilih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($batches as $batch)
                            <tr class="{{ optional($selectedReconciliation)->id === $batch->id ? 'table-active' : '' }}">
                                <td>#{{ $batch->id }}</td>
                                <td class="small">{{ $batch->created_at?->format('d M Y H:i') }}</td>
                                <td class="small">{{ $batch->ceisa_filename }}</td>
                                <td class="small">{{ $batch->it_filename }}</td>
                                <td class="small">{{ $batch->open_findings }} / {{ $batch->total_findings }}</td>
                                <td class="text-end">
                                    <button
                                        type="button"
                                        wire:click="selectBatch({{ $batch->id }})"
                                        class="btn btn-sm btn-outline-secondary">
                                        Lihat
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-3 text-muted small">
                                    Belum ada riwayat rekonsiliasi.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endcomponent
</div>