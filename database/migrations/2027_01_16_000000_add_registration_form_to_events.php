<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A form shown on the event's page, for sign-ups that ask more than a name.
        Schema::table('events', fn (Blueprint $table) => $table->foreignId('form_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropConstrainedForeignId('form_id'));
    }
};
