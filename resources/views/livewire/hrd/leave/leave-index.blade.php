<div>
    <div class="container-fluid mt-3">
        @if (session()->has('message'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('message') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        @if (session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        @component('components.card')
        @slot('header')
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Data Pengajuan Cuti Karyawan</h5>
        </div>
        @endslot

        <div class="card-body">
            {{-- Filter & Search --}}
            <div class="row mb-3 g-3">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" class="form-control" placeholder="Cari nama atau NIP karyawan..." wire:model.live.debounce.300ms="search">
                    </div>
                </div>
                <div class="col-md-4">
                    <select class="form-select" wire:model.live="statusFilter">
                        <option value="all">Semua Status</option>
                        <option value="pending">Menunggu Acc Atasan/BOD</option>
                        <option value="approved_by_bod">Menunggu Diketahui HRD</option>
                        <option value="approved">Disetujui Lengkap</option>
                        <option value="rejected">Ditolak</option>
                    </select>
                </div>
            </div>

            {{-- Tabel Pengajuan Cuti --}}
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark text-center">
                        <tr>
                            <th width="50">No</th>
                            <th class="text-start">Karyawan</th>
                            <th>Tanggal Cuti</th>
                            <th>Durasi</th>
                            <th>Sisa Kuota Aktif</th>
                            <th>Status Approval</th>
                            <th width="240">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($requests as $index => $row)
                        @php
                        $balance = $row->employee->currentLeaveBalance;
                        @endphp
                        <tr class="text-center" wire:key="leave-{{ $row->id }}">
                            <td>{{ $requests->firstItem() + $index }}</td>
                            <td class="text-start">
                                <strong>{{ $row->employee->nama }}</strong><br>
                                <small class="text-muted">NIP: {{ $row->employee->nip }} | {{ $row->employee->subsidiary?->name ?? '-' }}</small>
                            </td>
                            <td>
                                {{ $row->start_date->format('d/m/Y') }} - {{ $row->end_date->format('d/m/Y') }}
                            </td>
                            <td>
                                <span class="badge bg-info text-dark">{{ $row->total_days }} Hari</span>
                            </td>
                            <td>
                                @if ($balance)
                                <span class="fw-bold text-primary">{{ $balance->remaining_quota }}</span> / {{ $balance->total_quota }} Hari<br>
                                <small class="text-muted" style="font-size: 11px;">
                                    Reset: {{ $balance->period_end->copy()->addDay()->format('d/m/Y') }}
                                </small>
                                @else
                                <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td>
                                @if ($row->status === 'pending')
                                <span class="badge bg-warning text-dark">Menunggu Atasan/BOD</span>
                                @elseif ($row->status === 'approved_by_bod')
                                <span class="badge bg-primary">Menunggu HRD</span>
                                @elseif ($row->status === 'approved')
                                <span class="badge bg-success">Disetujui Lengkap</span>
                                @else
                                <span class="badge bg-danger">Ditolak</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-1 flex-wrap">
                                    {{-- Tombol Lihat Detail & 3 Tanda Tangan --}}
                                    <button type="button"
                                        wire:click="openDetailModal('{{ $row->id }}')"
                                        class="btn btn-sm btn-outline-secondary"
                                        title="Detail & Tanda Tangan">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    {{-- Export PDF (Stream) --}}
                                    @if ($row->status === 'approved')
                                    <a href="{{ route('leave.pdf', $row->id) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="btn btn-sm btn-danger"
                                        title="Export PDF (Stream)">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                    </a>
                                    @endif

                                    {{-- Tahap 2: Acc Atasan / BOD --}}
                                    @if ($row->status === 'pending')
                                    @can('leave.approve-bod')
                                    <button type="button"
                                        wire:click="approveByBod('{{ $row->id }}')"
                                        wire:confirm="Setujui pengajuan cuti {{ $row->employee->nama }} sebagai Atasan/BOD?"
                                        class="btn btn-sm btn-success">
                                        Acc BOD
                                    </button>
                                    <button type="button"
                                        wire:click="rejectLeave('{{ $row->id }}')"
                                        wire:confirm="Tolak pengajuan cuti {{ $row->employee->nama }}?"
                                        class="btn btn-sm btn-danger">
                                        Tolak
                                    </button>
                                    @endcan
                                    @endif

                                    {{-- Tahap 3: Diketahui HRD --}}
                                    @if ($row->status === 'approved_by_bod')
                                    @can('leave.approve-hrd')
                                    <button type="button"
                                        wire:click="acknowledgeByHrd('{{ $row->id }}')"
                                        wire:confirm="Konfirmasi diketahui HRD & potong kuota cuti {{ $row->total_days }} hari?"
                                        class="btn btn-sm btn-primary">
                                        Diketahui HRD
                                    </button>
                                    <button type="button"
                                        wire:click="rejectLeave('{{ $row->id }}')"
                                        wire:confirm="Tolak pengajuan cuti {{ $row->employee->nama }}?"
                                        class="btn btn-sm btn-danger">
                                        Tolak
                                    </button>
                                    @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                Belum ada data pengajuan cuti.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $requests->links() }}
            </div>
        </div>
        @endcomponent

        {{-- ================= MODAL DETAIL & 3 TANDA TANGAN ================= --}}
        @if ($isDetailModalOpen && $selectedLeave)
        <div class="modal show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.5); z-index: 1055;">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title"><i class="bi bi-file-earmark-text me-2"></i>Detail Pengajuan Cuti</h5>
                        <button type="button" wire:click="closeDetailModal" class="btn-close btn-close-white"></button>
                    </div>
                    <div class="modal-body">
                        <table class="table table-sm table-borderless mb-4">
                            <tr>
                                <th width="170">Nama Karyawan</th>
                                <td>: {{ $selectedLeave->employee->nama }} ({{ $selectedLeave->employee->nip }})</td>
                            </tr>
                            <tr>
                                <th>Jabatan / Divisi</th>
                                <td>: {{ $selectedLeave->employee->posisi ?? '-' }} - {{ $selectedLeave->employee->divisi ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Tanggal Cuti</th>
                                <td>: {{ $selectedLeave->start_date->format('d/m/Y') }} s/d {{ $selectedLeave->end_date->format('d/m/Y') }} (<strong>{{ $selectedLeave->total_days }} Hari</strong>)</td>
                            </tr>
                            <tr>
                                <th>Alasan Cuti</th>
                                <td>: {{ $selectedLeave->reason }}</td>
                            </tr>
                            <tr>
                                <th>Status Saat Ini</th>
                                <td>:
                                    @if ($selectedLeave->status === 'pending')
                                    <span class="badge bg-warning text-dark">Menunggu Persetujuan Atasan/BOD</span>
                                    @elseif ($selectedLeave->status === 'approved_by_bod')
                                    <span class="badge bg-primary">Menunggu Diketahui HRD</span>
                                    @elseif ($selectedLeave->status === 'approved')
                                    <span class="badge bg-success">Disetujui Lengkap</span>
                                    @else
                                    <span class="badge bg-danger">Ditolak</span>
                                    @endif
                                </td>
                            </tr>
                        </table>

                        <hr>
                        {{-- 3 KOLOM TANDA TANGAN --}}
                        <div class="row text-center mt-3">
                            {{-- 1. MAKER --}}
                            <div class="col-4">
                                <p class="small fw-semibold mb-1">1. Pemohon (Maker),</p>
                                <div style="height: 85px;" class="d-flex align-items-center justify-content-center">
                                    @if ($selectedLeave->employee?->ttd)
                                    <img src="{{ Storage::url('public/ttd/' . $selectedLeave->employee->ttd) }}" alt="TTD Maker" style="max-height: 80px;">
                                    @else
                                    <span class="text-muted small fst-italic">(Belum ada TTD)</span>
                                    @endif
                                </div>
                                <p class="fw-bold text-decoration-underline mb-0 small">{{ $selectedLeave->employee->nama }}</p>
                                <small class="text-muted d-block" style="font-size: 11px;">{{ $selectedLeave->created_at->format('d/m/Y H:i') }}</small>
                            </div>

                            {{-- 2. ATASAN / BOD --}}
                            <div class="col-4">
                                <p class="small fw-semibold mb-1">2. Disetujui (Atasan/BOD),</p>
                                <div style="height: 85px;" class="d-flex align-items-center justify-content-center">
                                    @if ($selectedLeave->bod_approved_at && $selectedLeave->bod?->ttd)
                                    <img src="{{ Storage::url('public/ttd/' . $selectedLeave->bod->ttd) }}" alt="TTD BOD" style="max-height: 80px;">
                                    @elseif ($selectedLeave->bod_approved_at)
                                    <span class="badge bg-success">Approved</span>
                                    @else
                                    <span class="text-muted small fst-italic">Menunggu Acc</span>
                                    @endif
                                </div>
                                <p class="fw-bold text-decoration-underline mb-0 small">{{ $selectedLeave->bod?->nama ?? '....................' }}</p>
                                <small class="text-muted d-block" style="font-size: 11px;">
                                    {{ $selectedLeave->bod_approved_at ? $selectedLeave->bod_approved_at->format('d/m/Y H:i') : '-' }}
                                </small>
                            </div>

                            {{-- 3. HRD --}}
                            <div class="col-4">
                                <p class="small fw-semibold mb-1">3. Mengetahui (HRD),</p>
                                <div style="height: 85px;" class="d-flex align-items-center justify-content-center">
                                    @if ($selectedLeave->hrd_acknowledged_at && $selectedLeave->hrd?->ttd)
                                    <img src="{{ Storage::url('public/ttd/' . $selectedLeave->hrd->ttd) }}" alt="TTD HRD" style="max-height: 80px;">
                                    @elseif ($selectedLeave->hrd_acknowledged_at)
                                    <span class="badge bg-success">Diketahui</span>
                                    @else
                                    <span class="text-muted small fst-italic">Menunggu HRD</span>
                                    @endif
                                </div>
                                <p class="fw-bold text-decoration-underline mb-0 small">{{ $selectedLeave->hrd?->nama ?? '....................' }}</p>
                                <small class="text-muted d-block" style="font-size: 11px;">
                                    {{ $selectedLeave->hrd_acknowledged_at ? $selectedLeave->hrd_acknowledged_at->format('d/m/Y H:i') : '-' }}
                                </small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        @if ($selectedLeave->status === 'approved')
                        <a href="{{ route('leave.pdf', $selectedLeave->id) }}"
                            target="_blank"
                            rel="noopener"
                            class="btn btn-danger">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
                        </a>
                        @endif
                        <button type="button" wire:click="closeDetailModal" class="btn btn-secondary">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>
</div>