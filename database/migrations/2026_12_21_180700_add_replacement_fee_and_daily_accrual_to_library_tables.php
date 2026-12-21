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
        Schema::table('library_titles', function (Blueprint $table) {
            $table->decimal('replacement_fee', 10, 2)->default(0);
            $table->boolean('accrue_fines_daily')->default(false);
        });

        Schema::table('library_loans', function (Blueprint $table) {
            $table->unsignedSmallInteger('accrued_fine_days')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('library_loans', function (Blueprint $table) {
            $table->dropColumn('accrued_fine_days');
        });

        Schema::table('library_titles', function (Blueprint $table) {
            $table->dropColumn(['replacement_fee', 'accrue_fines_daily']);
        });
    }
};
