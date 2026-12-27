<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Both off until this site's owner allows that connection.
        Schema::table('connected_sites', function (Blueprint $table) {
            $table->boolean('may_send_content')->default(false);
            $table->boolean('may_manage_users')->default(false);
        });

        // Where a copy came from, so sending again updates it.
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('source_site_id')->nullable()->constrained('connected_sites')->nullOnDelete();
                $table->unsignedBigInteger('source_id')->nullable();
            });
        }

        Schema::table('media', fn (Blueprint $table) => $table->string('source_url', 500)->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex(['source_url']);
            $table->dropColumn('source_url');
        });

        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('source_site_id');
                $table->dropColumn('source_id');
            });
        }

        Schema::table('connected_sites', fn (Blueprint $table) => $table->dropColumn(['may_send_content', 'may_manage_users']));
    }
};
