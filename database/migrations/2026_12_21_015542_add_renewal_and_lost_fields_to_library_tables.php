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
            $table->unsignedSmallInteger('max_renews')->default(2);
        });

        Schema::table('library_loans', function (Blueprint $table) {
            $table->unsignedSmallInteger('renewal_count')->default(0);
            $table->timestamp('last_renewed_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->foreignId('lost_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('library_loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lost_by');
            $table->dropColumn(['renewal_count', 'last_renewed_at', 'lost_at']);
        });

        Schema::table('library_titles', function (Blueprint $table) {
            $table->dropColumn('max_renews');
        });
    }
};
