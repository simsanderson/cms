<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 150);
            $table->text('intro')->nullable();
            $table->json('post_ids');
            $table->foreignId('ad_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('send_at')->nullable();
            // What the service calls it, kept so a second try finishes the same one.
            $table->string('remote_id', 100)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletters');
    }
};
