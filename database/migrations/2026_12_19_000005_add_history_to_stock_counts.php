<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_counts', function (Blueprint $table) {
            // sha256 of the key held by the browser that saved the count; only that device may edit it.
            $table->string('edit_key_hash', 64)->nullable()->after('submission_token');
            $table->timestamp('edited_at')->nullable()->after('user_agent');
        });

        Schema::create('stock_count_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->json('snapshot'); // header + items as they were before the edit
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_revisions');
        Schema::table('stock_counts', function (Blueprint $table) {
            $table->dropColumn(['edit_key_hash', 'edited_at']);
        });
    }
};
