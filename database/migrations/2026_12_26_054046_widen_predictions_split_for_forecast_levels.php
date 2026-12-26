<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predictions', function (Blueprint $table) {
            // Pass 61 stores level_forecast (14 characters) in split, which was created as string(10).
            $table->string('split', 30)->default('training')->change();
        });
    }

    public function down(): void
    {
        Schema::table('predictions', function (Blueprint $table) {
            $table->string('split', 10)->default('training')->change();
        });
    }
};
