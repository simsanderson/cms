<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('members')->default(false);
            $table->boolean('drafts')->default(false);
        });

        // What someone has filled in so far of a long form, kept until they send it.
        Schema::create('form_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('answers');
            $table->timestamps();
            $table->unique(['form_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_drafts');
        Schema::table('forms', fn (Blueprint $table) => $table->dropColumn(['members', 'drafts']));
    }
};
