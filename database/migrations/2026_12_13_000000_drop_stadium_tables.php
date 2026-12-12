<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Stadium is withdrawn while the concept is rethought. Reactions,
        // picks and debate posts are not part of the product right now.
        Schema::dropIfExists('stadium_post_likes');
        Schema::dropIfExists('stadium_predictions');
        Schema::dropIfExists('stadium_posts');
    }

    public function down(): void
    {
        // Intentionally not recreated; the feature was removed.
    }
};
