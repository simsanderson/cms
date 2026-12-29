<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connected_sites', fn (Blueprint $table) => $table->boolean('may_run_companion')->default(false));
        // Another site's request: which one, so its several visits make one entry.
        Schema::table('ai_changes', fn (Blueprint $table) => $table->string('ref', 100)->nullable()->index());
        Schema::table('ai_conversations', fn (Blueprint $table) => $table->foreignId('circle_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('connected_sites', fn (Blueprint $table) => $table->dropColumn('may_run_companion'));
        Schema::table('ai_changes', fn (Blueprint $table) => $table->dropColumn('ref'));
        Schema::table('ai_conversations', fn (Blueprint $table) => $table->dropConstrainedForeignId('circle_id'));
    }
};
