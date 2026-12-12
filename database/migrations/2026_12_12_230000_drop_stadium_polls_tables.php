<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Stadium is now crowd picks vs the model, so open-ended polls are
        // retired. Reactions and the debate thread keep their tables.
        Schema::dropIfExists('stadium_poll_votes');
        Schema::dropIfExists('stadium_poll_options');
        Schema::dropIfExists('stadium_polls');
    }

    public function down(): void
    {
        // Polls are intentionally not recreated; the feature was removed.
    }
};
