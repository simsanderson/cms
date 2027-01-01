<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_entries', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Payments PayPal takes again each month or year: pending, active or ended.
            $table->string('recurring', 10)->nullable()->index();
            $table->timestamp('checked_at')->nullable();
        });
        Schema::table('event_signups', fn (Blueprint $table) => $table->boolean('waiting')->default(false));
    }

    public function down(): void
    {
        Schema::table('form_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['recurring']);
            $table->dropColumn(['recurring', 'checked_at']);
        });
        Schema::table('event_signups', fn (Blueprint $table) => $table->dropColumn('waiting'));
    }
};
