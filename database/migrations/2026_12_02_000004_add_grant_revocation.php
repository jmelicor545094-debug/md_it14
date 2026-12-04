<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permission_grants', function (Blueprint $table) {
            $table->foreignId('revoked_by')->nullable()->constrained('users');
            $table->dateTime('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('permission_grants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revoked_by');
            $table->dropColumn(['revoked_at', 'revocation_reason']);
        });
    }
};
