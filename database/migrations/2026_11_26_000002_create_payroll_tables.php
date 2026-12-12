<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM
            $table->string('status', 20)->default('draft');
            $table->decimal('total_gross', 15, 2)->default(0);
            $table->decimal('total_deductions', 15, 2)->default(0);
            $table->decimal('total_advances', 15, 2)->default(0);
            $table->decimal('total_net', 15, 2)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('base_salary', 15, 2)->default(0);
            $table->decimal('allowances_total', 15, 2)->default(0);
            $table->decimal('bonuses_total', 15, 2)->default(0);
            $table->decimal('gross', 15, 2)->default(0);
            $table->decimal('deductions_expense', 15, 2)->default(0);
            $table->decimal('deductions_receivable', 15, 2)->default(0);
            $table->decimal('advances_total', 15, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->json('allowances_detail')->nullable();
            $table->timestamps();

            $table->unique(['payroll_id', 'employee_id']);
        });

        Schema::create('employee_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('amount', 15, 2);
            $table->string('reason', 300);
            $table->date('bonus_date');
            $table->string('status', 20)->default('pending'); // pending | applied | cancelled
            $table->foreignId('payroll_item_id')->nullable()->constrained('payroll_items')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('employee_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('amount', 15, 2);
            $table->string('type', 20); // absence | penalty | damage | other
            $table->string('reason', 300);
            $table->date('deduction_date');
            $table->string('credit_to', 30)->default('salary_expense'); // salary_expense | employee_receivable
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('payroll_item_id')->nullable()->constrained('payroll_items')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
        });

        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('amount', 15, 2);
            $table->date('advance_date');
            $table->string('method', 20);
            $table->decimal('installment', 15, 2)->default(0);
            $table->decimal('repaid_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active'); // active | settled | cancelled
            $table->string('notes', 300)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_advance_id')->constrained('employee_advances');
            $table->foreignId('payroll_item_id')->constrained('payroll_items')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('payroll_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_item_id')->constrained('payroll_items');
            $table->decimal('amount', 15, 2);
            $table->string('method', 20);
            $table->date('payment_date');
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->string('notes', 300)->nullable();
            $table->foreignId('paid_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
        Schema::dropIfExists('advance_repayments');
        Schema::dropIfExists('employee_advances');
        Schema::dropIfExists('employee_deductions');
        Schema::dropIfExists('employee_bonuses');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
    }
};
