<div class="container mt-3">
    {{-- Alert Update Fitur --}}
    @if (Auth::check() && Auth::user()->hasRole('employee') && session('feature_changes'))
    <div class="alert alert-info alert-dismissible fade show" role="alert">
        <h5 class="alert-heading">🔔 Update Terbaru:</h5>
        <ul class="mb-0">
            @foreach (session('feature_changes') as $date => $note)
            <li><strong>{{ $date }}:</strong> {{ $note }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    {{-- Alert Feedback Aksi --}}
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

    @php
    $leaveBalance = $employee->currentLeaveBalance;
    $monthsWorked = $employee->tgl_masuk ? \Carbon\Carbon::parse($employee->tgl_masuk)->diffInMonths(now()) : 0;
    @endphp

    @component('components.card')
    @slot('header')
    👤 {{ $employee->nama }}
    @endslot

    {{-- Top Action Bar & Logo --}}
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="{{ route('employees.index') }}"
                class="btn btn-secondary btn-sm rounded-3 d-inline-flex align-items-center justify-content-center px-3 py-2"
                wire:navigate>
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>

            @can('employee.edit')
            <x-buttons.edit href="{{ route('employees.edit', ['employee' => $employee->id]) }}" wire:navigate></x-buttons.edit>
            <x-buttons.pdf href="{{ route('employee.pdf', ['employee' => $employee->id]) }}"></x-buttons.pdf>
            @endcan

            @can('employee.delete')
            <button type="button"
                class="btn btn-danger btn-sm rounded-3 d-inline-flex align-items-center justify-content-center px-3 py-2"
                wire:click="deleteEmployee"
                wire:confirm="Yakin mau hapus {{ $employee->nama }}?"
                wire:loading.attr="disabled">
                <i class="bi bi-trash-fill me-1"></i> Hapus
            </button>
            @endcan
        </div>

        @if ($employee->subsidiary?->logo)
        <img src="{{ Storage::url('subsidiary/logo/' . $employee->subsidiary->logo) }}"
            class="img-fluid ms-auto me-md-3"
            alt="Logo {{ $employee->subsidiary->name }}"
            style="max-width: 200px; height: auto;">
        @endif
    </div>

    <section class="bg-light py-3 py-md-4 py-xl-5 rounded">
        <div class="container-fluid">
            <div class="row gy-4">
                {{-- Left Sidebar: Profile Card --}}
                <div class="col-12 col-lg-4 col-xl-3">
                    <div class="card widget-card border-light shadow-sm">
                        <div class="card-header text-bg-secondary fw-semibold">
                            {{ $employee->subsidiary?->name ?? 'Perusahaan Tidak Ditemukan' }}
                        </div>
                        <div class="card-body text-center">
                            <div class="mb-3">
                                @php
                                $fotoPath = $employee->pp
                                ? Storage::url('public/foto_profil/' . $employee->pp)
                                : Storage::url('public/foto_profil/default.png');
                                @endphp
                                <img class="img-thumbnail rounded-circle shadow-sm"
                                    style="width: 140px; height: 140px; object-fit: cover;"
                                    oncontextmenu="return false"
                                    src="{{ $fotoPath }}"
                                    alt="Foto Profil {{ $employee->nama }}" />
                            </div>

                            <h5 class="mb-1 fw-bold">👤 {{ $employee->nama }}</h5>
                            <p class="text-muted small mb-1">📧 {{ $employee->user?->email ?? '-' }}</p>
                            <p class="text-muted small mb-2">🎂 Usia: {{ $age }} Tahun</p>
                            <p class="text-secondary fw-semibold mb-3">💼 {{ $employee->posisi ?? '-' }}</p>

                            <hr>

                            {{-- Status Kepegawaian & Kontrak --}}
                            <div class="text-center small">
                                <i class="bi bi-person-fill me-1"></i>
                                <span class="fw-bold">{{ $employee->status_peg ?? '-' }}</span><br>

                                @if ($employee->status_peg === 'PKWT' && $contractStatus)
                                <i class="bi bi-calendar-week me-1"></i>
                                {{ $contractStatus['date_formatted'] }}<br>

                                @if ($contractStatus['is_expired'])
                                <span class="badge bg-danger mt-1">{{ $contractStatus['text'] }}</span>
                                @else
                                <span class="badge bg-success-subtle text-success border border-success-subtle mt-1">
                                    {{ $contractStatus['text'] }}
                                </span>
                                @endif
                                @endif
                            </div>

                            <hr>

                            {{-- Ringkasan Sisa Cuti Tahunan --}}
                            <div class="text-center small">
                                <div class="text-muted mb-1">
                                    <i class="bi bi-calendar2-check me-1 text-primary"></i> Sisa Cuti Tahunan
                                </div>
                                @if ($monthsWorked < 12)
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                    Belum Punya ({{ (int) floor($monthsWorked) }}/12 Bln)
                                    </span>
                                    @elseif ($leaveBalance)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6 px-3 py-1">
                                        {{ $leaveBalance->remaining_quota }} / {{ $leaveBalance->total_quota }} Hari
                                    </span>
                                    <div class="text-muted mt-1" style="font-size: 11px;">
                                        Reset: {{ $leaveBalance->period_end->copy()->addDay()->format('d/m/Y') }}
                                    </div>
                                    @else
                                    <span class="badge bg-secondary-subtle text-secondary">Kuota Belum Aktif</span>
                                    @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Right Main Content: Tabs Detail Data --}}
                <div class="col-12 col-lg-8 col-xl-9">
                    <div class="card widget-card border-light shadow-sm" x-data="{ activeTab: 'organisasi' }">
                        <div class="card-body p-4">
                            {{-- Tab Navigation --}}
                            <ul class="nav nav-tabs" role="tablist">
                                <li class="nav-item">
                                    <button class="nav-link" :class="{ 'active': activeTab === 'organisasi' }" @click="activeTab = 'organisasi'">Organisasi</button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" :class="{ 'active': activeTab === 'biodata' }" @click="activeTab = 'biodata'">Biodata</button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" :class="{ 'active': activeTab === 'emergency' }" @click="activeTab = 'emergency'">Kontak Darurat</button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" :class="{ 'active': activeTab === 'lampiran' }" @click="activeTab = 'lampiran'">Lampiran</button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" :class="{ 'active': activeTab === 'cuti' }" @click="activeTab = 'cuti'">Cuti Tahunan</button>
                                </li>
                            </ul>

                            <div class="tab-content pt-4">
                                {{-- TAB 1: ORGANISASI --}}
                                <div class="tab-pane fade show" :class="{ 'active': activeTab === 'organisasi' }" x-show="activeTab === 'organisasi'">
                                    <div class="row g-0">
                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">NIP</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->nip ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Nama Lengkap</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->nama }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Perusahaan</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->subsidiary?->name ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Divisi</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->divisi ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Departemen</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->departemen ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Seksi</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->seksi ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Jabatan</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->posisi ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Tgl Masuk / Masa Kerja</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $masaKerja }}</div>
                                    </div>
                                </div>

                                {{-- TAB 2: BIODATA --}}
                                <div class="tab-pane fade show" :class="{ 'active': activeTab === 'biodata' }" x-show="activeTab === 'biodata'">
                                    <div class="row g-0">
                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">NIK</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->nik ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Tempat Lahir</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->tmpt_lahir ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Tanggal Lahir</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">
                                            {{ $employee->tgl_lahir ? \Carbon\Carbon::parse($employee->tgl_lahir)->isoFormat('dddd, D MMMM YYYY') : '-' }}
                                        </div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Jenis Kelamin</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">
                                            {{ $employee->jenis_kelamin === 'L' ? 'Laki-laki' : ($employee->jenis_kelamin === 'P' ? 'Perempuan' : '-') }}
                                        </div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Alamat</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->alamat ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">No. Telepon</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->no_telp ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Email</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->email ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Pendidikan Terakhir</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->pend_trkhr ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Jurusan</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->jurusan ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Tahun Lulus</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->thn_lulus ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Nama Ibu</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->nama_ibu ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">NPWP</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->npwp ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Status Pernikahan</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->status ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Jumlah Anak</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->jml_ank ?? '0' }}</div>
                                    </div>
                                </div>

                                {{-- TAB 3: KONTAK DARURAT --}}
                                <div class="tab-pane fade show" :class="{ 'active': activeTab === 'emergency' }" x-show="activeTab === 'emergency'">
                                    <div class="row g-0">
                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Nama</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->nama_kd ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">No. Telepon</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->no_kd ?? '-' }}</div>

                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Hubungan</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">{{ $employee->hubungan ?? '-' }}</div>
                                    </div>
                                </div>

                                {{-- TAB 4: LAMPIRAN BERKAS --}}
                                <div class="tab-pane fade show" :class="{ 'active': activeTab === 'lampiran' }" x-show="activeTab === 'lampiran'">
                                    <div class="row g-0">
                                        @php
                                        $attachments = [
                                        ['label' => 'Foto Profil', 'field' => 'pp', 'route' => 'employee.pp', 'param' => 'pp'],
                                        ['label' => 'KTP', 'field' => 'ktp', 'route' => 'employee.ktp', 'param' => 'ktp'],
                                        ['label' => 'NPWP', 'field' => 'npwp2', 'route' => 'employee.npwp', 'param' => 'npwp'],
                                        ['label' => 'Kartu Keluarga', 'field' => 'kk', 'route' => 'employee.kk', 'param' => 'kk'],
                                        ['label' => 'BPJS Ketenagakerjaan', 'field' => 'bpjs_ket', 'route' => 'employee.bpjs_ket', 'param' => 'bpjs_ket'],
                                        ['label' => 'BPJS Kesehatan', 'field' => 'bpjs_kes', 'route' => 'employee.bpjs_kes', 'param' => 'bpjs_kes'],
                                        ['label' => 'Tanda Tangan', 'field' => 'ttd', 'route' => 'employee.ttd', 'param' => 'ttd'],
                                        ];
                                        @endphp

                                        @foreach ($attachments as $doc)
                                        <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">{{ $doc['label'] }}</div>
                                        <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">
                                            @if (!$employee->{$doc['field']})
                                            <span class="text-muted font-monospace">kosong</span>
                                            @else
                                            <x-buttons.download href="{{ route($doc['route'], [$doc['param'] => $employee->{$doc['field']}, 'name' => $employee->nama]) }}"></x-buttons.download>
                                            @endif
                                        </div>
                                        @endforeach
                                    </div>
                                </div>

                                {{-- TAB 5: CUTI TAHUNAN --}}
                                <div class="tab-pane fade show" :class="{ 'active': activeTab === 'cuti' }" x-show="activeTab === 'cuti'">
                                    @if ($monthsWorked < 12)
                                        <div class="alert alert-warning mb-0">
                                        <i class="bi bi-info-circle-fill me-2"></i>
                                        Masa kerja karyawan baru <strong>{{ floor($monthsWorked) }} bulan</strong> (Tanggal Masuk: {{ \Carbon\Carbon::parse($employee->tgl_masuk)->format('d/m/Y') }}).
                                        Jatah cuti tahunan (12 hari) akan aktif otomatis setelah masa kerja 12 bulan pada <strong>{{ \Carbon\Carbon::parse($employee->tgl_masuk)->addYear()->format('d/m/Y') }}</strong>.
                                </div>
                                @elseif ($leaveBalance)
                                {{-- Ringkasan Kuota --}}
                                <div class="row g-3 mb-4 text-center">
                                    <div class="col-md-4">
                                        <div class="p-3 border rounded bg-light">
                                            <small class="text-muted d-block">Total Kuota Periode Ini</small>
                                            <span class="fs-4 fw-bold text-dark">{{ $leaveBalance->total_quota }} Hari</span>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="p-3 border rounded bg-light">
                                            <small class="text-muted d-block">Cuti Terpakai</small>
                                            <span class="fs-4 fw-bold text-danger">{{ $leaveBalance->used_quota }} Hari</span>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="p-3 border rounded bg-primary-subtle border-primary">
                                            <small class="text-primary fw-semibold d-block">Sisa Kuota Cuti</small>
                                            <span class="fs-4 fw-bold text-primary">{{ $leaveBalance->remaining_quota }} Hari</span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Detail Periode --}}
                                <div class="row g-0 mb-4">
                                    <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Periode Berlaku</div>
                                    <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">
                                        {{ $leaveBalance->period_start->format('d/m/Y') }} s/d {{ $leaveBalance->period_end->format('d/m/Y') }}
                                    </div>

                                    <div class="col-5 col-md-3 bg-light border-bottom p-2 fw-semibold">Jadwal Reset Kuota</div>
                                    <div class="col-7 col-md-9 bg-light border-start border-bottom p-2">
                                        {{ $leaveBalance->period_end->copy()->addDay()->format('d F Y') }}
                                    </div>
                                </div>

                                {{-- Header Riwayat & Tombol Ajukan Cuti --}}
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="fw-bold mb-0">Riwayat Pengajuan Cuti Terakhir</h6>
                                    @if ($leaveBalance->remaining_quota > 0)
                                    <button type="button" wire:click="openLeaveModal" class="btn btn-primary btn-sm">
                                        <i class="bi bi-plus-circle me-1"></i> Ajukan Cuti
                                    </button>
                                    @endif
                                </div>

                                {{-- Tabel Riwayat Pengajuan Cuti --}}
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light text-center">
                                            <tr>
                                                <th>Tanggal Cuti</th>
                                                <th>Durasi</th>
                                                <th class="text-start">Alasan</th>
                                                <th>Status Approval</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($employee->leaveRequests()->latest()->take(5)->get() as $req)
                                            <tr class="text-center">
                                                <td>{{ $req->start_date->format('d/m/Y') }} - {{ $req->end_date->format('d/m/Y') }}</td>
                                                <td>{{ $req->total_days }} Hari</td>
                                                <td class="text-start">{{ $req->reason }}</td>
                                                <td>
                                                    @if ($req->status === 'pending')
                                                    <span class="badge bg-warning text-dark">Menunggu Atasan/BOD</span>
                                                    @elseif ($req->status === 'approved_by_bod')
                                                    <span class="badge bg-primary">Menunggu HRD</span>
                                                    @elseif ($req->status === 'approved')
                                                    <span class="badge bg-success">Disetujui Lengkap</span>
                                                    @else
                                                    <span class="badge bg-danger">Ditolak</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @empty
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-3">Belum ada riwayat pengajuan cuti.</td>
                                            </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                @else
                                <div class="alert alert-secondary mb-0">
                                    Kuota cuti periode berjalan belum ter-generate untuk karyawan ini.
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
</div>
</section>

