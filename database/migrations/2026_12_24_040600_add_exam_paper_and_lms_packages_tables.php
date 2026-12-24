<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->string('paper_path')->nullable();
            $table->string('paper_original_name')->nullable();
            $table->string('paper_mime_type', 150)->nullable();
            $table->unsignedBigInteger('paper_size_bytes')->nullable();
            $table->foreignId('paper_uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paper_uploaded_at')->nullable();
        });

        Schema::create('lms_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('package_type', 20);
            $table->string('original_name');
            $table->string('file_path');
            $table->string('extract_path');
            $table->string('entry_point');
            $table->string('manifest_version', 40)->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'package_type']);
        });

        Schema::create('lms_package_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lms_package_id')->constrained('lms_packages')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('completion_status', 30)->default('not_attempted');
            $table->string('success_status', 30)->nullable();
            $table->decimal('score_raw', 8, 2)->nullable();
            $table->decimal('score_min', 8, 2)->nullable();
            $table->decimal('score_max', 8, 2)->nullable();
            $table->string('lesson_location', 255)->nullable();
            $table->longText('suspend_data')->nullable();
            $table->string('session_time', 60)->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_committed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['lms_package_id', 'student_id']);
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lms_package_attempts');
        Schema::dropIfExists('lms_packages');

        Schema::table('exams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paper_uploaded_by');
            $table->dropColumn([
                'paper_path',
                'paper_original_name',
                'paper_mime_type',
                'paper_size_bytes',
                'paper_uploaded_at',
            ]);
        });
    }
};
