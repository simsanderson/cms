<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which taxing places each ZIP code, or stretch of ZIP+4 codes, falls in: a state's own boundary file.
        Schema::create('tax_areas', function (Blueprint $table) {
            $table->id();
            $table->string('state', 2);
            $table->string('kind', 1); // "Z" whole ZIP codes, "4" ZIP+4 codes
            $table->unsignedBigInteger('low');
            $table->unsignedBigInteger('high');
            $table->string('begins', 8);
            $table->string('ends', 8);
            $table->string('codes', 500);
            $table->index(['state', 'kind', 'high']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_areas');
    }
};
