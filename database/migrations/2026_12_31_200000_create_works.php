<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Assignments and tests in a course, and what students hand in. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('works', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->unsignedInteger('position')->default(0);
            $table->string('title', 200);
            $table->longText('body')->nullable();
            $table->json('questions')->nullable();
            $table->unsignedSmallInteger('pass_mark')->default(70);
            $table->unsignedSmallInteger('attempts')->nullable();
            $table->boolean('published')->default(true);
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->longText('text')->nullable();
            // The questions as they were when answered, so changing a test changes no old mark.
            $table->json('answers')->nullable();
            $table->string('file', 200)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('score')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('courses', fn (Blueprint $table) => $table->json('markers')->nullable());
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('markers'));
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('works');
    }
};
