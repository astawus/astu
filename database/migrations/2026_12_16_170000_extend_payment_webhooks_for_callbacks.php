<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_webhooks', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('provider_transaction_id', 120)->nullable()->after('provider');
            $table->unique(['provider', 'provider_transaction_id'], 'payment_webhooks_provider_transaction_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_webhooks', function (Blueprint $table) {
            $table->dropUnique('payment_webhooks_provider_transaction_unique');
            $table->dropConstrainedForeignId('school_id');
            $table->dropColumn('provider_transaction_id');
        });
    }
};
