<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->string('delivery_email', 190)->nullable()->after('schedule');
            $table->boolean('delivery_offsite')->default(false)->after('delivery_email');
            $table->timestamp('last_delivery_at')->nullable()->after('last_error');
            $table->string('last_delivery_status', 20)->nullable()->after('last_delivery_at');
            $table->string('last_delivery_error', 500)->nullable()->after('last_delivery_status');
        });
    }

    public function down(): void
    {
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_email',
                'delivery_offsite',
                'last_delivery_at',
                'last_delivery_status',
                'last_delivery_error',
            ]);
        });
    }
};
