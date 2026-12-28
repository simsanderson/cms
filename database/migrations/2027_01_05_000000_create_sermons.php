<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sermons: who preached what and when, to hear, watch or read. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sermons', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->date('preached_on')->index();
            $table->string('speaker', 120)->nullable()->index();
            $table->string('passage', 120)->nullable();
            // The passage's book, 1 to 66, for filtering.
            $table->unsignedTinyInteger('book')->nullable()->index();
            $table->string('series', 120)->nullable()->index();
            $table->string('service', 120)->nullable()->index();
            $table->string('excerpt', 500)->nullable();
            $table->text('body')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('audio_url', 500)->nullable();
            $table->foreignId('video_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('audio_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('pdf_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->json('translations')->nullable();
            $table->text('search_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sermons');
    }
};
