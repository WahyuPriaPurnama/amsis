<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // 1. Maker (Karyawan yang mengajukan cuti)
            $table->foreignUuid('employee_id')->constrained('employees')->onDelete('cascade');

            $table->date('start_date');
            $table->date('end_date');
            $table->integer('total_days');
            $table->text('reason');

            // Status alur: pending -> approved_by_bod -> approved / rejected
            $table->enum('status', ['pending', 'approved_by_bod', 'approved', 'rejected'])->default('pending');

            // 2. Atasan / BOD (Menyetujui)
            $table->foreignUuid('bod_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('bod_approved_at')->nullable();

            // 3. HRD (Mengetahui)
            $table->foreignUuid('hrd_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('hrd_acknowledged_at')->nullable();

            // Catatan penolakan (opsional)
            $table->text('rejection_note')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
