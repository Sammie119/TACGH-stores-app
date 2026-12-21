<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_periods', function (Blueprint $table) {
            $table->string('name')->default('')->after('id'); // e.g. "Year-end count 2026"
        });

        // Name existing periods after their date range so the unique index can be added.
        foreach (DB::table('stock_periods')->get() as $p) {
            $name = date('d M Y', strtotime($p->start_date)) . ' - ' . date('d M Y', strtotime($p->end_date));
            if (DB::table('stock_periods')->where('name', $name)->exists()) {
                $name .= ' (#' . $p->id . ')';
            }
            DB::table('stock_periods')->where('id', $p->id)->update(['name' => $name]);
        }

        Schema::table('stock_periods', function (Blueprint $table) {
            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::table('stock_periods', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->dropColumn('name');
        });
    }
};
