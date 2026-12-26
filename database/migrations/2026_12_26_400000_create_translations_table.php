<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wording edited or translated on this site. It wins over the language files.
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 10)->index();
            $table->string('key_hash', 40);
            $table->text('key');
            $table->text('value');
            $table->string('source_hash', 40)->nullable(); // the English this was translated from
            $table->timestamps();
            $table->unique(['locale', 'key_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
