<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fee_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('scholarship_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('reference_number', 40)->unique();
            $table->string('source', 20)->default('manual');
            $table->string('direction', 10)->default('credit');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('ETB');
            $table->text('reason');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_adjustments');
    }
};
