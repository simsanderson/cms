<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Programs, the courses in each, and what staff record about a student in one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('audience', 40)->default('members');
            $table->boolean('published')->default(false);
            $table->foreignId('requires_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->json('translations')->nullable();
            $table->longText('search_text')->nullable();
            $table->timestamps();
        });

        Schema::create('course_program', function (Blueprint $table) {
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['program_id', 'course_id']);
        });

        Schema::create('program_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('finished_at')->nullable();
            // Staff let this one in without the program required first.
            $table->boolean('skip')->default(false);
            $table->timestamps();
            $table->unique(['program_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_students');
        Schema::dropIfExists('course_program');
        Schema::dropIfExists('programs');
    }
};
