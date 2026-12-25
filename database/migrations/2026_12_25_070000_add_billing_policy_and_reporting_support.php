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
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('optional_pricing_enabled')->default(false)->after('is_free');
        });

        Schema::table('fee_structures', function (Blueprint $table) {
            $table->date('effective_date')->nullable()->after('due_date');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->after('fee_structure_id')->constrained()->nullOnDelete();
            $table->string('fee_category', 40)->nullable()->after('category');
            $table->string('billing_period', 30)->nullable()->after('fee_category');
            $table->decimal('discount_amount', 12, 2)->default(0)->after('amount');
            $table->decimal('scholarship_amount', 12, 2)->default(0)->after('discount_amount');
            $table->index(['school_id', 'student_id', 'category', 'course_id'], 'invoices_student_category_course_index');
        });

        Schema::create('fee_exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fee_category', 40)->default('lms_access');
            $table->string('reason');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id', 'fee_category', 'is_active'], 'fee_exemptions_lookup_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fee_exemptions');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_student_category_course_index');
            $table->dropConstrainedForeignId('course_id');
            $table->dropColumn(['fee_category', 'billing_period', 'discount_amount', 'scholarship_amount']);
        });

        Schema::table('fee_structures', function (Blueprint $table) {
            $table->dropColumn('effective_date');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('optional_pricing_enabled');
        });
    }
};
