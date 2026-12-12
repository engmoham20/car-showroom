<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('account_id')->constrained('financial_accounts');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 30)->unique();
            $table->foreignId('category_id')->constrained('expense_categories');
            $table->decimal('amount', 15, 2);
            $table->date('expense_date')->index();
            $table->string('description', 500);
            $table->string('method', 20);
            $table->foreignId('car_id')->nullable()->constrained('cars');
            $table->foreignId('employee_id')->nullable()->constrained('employees');
            $table->boolean('deduct_from_salary')->default(false);
            $table->foreignId('deduction_id')->nullable()->constrained('employee_deductions')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->string('status', 20)->default('posted');
            $table->string('void_reason', 300)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_number', 30)->unique();
            $table->string('type', 20)->default('general'); // general | car
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->date('purchase_date')->index();
            $table->foreignId('category_id')->nullable()->constrained('expense_categories');
            $table->foreignId('car_id')->nullable()->constrained('cars');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('open'); // open | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('total', 15, 2);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payable_type', 100);
            $table->unsignedBigInteger('payable_id');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->decimal('amount', 15, 2);
            $table->string('method', 20);
            $table->date('payment_date');
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->string('notes', 300)->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();

            $table->index(['payable_type', 'payable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('expense_categories');
    }
};
