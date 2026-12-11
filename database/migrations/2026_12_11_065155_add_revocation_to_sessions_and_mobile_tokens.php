<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable()->after('last_activity');
            $table->string('revoked_reason', 40)->nullable()->after('revoked_at');
        });

        Schema::table('mobile_access_tokens', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable()->after('last_used_at');
            $table->string('revoked_reason', 40)->nullable()->after('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_access_tokens', function (Blueprint $table): void {
            $table->dropColumn(['revoked_at', 'revoked_reason']);
        });

        Schema::table('sessions', function (Blueprint $table): void {
            $table->dropColumn(['revoked_at', 'revoked_reason']);
        });
    }
};
