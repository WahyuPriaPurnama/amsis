<?php

namespace App\Livewire\Hrd\Leave;

use App\Models\HRD\LeaveBalance;
use App\Models\HRD\LeaveRequest;
use Livewire\Component;
use Livewire\WithPagination;

class LeaveIndex extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    // Filter & Search
    public string $search = '';
    public string $statusFilter = 'all';

    // Modal Detail & Preview 3 Tanda Tangan
    public bool $isDetailModalOpen = false;
    public ?LeaveRequest $selectedLeave = null;

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function openDetailModal(string $id)
    {
        $this->selectedLeave = LeaveRequest::with(['employee.subsidiary', 'bod', 'hrd'])->findOrFail($id);
        $this->isDetailModalOpen = true;
    }

    public function closeDetailModal()
    {
        $this->isDetailModalOpen = false;
        $this->selectedLeave = null;
    }

    /**
     * Tahap 2: Approval Atasan / BOD
     */
    public function approveByBod(string $id)
    {
        $leave = LeaveRequest::findOrFail($id);
        if ($leave->status !== 'pending') {
            return;
        }

        $approver = auth()->user()->employee;
        if (!$approver) {
            session()->flash('error', 'Akun Anda belum terhubung dengan data karyawan (TTD tidak ditemukan).');
            return;
        }

        $leave->update([
            'status'          => 'approved_by_bod',
            'bod_id'          => $approver->id,
            'bod_approved_at' => now(),
        ]);

        session()->flash('message', "Cuti {$leave->employee->nama} disetujui Atasan/BOD. Menunggu diketahui HRD.");
    }

    /**
     * Tahap 3: Diketahui HRD & Pemotongan Kuota
     */
    public function acknowledgeByHrd(string $id)
    {
        $leave = LeaveRequest::findOrFail($id);
        if ($leave->status !== 'approved_by_bod') {
            return;
        }

        $hrd = auth()->user()->employee;
        if (!$hrd) {
            session()->flash('error', 'Akun HRD belum terhubung dengan data karyawan (TTD tidak ditemukan).');
            return;
        }

        $balance = LeaveBalance::where('employee_id', $leave->employee_id)
            ->whereDate('period_start', '<=', $leave->start_date)
            ->whereDate('period_end', '>=', $leave->start_date)
            ->first();

        if (!$balance || $leave->total_days > $balance->remaining_quota) {
            session()->flash('error', 'Gagal memproses: Sisa kuota cuti karyawan sudah tidak mencukupi.');
            return;
        }

        $balance->increment('used_quota', $leave->total_days);

        $leave->update([
            'status'              => 'approved',
            'hrd_id'              => $hrd->id,
            'hrd_acknowledged_at' => now(),
        ]);

        session()->flash('message', "Cuti {$leave->employee->nama} disetujui penuh & diketahui HRD. Kuota terpotong {$leave->total_days} hari.");
    }

    public function rejectLeave(string $id)
    {
        $leave = LeaveRequest::findOrFail($id);
        if (!in_array($leave->status, ['pending', 'approved_by_bod'])) {
            return;
        }

        $leave->update(['status' => 'rejected']);
        session()->flash('message', "Pengajuan cuti {$leave->employee->nama} ditolak.");
    }

    public function render()
    {
        $user = auth()->user();

        $query = LeaveRequest::with(['employee.currentLeaveBalance', 'employee.subsidiary', 'bod', 'hrd']);

        // Filter hak akses subsidiary berdasarkan Role user login
        if (!$user->hasRole('super-admin')) {
            $allowedSubsidiaryIds = $user->roles()
                ->with('subsidiaries')
                ->get()
                ->pluck('subsidiaries')
                ->flatten()
                ->pluck('id')
                ->unique()
                ->toArray();

            $query->whereHas('employee', function ($q) use ($allowedSubsidiaryIds) {
                $q->whereIn('subsidiary_id', $allowedSubsidiaryIds);
            });
        }

        $requests = $query
            ->when($this->search, function ($q) {
                $q->whereHas('employee', function ($emp) {
                    $emp->where('nama', 'like', '%' . $this->search . '%')
                        ->orWhere('nip', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->statusFilter !== 'all', function ($q) {
                $q->where('status', $this->statusFilter);
            })
            ->latest()
            ->paginate(10);

        return view('livewire.hrd.leave.leave-index', compact('requests'));
    }
}
