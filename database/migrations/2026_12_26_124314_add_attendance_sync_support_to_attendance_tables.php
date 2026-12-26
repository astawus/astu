<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1)->after('status');
        });

        Schema::create('attendance_sync_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('payload_hash', 64);
            $table->foreignId('attendance_session_id')->nullable()->constrained('attendance_sessions')->nullOnDelete();
            $table->unsignedSmallInteger('http_status');
            $table->string('result_status', 20);
            $table->string('conflict_code', 40)->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'idempotency_key']);
            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sync_submissions');

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
