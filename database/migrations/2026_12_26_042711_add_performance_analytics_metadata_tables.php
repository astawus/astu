<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predictive_models', function (Blueprint $table) {
            $table->string('level', 30)->default('student');
            $table->string('model_type', 50)->default('multiple_linear_regression');
            $table->string('target_label', 120)->nullable();
            $table->date('training_period_start')->nullable();
            $table->date('training_period_end')->nullable();
            $table->date('testing_period_start')->nullable();
            $table->date('testing_period_end')->nullable();
            $table->string('validation_method', 80)->nullable();
            $table->json('metrics')->nullable();
            $table->json('correlations')->nullable();
            $table->json('descriptive_statistics')->nullable();
            $table->json('simple_regressions')->nullable();
            $table->json('trend')->nullable();
            $table->json('metadata')->nullable();
            $table->decimal('outcome_threshold', 6, 2)->nullable();
            $table->text('limitations')->nullable();
            $table->timestamp('prediction_date')->nullable();
        });

        Schema::table('predictions', function (Blueprint $table) {
            $table->string('entity_type', 30)->default('student');
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('entity_label', 150)->nullable();
            $table->unsignedBigInteger('grade_level_id')->nullable();
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('academic_year_id')->nullable();
            $table->unsignedBigInteger('academic_term_id')->nullable();
            $table->string('target_period', 80)->nullable();
            $table->boolean('is_estimated')->default(true);
            $table->decimal('confidence_lower', 8, 2)->nullable();
            $table->decimal('confidence_upper', 8, 2)->nullable();
            $table->decimal('residual', 8, 2)->nullable();
            $table->string('classification_label', 30)->nullable();
            $table->decimal('classification_probability', 6, 4)->nullable();
            $table->timestamp('prediction_date')->nullable();

            $table->index(['predictive_model_id', 'split'], 'predictions_model_split_idx');
            $table->index(['school_id', 'entity_type'], 'predictions_school_entity_idx');
        });

        DB::table('predictions')->whereNull('entity_id')->update([
            'entity_type' => 'student',
            'entity_id' => DB::raw('student_id'),
        ]);
    }

    public function down(): void
    {
        // MariaDB may let the composite indexes replace the single-column indexes
        // used by the existing foreign keys, so restore them before dropping ours.
        foreach ([
            'predictive_model_id' => 'predictions_predictive_model_id_foreign',
            'school_id' => 'predictions_school_id_foreign',
        ] as $column => $indexName) {
            if (! Schema::hasIndex('predictions', [$column])) {
                Schema::table('predictions', function (Blueprint $table) use ($column, $indexName) {
                    $table->index($column, $indexName);
                });
            }
        }

        Schema::table('predictions', function (Blueprint $table) {
            $table->dropIndex('predictions_model_split_idx');
            $table->dropIndex('predictions_school_entity_idx');
            $table->dropColumn([
                'entity_type', 'entity_id', 'entity_label', 'grade_level_id', 'section_id',
                'course_id', 'academic_year_id', 'academic_term_id', 'target_period',
                'is_estimated', 'confidence_lower', 'confidence_upper', 'residual',
                'classification_label', 'classification_probability', 'prediction_date',
            ]);
        });

        Schema::table('predictive_models', function (Blueprint $table) {
            $table->dropColumn([
                'level', 'model_type', 'target_label', 'training_period_start',
                'training_period_end', 'testing_period_start', 'testing_period_end',
                'validation_method', 'metrics', 'correlations', 'descriptive_statistics',
                'simple_regressions', 'trend', 'metadata', 'outcome_threshold',
                'limitations', 'prediction_date',
            ]);
        });
    }
};
