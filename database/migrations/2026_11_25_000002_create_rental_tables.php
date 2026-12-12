<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_number', 30)->unique();
            $table->foreignId('car_id')->constrained('cars');
            $table->string('renter_name', 150);
            $table->string('renter_phone', 30);
            $table->string('renter_id_number', 50)->nullable();
            $table->string('renter_address', 255)->nullable();
            $table->string('license_number', 50)->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->unsignedInteger('days');
            $table->decimal('daily_rate', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('charges_total', 15, 2)->default(0);
            $table->decimal('deposit_amount', 15, 2)->default(0);
            $table->decimal('deposit_received', 15, 2)->default(0);
            $table->decimal('deposit_applied', 15, 2)->default(0);
            $table->decimal('deposit_refunded', 15, 2)->default(0);
            $table->string('status', 20)->default('reserved');
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('odometer_out')->nullable();
            $table->unsignedInteger('odometer_in')->nullable();
            $table->dateTime('pickup_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('employee_id')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('rental_journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['car_id', 'status']);
            $table->index(['start_at', 'end_at']);
            $table->index('employee_id');
        });

        Schema::create('rental_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_contract_id')->constrained('rental_contracts');
            $table->string('kind', 20); // rent | deposit | deposit_refund | deposit_applied
            $table->decimal('amount', 15, 2);
            $table->string('method', 20)->nullable();
            $table->date('payment_date');
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->string('notes', 300)->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('rental_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_contract_id')->constrained('rental_contracts');
            $table->string('type', 20);
            $table->decimal('amount', 15, 2);
            $table->string('description', 300)->nullable();
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('rental_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_contract_id')->constrained('rental_contracts');
            $table->string('type', 10); // pickup | return
            $table->unsignedInteger('odometer');
            $table->string('fuel_level', 20);
            $table->text('condition_notes')->nullable();
            $table->text('damages')->nullable();
            $table->foreignId('inspected_by')->constrained('users');
            $table->timestamp('inspected_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_inspections');
        Schema::dropIfExists('rental_charges');
        Schema::dropIfExists('rental_payments');
        Schema::dropIfExists('rental_contracts');
    }
};
