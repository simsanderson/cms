<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** For a course or program staff approve people into: who has asked, and what was answered. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('approval')->default(false));
        }

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');

        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('approval'));
        }
    }
};
