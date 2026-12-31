<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off until this site's owner says people from that site may sign in here.
        Schema::table('connected_sites', fn (Blueprint $table) => $table->boolean('may_sign_in')->default(false));

        // One-time passes: made for one person, used once, gone in three minutes.
        Schema::create('sign_in_tickets', function (Blueprint $table) {
            $table->string('hash', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connected_site_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_tickets');
        Schema::table('connected_sites', fn (Blueprint $table) => $table->dropColumn('may_sign_in'));
    }
};
