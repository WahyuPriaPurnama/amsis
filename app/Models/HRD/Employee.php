<?php

namespace App\Models\HRD;

use App\Models\User;
use App\Models\HRD\Subsidiary;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    use HasFactory, HasUuids;
    protected $guarded = [];
    protected $casts = ['tgl_masuk' => 'date'];

    public function leaveBalances()
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function currentLeaveBalance(): HasOne
    {
        return $this->hasOne(LeaveBalance::class)
            ->where('period_start', '<=', now())
            ->where('period_end', '>=', now());
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function subsidiary()
    {
        return $this->belongsTo(Subsidiary::class);
    }

    public function scopeIndex($query)
    {
        return $query->with('subsidiary');
    }
    protected static function booted()
    {
        static::deleting(function ($employee) {
            // Delete related user if exists
            if ($employee->user) {
                $employee->user->delete();
            }
        });
    }

    public function user()
    {
        return $this->hasOne(User::class, 'employee_id');
    }
}
