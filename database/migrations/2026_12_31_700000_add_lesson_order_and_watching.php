<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a course's lessons are taken in order, and how far into a video each person has got. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->boolean('in_order')->default(false));

        Schema::create('lesson_watching', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            // "file" for an uploaded video, "link" for YouTube or Vimeo.
            $table->string('source', 10);
            $table->unsignedInteger('seconds')->default(0);
            $table->boolean('ended')->default(false);
            $table->unique(['user_id', 'lesson_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_watching');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('in_order'));
    }
};
