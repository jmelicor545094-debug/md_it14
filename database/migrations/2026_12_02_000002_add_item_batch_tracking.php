<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->boolean('batch_tracked')->default(true);
        });
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->string('lot')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('stock_batches')->whereNull('lot')->exists()) {
            throw new \RuntimeException('Cannot restore the required lot column while stock batches without lot numbers exist.');
        }

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->string('lot')->change();
        });
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('batch_tracked');
        });
    }
};
