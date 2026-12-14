<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predictions', function (Blueprint $table): void {
            // The engine's own sample-quality score (0–1). It is persisted so
            // the board can withhold a model call when the fixture has no
            // usable history, without re-running the engine on every request.
            $table->decimal('data_quality', 4, 3)->nullable()->after('confidence')->index();
        });
    }

    public function down(): void
    {
        Schema::table('predictions', function (Blueprint $table): void {
            $table->dropIndex(['data_quality']);
            $table->dropColumn('data_quality');
        });
    }
};