{{-- Modal Form Pengajuan Cuti --}}
@if ($showLeaveModal && $leaveBalance)
<div class="modal show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.5); z-index: 1055;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-calendar-plus me-2"></i>Form Pengajuan Cuti</h5>
                <button type="button" wire:click="closeLeaveModal" class="btn-close btn-close-white"></button>
            </div>
            <form wire:submit.prevent="submitLeaveRequest">
                <div class="modal-body">
                    <div class="alert alert-info py-2 small mb-3">
                        Sisa kuota cuti Anda saat ini: <strong>{{ $leaveBalance->remaining_quota }} Hari</strong>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Tanggal Mulai <span class="text-danger">*</span></label>
                            <input type="date" class="form-control @error('leave_start_date') is-invalid @enderror" wire:model="leave_start_date">
                            @error('leave_start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Tanggal Selesai <span class="text-danger">*</span></label>
                            <input type="date" class="form-control @error('leave_end_date') is-invalid @enderror" wire:model="leave_end_date">
                            @error('leave_end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Alasan Cuti <span class="text-danger">*</span></label>
                        <textarea class="form-control @error('leave_reason') is-invalid @enderror" rows="3" wire:model="leave_reason" placeholder="Jelaskan keperluan cuti Anda..."></textarea>
                        @error('leave_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" wire:click="closeLeaveModal" class="btn btn-secondary">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="submitLeaveRequest">Kirim Pengajuan</span>
                        <span wire:loading wire:target="submitLeaveRequest">Mengirim...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endcomponent
</div>