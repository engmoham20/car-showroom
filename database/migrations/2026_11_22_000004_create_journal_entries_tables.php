<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_number', 30)->unique();
            $table->date('entry_date')->index();
            $table->string('description', 500);
            $table->string('status', 20)->default('posted');
            $table->boolean('is_manual')->default(false);
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries');
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries');
            $table->foreignId('cashbox_session_id')->nullable()->constrained('cashbox_sessions');
            $table->decimal('total_amount', 15, 2);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
            $table->index('status');
        });

        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->foreignId('account_id')->constrained('financial_accounts');
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('description', 255)->nullable();

            $table->index(['account_id', 'journal_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entry_lines');
        Schema::dropIfExists('journal_entries');
    }
};
