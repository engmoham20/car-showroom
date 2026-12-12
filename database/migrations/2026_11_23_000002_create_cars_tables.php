<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cars', function (Blueprint $table) {
            $table->id();
            $table->string('internal_number', 30)->unique();
            $table->foreignId('brand_id')->constrained('brands');
            $table->foreignId('car_model_id')->constrained('car_models');
            $table->unsignedSmallInteger('year');
            $table->string('color', 50)->nullable();
            $table->string('vin', 32)->nullable()->unique();
            $table->string('plate_number', 30)->nullable()->unique();
            $table->string('body_type', 20)->nullable();
            $table->string('trim', 80)->nullable();
            $table->string('origin_country', 60)->nullable();
            $table->string('engine_type', 60)->nullable();
            $table->string('engine_capacity', 30)->nullable();
            $table->string('fuel_type', 20)->nullable();
            $table->string('transmission', 20)->nullable();
            $table->unsignedTinyInteger('cylinders')->nullable();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->unsignedTinyInteger('doors')->nullable();
            $table->unsignedInteger('mileage')->nullable();
            $table->string('condition', 10)->default('used');
            $table->decimal('purchase_price', 15, 2)->default(0);
            $table->decimal('extra_costs', 15, 2)->default(0);
            $table->decimal('sale_price', 15, 2)->default(0);
            $table->decimal('rent_daily', 15, 2)->default(0);
            $table->decimal('rent_weekly', 15, 2)->default(0);
            $table->decimal('rent_monthly', 15, 2)->default(0);
            $table->boolean('is_for_sale')->default(true);
            $table->boolean('is_for_rent')->default(false);
            $table->text('description')->nullable();
            $table->text('internal_notes')->nullable();
            $table->date('purchase_date')->nullable();
            $table->string('supplier_name', 120)->nullable();
            $table->string('status', 20)->default('available');
            $table->foreignId('purchase_journal_entry_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index(['brand_id', 'year']);
        });

        Schema::create('car_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained('cars')->cascadeOnDelete();
            $table->string('path');
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('car_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained('cars')->cascadeOnDelete();
            $table->string('title', 100);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_documents');
        Schema::dropIfExists('car_images');
        Schema::dropIfExists('cars');
    }
};
