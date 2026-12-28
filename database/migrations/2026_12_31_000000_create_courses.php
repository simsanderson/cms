<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Courses, their lessons, and which lesson each person last had open. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('audience', 40)->default('members');
            $table->boolean('published')->default(false);
            $table->json('translations')->nullable();
            $table->longText('search_text')->nullable();
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('title', 200);
            $table->longText('body')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->foreignId('video_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('audio_id')->nullable()->constrained('media')->nullOnDelete();
            $table->json('files')->nullable();
            $table->boolean('published')->default(true);
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        Schema::create('course_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_visits');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('courses');
    }
};
