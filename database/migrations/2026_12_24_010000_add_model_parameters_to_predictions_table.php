<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predictions', function (Blueprint $table): void {
            $table->decimal('predicted_value', 10, 4)->nullable()->after('line');
            $table->decimal('residual_std', 10, 4)->nullable()->after('predicted_value');
        });
    }

    public function down(): void
    {
        Schema::table('predictions', function (Blueprint $table): void {
            $table->dropColumn(['predicted_value', 'residual_std']);
        });
    }
};
