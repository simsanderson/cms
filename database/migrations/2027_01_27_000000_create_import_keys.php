<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which thing here each thing on an old site became, so that copying again adds nothing twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_keys', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('old', 100);
            $table->unsignedBigInteger('new_id');
            $table->unique(['kind', 'old']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_keys');
    }
};
