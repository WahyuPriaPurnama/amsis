<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ceisa_reconciliation_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reconciliation_id')
                ->constrained('ceisa_reconciliations')
                ->cascadeOnDelete();

            $table->string('finding_code', 64)->index();
            $table->string('temuan');
            $table->string('nomor_aju', 64)->nullable()->index();
            $table->string('kode_dokumen', 16)->nullable()->index();
            $table->string('nomor_dokumen', 64)->nullable()->index();
            $table->string('kode_satuan', 16)->nullable();
            $table->text('detail')->nullable();

            $table->string('status', 24)->default('TEMUAN')->index(); // TEMUAN | OK | NO_DATA
            $table->timestamp('resolved_at')->nullable()->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['reconciliation_id', 'status', 'resolved_at'], 'reconciliation_status_idx');
            $table->index(['reconciliation_id', 'finding_code'], 'reconciliation_code_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ceisa_reconciliation_findings');
    }
};
