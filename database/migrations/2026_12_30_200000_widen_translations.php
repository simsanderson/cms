<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A long block of text can be translated by hand too, so wording is not held to a short column. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('translations', function (Blueprint $table) {
            $table->longText('key')->change();
            $table->longText('value')->change();
        });
    }

    public function down(): void
    {
        // Left wide: narrowing would cut wording short.
    }
};
