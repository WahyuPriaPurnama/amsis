<?php

namespace App\Models\Customs;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CeisaReconciliationFinding extends Model
{
    protected $table = 'ceisa_reconciliation_findings';

    protected $fillable = [
        'reconciliation_id',
        'finding_code',
        'temuan',
        'nomor_aju',
        'kode_dokumen',
        'nomor_dokumen',
        'kode_satuan',
        'detail',
        'status',
        'resolved_at',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(CeisaReconciliation::class, 'reconciliation_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'TEMUAN')->whereNull('resolved_at');
    }

    public function isOpen(): bool
    {
        return $this->status === 'TEMUAN' && is_null($this->resolved_at);
    }

    public function markResolved(?int $userId = null): void
    {
        if (! $this->isOpen()) {
            return;
        }

        $this->forceFill([
            'resolved_at' => now(),
            'resolved_by' => $userId ?? auth()->id(),
        ])->save();
    }
}
