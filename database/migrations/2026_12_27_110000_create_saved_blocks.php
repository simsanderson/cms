<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // One block to drop into a page, or a whole page's worth.
            $table->string('kind', 10);
            $table->json('blocks');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_blocks');
    }
};
