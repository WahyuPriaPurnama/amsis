<?php

namespace App\Models\Customs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CeisaReconciliation extends Model
{
    protected $table = 'ceisa_reconciliations';

    protected $fillable = [
        'subsidiary_id',
        'uploaded_by',
        'ceisa_filename',
        'it_filename',
        'period_start',
        'period_end',
        'total_findings',
        'open_findings',
    ];

    protected function casts(): array
    {
        return [
            'period_start'   => 'date',
            'period_end'     => 'date',
            'total_findings' => 'integer',
            'open_findings'  => 'integer',
        ];
    }

    public function findings(): HasMany
    {
        return $this->hasMany(CeisaReconciliationFinding::class, 'reconciliation_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function recalculateOpenFindings(): void
    {
        $openCount = $this->findings()
            ->where('status', 'TEMUAN')
            ->whereNull('resolved_at')
            ->count();

        $this->forceFill(['open_findings' => $openCount])->save();
    }
}
