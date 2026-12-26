<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->json('automations')->nullable();
            $table->json('payment')->nullable();
        });

        Schema::table('form_entries', function (Blueprint $table) {
            $table->json('payment')->nullable();
            $table->string('order_id', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('forms', fn (Blueprint $table) => $table->dropColumn(['automations', 'payment']));
        Schema::table('form_entries', function (Blueprint $table) {
            $table->dropIndex(['order_id']);
            $table->dropColumn(['payment', 'order_id']);
        });
    }
};
