<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cars', function (Blueprint $table) {
            $table->decimal('prep_costs', 15, 2)->default(0);
        });

        Schema::create('maintenance_records', function (Blueprint $table) {
            $table->id();
            $table->string('record_number', 30)->unique();
            $table->foreignId('car_id')->constrained('cars');
            $table->string('type', 20);
            $table->text('description');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->string('workshop_name', 150)->nullable();
            $table->date('maintenance_date');
            $table->timestamp('completed_at')->nullable();
            $table->decimal('cost', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->boolean('capitalize')->default(false);
            $table->string('status', 20)->default('open'); // open | completed | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['car_id', 'status']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('attachable_type', 100);
            $table->unsignedBigInteger('attachable_id');
            $table->string('title', 100);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('maintenance_records');
        Schema::table('cars', function (Blueprint $table) {
            $table->dropColumn('prep_costs');
        });
    }
};
