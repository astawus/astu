<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('timetable_session_id')->constrained('timetable_sessions')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('absent_teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('substitute_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'timetable_session_id', 'date'], 'timetable_substitution_unique');
            $table->index(['school_id', 'date']);
            $table->index(['school_id', 'substitute_teacher_id', 'date'], 'timetable_substitution_sub_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_substitutions');
    }
};
