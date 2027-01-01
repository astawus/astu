<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('merged_into_student_id')->nullable()->after('user_id')->index();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('students', function (Blueprint $table) {
                $table->foreign('merged_into_student_id')
                    ->references('id')
                    ->on('students')
                    ->nullOnDelete();
            });
        }

        Schema::create('student_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->foreignId('target_student_id')->constrained('students')->cascadeOnDelete();
            $table->json('source_snapshot');
            $table->json('target_snapshot_before');
            $table->json('moved_fields')->nullable();
            $table->json('record_counts');
            $table->json('conflicts');
            $table->string('reason', 500)->nullable();
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('merged_at');
            $table->timestamps();
            $table->index(['school_id', 'merged_at']);
            $table->index(['school_id', 'target_student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_merges');

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('students', function (Blueprint $table) {
                $table->dropForeign(['merged_into_student_id']);
            });
        }

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['merged_into_student_id']);
            $table->dropColumn('merged_into_student_id');
        });
    }
};
