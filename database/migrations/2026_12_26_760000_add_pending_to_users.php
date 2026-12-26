<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empty for an account in use. "email" until a sign-up confirms its address,
        // "approval" while it waits for someone to let it in.
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending', 10)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['pending']);
            $table->dropColumn('pending');
        });
    }
};
