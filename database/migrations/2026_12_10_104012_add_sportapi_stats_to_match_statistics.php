<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_statistics', function (Blueprint $table) {
            $table->unsignedSmallInteger('saves')->nullable()->after('fouls');
            $table->unsignedSmallInteger('tackles')->nullable()->after('saves');
            $table->decimal('tackle_success', 5, 2)->nullable()->after('tackles');
        });
    }

    public function down(): void
    {
        Schema::table('match_statistics', function (Blueprint $table) {
            $table->dropColumn(['saves', 'tackles', 'tackle_success']);
        });
    }
};
