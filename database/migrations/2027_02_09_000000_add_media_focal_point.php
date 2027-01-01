<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The part of a picture that stays in view where it is cut to fit, in hundredths across and down.
        Schema::table('media', function (Blueprint $table) {
            $table->unsignedTinyInteger('focal_x')->nullable();
            $table->unsignedTinyInteger('focal_y')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn(['focal_x', 'focal_y']));
    }
};
