<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('username', 40)->nullable()->unique()->after('name');
            $table->string('avatar_url')->nullable()->after('email_verified_at');
            $table->string('timezone', 64)->default('Africa/Lagos')->after('avatar_url');
            $table->string('status', 20)->default('active')->after('timezone');
            $table->timestamp('last_login_at')->nullable()->after('status');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn(['role_id', 'username', 'avatar_url', 'timezone', 'status', 'last_login_at']);
        });

        Schema::dropIfExists('roles');
    }
};
