<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every member number anyone has ever had, so the count never hands one out a second time. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('used_numbers', function (Blueprint $table) {
            $table->string('number', 190)->primary();
        });

        foreach (DB::table('users')->whereNotNull('number')->where('number', '!=', '')->pluck('number') as $number) {
            DB::table('used_numbers')->insertOrIgnore(['number' => mb_strtolower($number)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('used_numbers');
    }
};
