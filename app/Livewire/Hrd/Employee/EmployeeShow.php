<?php

namespace App\Livewire\Hrd\Employee;

use App\Models\HRD\Employee;
use App\Models\HRD\LeaveRequest;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class EmployeeShow extends Component
{
    public Employee $employee;
    public bool $showLeaveModal = false;
    public $leave_start_date;
    public $leave_end_date;
    public $leave_reason;

    public function mount($employee)
    {
        if ($employee instanceof Employee) {
            $this->employee = $employee->load(['subsidiary', 'user', 'currentLeaveBalance']);
        } else {
            $this->employee = Employee::with(['subsidiary', 'user', 'currentLeaveBalance'])->findOrFail($employee);
        }
    }

    public function deleteEmployee()
    {
        try {
            // Hapus data karyawan
            $this->employee->delete();

            session()->flash('success', 'Data karyawan berhasil dihapus.');
            return $this->redirectRoute('employees.index', navigate: true);
        } catch (\Throwable $e) {
            // Tangkap semua jenis exception (QueryException, PDOException, dll)
            $errorCode = $e->getCode();
            $errorMessage = $e->getMessage();

            // Cek jika error mengandung SQLState 23000 (Foreign Key Constraint)
            if ($errorCode == 23000 || str_contains($errorMessage, '23000') || str_contains($errorMessage, '1451')) {
                session()->flash('error', 'Data tidak dapat dihapus karena masih memiliki riwayat RO dan RFP.');
                return;
            }

            session()->flash('error', 'Terjadi kesalahan saat menghapus data: ' . $e->getMessage());
        }
    }

    public function openLeaveModal()
    {
        $this->reset(['leave_start_date', 'leave_end_date', 'leave_reason']);
        $this->resetValidation();
        $this->showLeaveModal = true;
    }

    public function closeLeaveModal()
    {
        $this->showLeaveModal = false;
    }

    public function submitLeaveRequest()
    {
        $this->validate([
            'leave_start_date' => 'required|date|after_or_equal:today',
            'leave_end_date'   => 'required|date|after_or_equal:leave_start_date',
            'leave_reason'     => 'required|string|min:5',
        ], [
            'leave_start_date.required'       => 'Tanggal mulai cuti wajib diisi.',
            'leave_start_date.after_or_equal' => 'Tanggal mulai minimal hari ini.',
            'leave_end_date.required'         => 'Tanggal selesai cuti wajib diisi.',
            'leave_end_date.after_or_equal'   => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'leave_reason.required'           => 'Alasan cuti wajib diisi.',
            'leave_reason.min'                => 'Alasan minimal 5 karakter.',
        ]);

        $balance = $this->employee->currentLeaveBalance;

        if (!$balance) {
            session()->flash('error', 'Kuota cuti aktif Anda belum tersedia.');
            return;
        }

        $startDate = Carbon::parse($this->leave_start_date);
        $endDate   = Carbon::parse($this->leave_end_date);
        $totalDays = $startDate->diffInDays($endDate) + 1;

        // Cek total hari cuti yang masih dalam proses approval (pending & approved_by_bod)
        $pendingDays = $this->employee->leaveRequests()
            ->whereIn('status', ['pending', 'approved_by_bod'])
            ->sum('total_days');

        if (($totalDays + $pendingDays) > $balance->remaining_quota) {
            $sisaEfektif = max(0, $balance->remaining_quota - $pendingDays);
            $this->addError('leave_end_date', "Pengajuan ({$totalDays} hari) melebihi sisa kuota efektif Anda ({$sisaEfektif} hari).");
            return;
        }

        LeaveRequest::create([
            'employee_id' => $this->employee->id,
            'start_date'  => $startDate->toDateString(),
            'end_date'    => $endDate->toDateString(),
            'total_days'  => $totalDays,
            'reason'      => $this->leave_reason,
            'status'      => 'pending',
        ]);

        $this->closeLeaveModal();
        $this->employee->load('currentLeaveBalance');
        session()->flash('message', "Pengajuan cuti selama {$totalDays} hari berhasil dikirim dan menunggu persetujuan.");
    }

    public function render()
    {
        // 1. Hitung Umur
        $age = $this->employee->tgl_lahir
            ? Carbon::parse($this->employee->tgl_lahir)->age
            : '-';

        // 2. Hitung Masa Kerja
        $masaKerja = 'Belum ada data';
        if ($this->employee->tgl_masuk) {
            $start = Carbon::parse($this->employee->tgl_masuk);
            $diff  = $start->diff(Carbon::now());
            $masaKerja = $start->isoFormat('dddd, D MMMM YYYY') . " / {$diff->y} Tahun {$diff->m} Bulan {$diff->d} Hari";
        }

        // 3. Hitung Status & Sisa Kontrak PKWT
        $contractStatus = null;
        if ($this->employee->status_peg === 'PKWT' && $this->employee->akhir_kontrak) {
            $akhir = Carbon::parse($this->employee->akhir_kontrak);
            $daysRemaining = (int) floor(Carbon::now()->diffInDays($akhir, false));

            if ($daysRemaining < 0) {
                $contractStatus = [
                    'is_expired' => true,
                    'text' => 'Kontrak sudah berakhir',
                    'date_formatted' => $akhir->format('d M Y')
                ];
            } else {
                $raw = Carbon::now()->diffInDays($akhir, false);
                $days = floor($raw);
                $hours = floor(($raw - $days) * 24);
                $minutes = floor((($raw - $days) * 24 - $hours) * 60);

                $contractStatus = [
                    'is_expired' => false,
                    'text' => "Sisa {$days} hari {$hours} jam {$minutes} menit",
                    'date_formatted' => $akhir->format('d M Y')
                ];
            }
        }

        return view('livewire.hrd.employee.employee-show', [
            'age'            => $age,
            'masaKerja'      => $masaKerja,
            'contractStatus' => $contractStatus,
        ])->title("Biodata " . $this->employee->nama);
    }
}
