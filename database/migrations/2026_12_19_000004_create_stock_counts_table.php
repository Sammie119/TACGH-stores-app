<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable()->unique(); // SC-2026-000123, set after insert
            $table->foreignId('stock_period_id')->constrained('stock_periods');
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('officer_name');
            $table->enum('department', ['stores', 'audit', 'other']);
            $table->string('department_other')->nullable();
            $table->enum('stock_category', ['saleable_stock', 'office_stationery', 'toiletries']);
            $table->uuid('submission_token')->unique(); // guards against double submission
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->index(['stock_period_id', 'branch_id', 'department', 'stock_category'], 'stock_counts_report_idx');
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('quantity_input', 255); // exactly what the officer typed, e.g. "=20+15-5"
            $table->decimal('total_quantity', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
    }
};
