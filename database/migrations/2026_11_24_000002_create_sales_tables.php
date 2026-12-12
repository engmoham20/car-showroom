<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 30)->unique();
            $table->date('sale_date')->index();
            $table->foreignId('car_id')->constrained('cars');
            $table->string('buyer_name', 150);
            $table->string('buyer_phone', 30)->nullable();
            $table->string('buyer_id_number', 50)->nullable();
            $table->string('buyer_address', 255)->nullable();
            $table->decimal('list_price', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('final_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('cost_at_sale', 15, 2)->default(0);
            $table->string('status', 20)->default('completed');
            $table->text('notes')->nullable();
            $table->foreignId('employee_id')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('sale_journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('employee_id');
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->string('method', 20);
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->string('notes', 300)->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sales');
    }
};
