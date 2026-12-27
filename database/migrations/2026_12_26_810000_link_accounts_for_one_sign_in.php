<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sign_in_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('remote_user')->nullable();
        });

        // Which account on a connected site may sign in as which account here, once proven with a password.
        Schema::create('sign_in_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_site_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('remote_user');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['connected_site_id', 'remote_user', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_links');
        Schema::table('sign_in_tickets', fn (Blueprint $table) => $table->dropColumn('remote_user'));
    }
};
