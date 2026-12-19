<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QueryIndexCoverageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_query_path_composite_indexes_cover_aggregate_report_and_audit_filters(): void
    {
        $expected = [
            'student_enrollments' => [
                'enrollments_school_year_status_idx' => ['school_id', 'academic_year_id', 'status'],
            ],
            'exams' => [
                'exams_result_scope_idx' => ['school_id', 'academic_year_id', 'academic_term_id', 'published_at'],
                'exams_school_status_idx' => ['school_id', 'status'],
            ],
            'exam_marks' => [
                'exam_marks_student_exam_idx' => ['student_id', 'exam_id'],
            ],
            'attendance_records' => [
                'attendance_records_student_session_idx' => ['student_id', 'attendance_session_id'],
            ],
            'invoices' => [
                'invoices_report_scope_idx' => ['school_id', 'academic_year_id', 'invoice_number'],
                'invoices_school_status_idx' => ['school_id', 'status'],
            ],
            'payments' => [
                'payments_school_status_created_idx' => ['school_id', 'status', 'created_at'],
            ],
            'audit_logs' => [
                'audit_logs_action_id_idx' => ['action', 'id'],
            ],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = collect(Schema::getIndexes($table))
                ->mapWithKeys(fn (array $index): array => [$index['name'] => array_values($index['columns'])])
                ->all();

            foreach ($indexes as $name => $columns) {
                $this->assertArrayHasKey($name, $actual, "Missing {$name} on {$table}.");
                $this->assertSame($columns, $actual[$name], "Index {$name} on {$table} has unexpected columns.");
            }
        }
    }
}
