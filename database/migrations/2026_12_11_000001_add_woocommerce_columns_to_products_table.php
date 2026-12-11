<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Link to the matching WooCommerce product (or variation, when woo_parent_id is set)
            $table->unsignedBigInteger('woo_product_id')->nullable()->after('is_active');
            $table->unsignedBigInteger('woo_parent_id')->nullable()->after('woo_product_id');
            // Hash of the last payload WooCommerce accepted; a mismatch means "needs sync"
            $table->string('woo_synced_hash', 64)->nullable()->after('woo_parent_id');
            // Image path last sent, so images are only uploaded when they change
            $table->string('woo_image')->nullable()->after('woo_synced_hash');
            $table->timestamp('woo_synced_at')->nullable()->after('woo_image');
            $table->index('woo_product_id');
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->unsignedBigInteger('woo_category_id')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['woo_product_id']);
            $table->dropColumn(['woo_product_id', 'woo_parent_id', 'woo_synced_hash', 'woo_image', 'woo_synced_at']);
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn('woo_category_id');
        });
    }
};
