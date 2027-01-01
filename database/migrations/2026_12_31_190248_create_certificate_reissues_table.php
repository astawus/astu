<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_reissues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certificate_id')->constrained('certificates')->cascadeOnDelete();
            $table->foreignId('replacement_certificate_id')->nullable()->constrained('certificates')->nullOnDelete();
            $table->string('reason');
            $table->foreignId('reissued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reissued_at')->nullable();
            $table->timestamps();
            $table->unique('certificate_id');
            $table->index(['school_id', 'reissued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_reissues');
    }
};
