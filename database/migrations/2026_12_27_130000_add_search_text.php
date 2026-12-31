<?php

use App\Models\Page;
use App\Models\Post;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pages', 'posts'] as $table) {
            // The words of every language, plain, so the database can narrow a search.
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->longText('search_text')->nullable());
        }

        foreach ([Page::class, Post::class] as $model) {
            // Without the trash, which these tables do not have until later.
            foreach ($model::query()->withoutGlobalScopes()->lazyById(100) as $record) {
                $record->search_text = $record->searchText();
                $record->timestamps = false;
                $record->saveQuietly();
            }
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('search_text'));
        }
    }
};
