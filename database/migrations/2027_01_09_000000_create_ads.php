<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('advertiser', 150)->nullable();
            $table->string('spot', 20)->index();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('url', 500);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('paused')->default(false);
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads');
    }
};
