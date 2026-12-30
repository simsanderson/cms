<?php

use App\Models\Video;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A library video that is a lesson's video points at the lesson, instead of holding a second copy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', fn (Blueprint $table) => $table->unsignedBigInteger('lesson_id')->nullable()->index());
        Video::linkLessons();
    }

    public function down(): void
    {
        Video::whereNotNull('lesson_id')->get()->each->keepOwnCopy();
        Schema::table('videos', function (Blueprint $table) {
            $table->dropIndex(['lesson_id']);
            $table->dropColumn('lesson_id');
        });
    }
};
