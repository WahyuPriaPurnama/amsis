<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ceisa_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subsidiary_id')->nullable()->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('ceisa_filename');
            $table->string('it_filename'); // Menyimpan nama file SmartOne (kompatibel dengan skema existing)

            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();

            $table->unsignedInteger('total_findings')->default(0);
            $table->unsignedInteger('open_findings')->default(0);

            $table->timestamps();

            $table->index(['subsidiary_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ceisa_reconciliations');
    }
};
