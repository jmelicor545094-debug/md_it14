<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('category_code', 24)->nullable();
        });

        $knownCodes = [
            'personal protective equipment' => 'PPE',
            'medical consumables' => 'MC',
            'clinical equipment' => 'CE',
        ];
        DB::table('categories')->select('id', 'name')->chunkById(200, function ($categories) use (&$knownCodes) {
            foreach ($categories as $category) {
                $name = strtolower(trim($category->name));
                $code = $knownCodes[$name] ?? 'CAT'.$category->id;
                unset($knownCodes[$name]);

                DB::table('categories')->where('id', $category->id)->update(['category_code' => $code]);
            }
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('category_code', 24)->change();
            $table->unique('category_code');
        });

        Schema::create('item_sku_sequences', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });
        DB::table('item_sku_sequences')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('item_sku_sequences');

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['category_code']);
            $table->dropColumn('category_code');
        });
    }
};
