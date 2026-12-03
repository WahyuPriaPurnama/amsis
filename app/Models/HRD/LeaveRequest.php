<?php

namespace App\Models\HRD;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'employee_id',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'status',
        'bod_id',
        'bod_approved_at',
        'hrd_id',
        'hrd_acknowledged_at',
        'rejection_note',
    ];

    protected $casts = [
        'start_date'          => 'date',
        'end_date'            => 'date',
        'bod_approved_at'     => 'datetime',
        'hrd_acknowledged_at' => 'datetime',
    ];

    // 1. Maker (Pemohon Cuti)
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    // 2. Atasan / BOD
    public function bod(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'bod_id', 'id');
    }

    // 3. HRD (Mengetahui)
    public function hrd(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hrd_id', 'id');
    }
}
