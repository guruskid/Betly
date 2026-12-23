<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->string('sport', 30)->default('football')->after('country')->index();
        });

        Schema::table('fixtures', function (Blueprint $table) {
            $table->string('sport', 30)->default('football')->after('season')->index();
        });

        Schema::table('prediction_history', function (Blueprint $table) {
            $table->string('sport', 30)->default('football')->after('league_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('prediction_history', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });

        Schema::table('fixtures', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });

        Schema::table('leagues', function (Blueprint $table) {
            $table->dropIndex(['sport']);
            $table->dropColumn('sport');
        });
    }
};
