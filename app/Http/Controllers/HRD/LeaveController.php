<?php

namespace App\Http\Controllers\HRD;

use App\Http\Controllers\Controller;
use App\Models\HRD\LeaveRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LeaveController extends Controller
{
    public function exportPdf(Request $request, string $id)
    {
        $leave = LeaveRequest::with([
            'employee.subsidiary',
            'employee.currentLeaveBalance',
            'bod',
            'hrd',
        ])->findOrFail($id);

        $user = $request->user();

        if ($user && !$user->hasRole('super-admin')) {
            $allowedSubsidiaryIds = $user->roles()
                ->with('subsidiaries')
                ->get()
                ->pluck('subsidiaries')
                ->flatten()
                ->pluck('id')
                ->unique()
                ->toArray();

            $isOwner = $user->employee && $user->employee->id === $leave->employee_id;
            $inAllowedSubsidiary = in_array($leave->employee?->subsidiary_id, $allowedSubsidiaryIds, true);

            if (!$isOwner && !$inAllowedSubsidiary) {
                abort(403, 'Anda tidak memiliki akses untuk mencetak surat cuti ini.');
            }
        }

        $pdf = Pdf::loadView('pdf.leave-request', compact('leave'))
            ->setPaper([0, 0, 595.28, 420.94], 'portrait');

        $filename = 'Surat_Cuti_'
            . Str::slug($leave->employee?->nama ?? 'karyawan', '_')
            . '_'
            . $leave->start_date->format('Ymd')
            . '.pdf';

        return $pdf->stream($filename);
    }
}
