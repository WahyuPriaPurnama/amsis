<?php

namespace App\Console\Commands;

use App\Models\HRD\Employee;
use App\Models\HRD\LeaveBalance;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResetEmployeeLeaveQuota extends Command
{
    protected $signature = 'leave:reset-quota';
    protected $description = 'Otomatiskan generasi dan reset jatah cuti bulanan/tahunan berdasarkan tanggal masuk kerja';

    public function handle()
    {
        $today = Carbon::today();
        $employees = Employee::all();

        foreach ($employees as $employee) {
            $entryDate = Carbon::parse($employee->tgl_masuk);

            if ($entryDate->diffInMonths($today) < 12) {
                continue;
            }

            $activeBalance = LeaveBalance::where('employee_id', $employee->id)
                ->where('period_start', '<=', $today)
                ->where('period_end', '>=', $today)
                ->first();

   
            if (!$activeBalance) {
   
                $periodStart = Carbon::create($today->year, $entryDate->month, $entryDate->day);

                if ($today->lt($periodStart)) {
                    $periodStart->subYear();
                }

                $periodEnd = (clone $periodStart)->addYear()->subDay();

                LeaveBalance::create([
                    'id' => (string) Str::uuid(),
                    'employee_id' => $employee->id,
                    'total_quota' => 12,
                    'used_quota' => 0,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                ]);
            }
        }

        $this->info('Pembaruan kuota cuti berhasil diproses.');
    }
}
