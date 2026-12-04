<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permission_grants', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_hours')->nullable()->change();
            $table->dateTime('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('permission_grants')->whereNull('duration_hours')->orWhereNull('expires_at')->exists()) {
            throw new LogicException('The previous schema cannot store grants without expiry.');
        }

        Schema::table('permission_grants', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_hours')->nullable(false)->change();
            $table->dateTime('expires_at')->nullable(false)->change();
        });
    }
};
