<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per WooCommerce order. Holds what the sales table has no
        // columns for (delivery, the 1% payment fee, taxes) and makes order
        // imports idempotent: the unique woo_order_id stops double-recording.
        Schema::create('online_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('woo_order_id')->unique();
            $table->string('woo_order_number')->nullable();
            $table->string('status')->nullable();            // WooCommerce order status
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('paystack_reference')->nullable();
            $table->string('customer_name')->nullable();
            $table->decimal('goods_total', 12, 2)->default(0);    // items after discounts, tax included
            $table->decimal('delivery_total', 12, 2)->default(0);
            $table->decimal('fee_total', 12, 2)->default(0);      // payment processing fee (1%)
            $table->decimal('tax_total', 12, 2)->default(0);      // VAT + NHIL + GETFund
            $table->decimal('order_total', 12, 2)->default(0);    // amount paid
            $table->json('processed_returns')->nullable();        // keys like "refund:123", "cancel"
            $table->json('payload')->nullable();                  // last order data received
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_orders');
    }
};
