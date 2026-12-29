<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->longText('messages');
            // Code the AI wrote that waits for the owner's yes.
            $table->longText('pending')->nullable();
            // The log entry for what the latest request changed, and how far it has got.
            $table->foreignId('ai_change_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('steps')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
    }
};
