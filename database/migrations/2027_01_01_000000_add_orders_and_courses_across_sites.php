<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Seeing a connected site's orders, and copies of courses and programs sent from one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connected_sites', fn (Blueprint $table) => $table->boolean('may_see_orders')->default(false));

        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('source_site_id')->nullable()->constrained('connected_sites')->nullOnDelete();
                $table->unsignedBigInteger('source_id')->nullable();
            });
        }

        foreach (['lessons', 'works'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('source_id')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('connected_sites', fn (Blueprint $table) => $table->dropColumn('may_see_orders'));

        foreach (['courses', 'programs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('source_site_id');
                $table->dropColumn('source_id');
            });
        }

        foreach (['lessons', 'works'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('source_id'));
        }
    }
};
