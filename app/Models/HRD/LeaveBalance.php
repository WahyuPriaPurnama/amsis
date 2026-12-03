<?php

namespace App\Models\HRD;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'employee_id',
        'total_quota',
        'used_quota',
        'period_start',
        'period_end',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end'   => 'date',
    ];

    /**
     * Accessor untuk menghitung sisa kuota cuti secara otomatis ($balance->remaining_quota)
     */
    public function getRemainingQuotaAttribute(): int
    {
        return max(0, $this->total_quota - $this->used_quota);
    }

    /**
     * Relasi ke data karyawan
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }
}
