<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->string('snapshot_format', 10)->default('csv')->after('schedule');
        });
    }

    public function down(): void
    {
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->dropColumn('snapshot_format');
        });
    }
};
