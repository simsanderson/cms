<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('email')->nullable();
            $table->text('body');
            $table->boolean('approved')->default(false)->index();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('listed')->default(false);
            $table->boolean('listed_email')->default(false);
            $table->string('about', 500)->nullable();
            $table->timestamp('removal_asked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['listed', 'listed_email', 'about', 'removal_asked_at']));
        Schema::dropIfExists('comments');
    }
};
