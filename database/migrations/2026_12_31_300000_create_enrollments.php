<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What it costs to get into a course or program, for how long, and who is in. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Empty: nobody has to enroll. Zero: they enroll without paying.
                $table->unsignedBigInteger('price')->nullable();
                $table->unsignedSmallInteger('months')->nullable();
            });
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('months')->nullable();
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('ends_at')->nullable();
            // Stopped early: by staff, or because the money went back.
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
            $table->dropConstrainedForeignId('program_id');
            $table->dropColumn('months');
        });

        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['price', 'months']));
        }
    }
};
