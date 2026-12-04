<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permission_requests', function (Blueprint $table) {
            $table->string('permission', 80)->nullable();
            $table->unsignedSmallInteger('duration_hours')->nullable();
        });

        Schema::create('permission_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->unique()->constrained('permission_requests');
            $table->foreignId('user_id')->constrained();
            $table->string('permission', 80);
            $table->unsignedSmallInteger('duration_hours');
            $table->foreignId('approved_by')->constrained('users');
            $table->dateTime('approved_at');
            $table->dateTime('expires_at');
            $table->text('decision_note')->nullable();
            $table->index(['user_id', 'permission', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_grants');
        Schema::table('permission_requests', function (Blueprint $table) {
            $table->dropColumn(['permission', 'duration_hours']);
        });
    }
};
