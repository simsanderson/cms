<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Certificates for courses and programs that give one. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('certificate')->default(false));
        }

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // It stands after the course or program is gone, on the name written here.
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('title');
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
            $table->unique(['user_id', 'program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');

        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('certificate'));
        }
    }
};
