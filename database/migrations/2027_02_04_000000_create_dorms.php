<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dorm_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('building', 100);
            $table->string('name', 60);
            $table->unsignedSmallInteger('beds');
            // Empty for either, else men or women.
            $table->string('for', 6)->nullable();
            // Per term, in the smallest coin.
            $table->bigInteger('charge')->default(0);
            $table->timestamps();
            $table->unique(['building', 'name']);
        });

        Schema::create('dorm_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('dorm_rooms')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('academy_terms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('bed');
            $table->timestamps();
            // One bed a term for a student, and one student for a bed.
            $table->unique(['term_id', 'user_id']);
            $table->unique(['room_id', 'term_id', 'bed']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->string('sex', 6)->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('dorm_assignments');
        Schema::dropIfExists('dorm_rooms');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('sex'));
    }
};
