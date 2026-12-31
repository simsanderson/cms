<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pages', 'posts'] as $table) {
            // Blocks being worked on, not yet what the public sees.
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('draft')->nullable());
        }

        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('record');
            $table->json('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');

        foreach (['pages', 'posts'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('draft'));
        }
    }
};
