<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_changes', function (Blueprint $table) {
            $table->id();
            $table->string('summary', 300);
            // Which part of the site asked the AI: the translator, the companion, MCP.
            $table->string('source', 30);
            $table->string('model', 100)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_change_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            // A model's class and key, or a file's path from the site's folder.
            $table->string('target', 300);
            $table->string('target_key', 100)->nullable();
            // Nothing before means it was made; nothing after means it was removed.
            $table->longText('before')->nullable();
            $table->longText('after')->nullable();
            $table->timestamp('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_steps');
        Schema::dropIfExists('ai_changes');
    }
};
