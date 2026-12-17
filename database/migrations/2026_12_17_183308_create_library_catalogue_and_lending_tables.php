<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_titles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('publisher')->nullable();
            $table->string('isbn', 40)->nullable();
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('loan_days')->default(14);
            $table->decimal('fine_per_day', 10, 2)->default(5);
            $table->timestamps();
            $table->index(['school_id', 'title']);
            $table->index(['school_id', 'category']);
        });

        Schema::create('library_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_title_id')->constrained('library_titles')->cascadeOnDelete();
            $table->string('barcode', 60);
            $table->string('status', 20)->default('available');
            $table->string('shelf_location', 80)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'barcode']);
            $table->index(['school_id', 'library_title_id', 'status']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('library_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_copy_id')->constrained('library_copies')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('borrowed_at');
            $table->date('due_date');
            $table->timestamp('returned_at')->nullable();
            $table->string('status', 20)->default('borrowed');
            $table->decimal('fine_amount', 10, 2)->default(0);
            $table->foreignId('fine_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'due_date']);
            $table->index(['school_id', 'student_id', 'status']);
            $table->index(['school_id', 'library_copy_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_loans');
        Schema::dropIfExists('library_copies');
        Schema::dropIfExists('library_titles');
    }
};
