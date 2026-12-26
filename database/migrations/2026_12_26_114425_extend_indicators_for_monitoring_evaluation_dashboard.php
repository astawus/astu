<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('educational_indicators', function (Blueprint $table) {
            $table->string('calculation_method', 200)->nullable();
            $table->string('responsible_unit', 120)->nullable();
            $table->decimal('performance_threshold', 10, 2)->nullable();
            $table->string('threshold_direction', 10)->default('at_least');
        });

        Schema::create('indicator_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('category', 40)->default('performance');
            $table->string('metric_key', 60);
            $table->text('definition')->nullable();
            $table->string('numerator_label', 150)->nullable();
            $table->string('denominator_label', 150)->nullable();
            $table->string('calculation_method', 200)->nullable();
            $table->string('data_source', 150)->nullable();
            $table->string('reporting_period', 150)->nullable();
            $table->string('responsible_unit', 120)->nullable();
            $table->decimal('performance_threshold', 10, 2)->nullable();
            $table->string('threshold_direction', 10)->default('at_least');
            $table->string('unit', 20)->default('percent');
            $table->string('data_quality', 20)->default('partial');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'code']);
            $table->index(['school_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_definitions');

        Schema::table('educational_indicators', function (Blueprint $table) {
            $table->dropColumn([
                'calculation_method',
                'responsible_unit',
                'performance_threshold',
                'threshold_direction',
            ]);
        });
    }
};
