<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Several blogs, each with its own writer, what they wrote, and who follows them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blogs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->string('about', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        Schema::create('blog_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('slug', 200);
            $table->date('written_on')->index();
            $table->string('excerpt', 500)->nullable();
            $table->text('body')->nullable();
            $table->foreignId('pdf_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->dateTime('published_at')->nullable();
            // Followers are written to a few at a time: how far it has got.
            $table->boolean('notify')->default(true);
            $table->unsignedBigInteger('sent_to')->default(0);
            $table->dateTime('notified_at')->nullable();
            $table->json('translations')->nullable();
            $table->text('search_text')->nullable();
            $table->timestamps();
            $table->unique(['blog_id', 'slug']);
        });

        Schema::create('blog_followers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 255);
            $table->string('language', 10);
            $table->string('token', 40)->unique();
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['blog_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_followers');
        Schema::dropIfExists('blog_entries');
        Schema::dropIfExists('blogs');
    }
};
