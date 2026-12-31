<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What each class grades, the scores a teacher enters, and the released grades a transcript is made of. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_classes', function (Blueprint $table) {
            $table->boolean('pass_fail')->default(false);
            $table->timestamp('released_at')->nullable();
        });

        Schema::table('academy_registrations', function (Blueprint $table) {
            // A final grade the teacher chose in place of the one the scores work out to.
            $table->string('grade_override', 4)->nullable();
        });

        Schema::create('academy_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('academy_classes')->cascadeOnDelete();
            // An assignment or test of the course; empty for a mark the teacher gives by hand.
            $table->foreignId('work_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120)->nullable();
            $table->decimal('weight', 6, 2)->default(1);
            $table->unique(['class_id', 'work_id']);
        });

        Schema::create('academy_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('academy_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 5, 2);
            $table->unique(['item_id', 'user_id']);
        });

        // Written out in words when released, so a transcript outlives the class and the course.
        Schema::create('academy_grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->nullable()->constrained('academy_classes')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('term', 120);
            $table->date('term_starts_on');
            $table->string('title', 255);
            $table->decimal('credits', 4, 1)->nullable();
            $table->decimal('percent', 5, 1)->nullable();
            $table->string('grade', 4);
            $table->decimal('points', 4, 2)->nullable();
            $table->boolean('earned')->default(false);
            $table->timestamp('released_at')->useCurrent();
            $table->unique(['class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['academy_grades', 'academy_scores', 'academy_items'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('academy_registrations', fn (Blueprint $table) => $table->dropColumn('grade_override'));
        Schema::table('academy_classes', fn (Blueprint $table) => $table->dropColumn(['pass_fail', 'released_at']));
    }
};
