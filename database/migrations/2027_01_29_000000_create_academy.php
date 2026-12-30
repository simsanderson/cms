<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Terms, the classes taught in them, who is registered and who came. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_terms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('registration_opens')->nullable();
            $table->date('registration_closes')->nullable();
            $table->timestamps();
        });

        Schema::create('academy_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('academy_terms')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requires_course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('section', 40)->nullable();
            $table->json('days')->nullable();
            $table->string('starts_at', 5)->nullable();
            $table->string('ends_at', 5)->nullable();
            $table->string('room', 80)->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->decimal('credits', 4, 1)->nullable();
            $table->json('teachers')->nullable();
            $table->boolean('published')->default(true);
            $table->timestamps();
        });

        Schema::create('academy_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('academy_classes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12);
            // The course enrollment this registration made, ended again if they drop.
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            // When they took their place in the line.
            $table->timestamp('queued_at')->nullable();
            $table->timestamps();
            $table->unique(['class_id', 'user_id']);
        });

        Schema::create('academy_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('academy_classes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('state', 10);
            $table->unique(['class_id', 'user_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['academy_attendance', 'academy_registrations', 'academy_classes', 'academy_terms'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
