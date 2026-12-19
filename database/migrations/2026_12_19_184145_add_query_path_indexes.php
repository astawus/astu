<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite indexes for the aggregate, reporting and audit query paths added
     * in pass 26 and the dashboard/list screens that feed them.
     */
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->index(['school_id', 'academic_year_id', 'status'], 'enrollments_school_year_status_idx');
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->index(
                ['school_id', 'academic_year_id', 'academic_term_id', 'published_at'],
                'exams_result_scope_idx',
            );
            $table->index(['school_id', 'status'], 'exams_school_status_idx');
        });

        Schema::table('exam_marks', function (Blueprint $table) {
            $table->index(['student_id', 'exam_id'], 'exam_marks_student_exam_idx');
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->index(
                ['student_id', 'attendance_session_id'],
                'attendance_records_student_session_idx',
            );
        });

        $this->dropRedundantSingleIndex(
            'exam_marks',
            'exam_marks_student_id_foreign',
            'exam_marks_student_exam_idx',
        );
        $this->dropRedundantSingleIndex(
            'attendance_records',
            'attendance_records_student_id_foreign',
            'attendance_records_student_session_idx',
        );

        Schema::table('invoices', function (Blueprint $table) {
            $table->index(
                ['school_id', 'academic_year_id', 'invoice_number'],
                'invoices_report_scope_idx',
            );
            $table->index(['school_id', 'status'], 'invoices_school_status_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(
                ['school_id', 'status', 'created_at'],
                'payments_school_status_created_idx',
            );
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['action', 'id'], 'audit_logs_action_id_idx');
        });
    }

    public function down(): void
    {
        $this->dropIndex('audit_logs', 'audit_logs_action_id_idx');
        $this->dropIndex('payments', 'payments_school_status_created_idx');
        $this->dropIndex('invoices', 'invoices_school_status_idx');
        $this->dropIndex('invoices', 'invoices_report_scope_idx');
        $this->dropIndex(
            'attendance_records',
            'attendance_records_student_session_idx',
            'student_id',
            'attendance_records_student_id_foreign',
        );
        $this->dropIndex(
            'exam_marks',
            'exam_marks_student_exam_idx',
            'student_id',
            'exam_marks_student_id_foreign',
        );
        $this->dropIndex('exams', 'exams_school_status_idx');
        $this->dropIndex('exams', 'exams_result_scope_idx');
        $this->dropIndex('student_enrollments', 'enrollments_school_year_status_idx');
    }

    /**
     * MariaDB may replace an implicit foreign-key index with a composite index
     * that shares its leading column. Re-create a supporting index before
     * dropping such a composite so rollback does not violate the FK constraint.
     */
    private function dropIndex(
        string $table,
        string $index,
        ?string $fkColumn = null,
        ?string $replacement = null,
    ): void {
        if ($fkColumn !== null && $replacement !== null && Schema::getConnection()->getDriverName() !== 'sqlite') {
            $supported = collect(Schema::getIndexes($table))->contains(
                fn (array $existing): bool => $existing['name'] !== $index
                    && ($existing['columns'][0] ?? null) === $fkColumn,
            );

            if (! $supported) {
                Schema::table($table, function (Blueprint $blueprint) use ($fkColumn, $replacement) {
                    $blueprint->index($fkColumn, $replacement);
                });
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($index) {
            $blueprint->dropIndex($index);
        });
    }

    /**
     * Remove a redundant FK-leading single-column index only when the composite
     * replacement exists and the database did not already replace it itself.
     */
    private function dropRedundantSingleIndex(string $table, string $singleIndex, string $compositeIndex): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        $indexes = collect(Schema::getIndexes($table));

        if ($indexes->contains(fn (array $index): bool => $index['name'] === $singleIndex)
            && $indexes->contains(fn (array $index): bool => $index['name'] === $compositeIndex)) {
            Schema::table($table, function (Blueprint $blueprint) use ($singleIndex) {
                $blueprint->dropIndex($singleIndex);
            });
        }
    }
};
