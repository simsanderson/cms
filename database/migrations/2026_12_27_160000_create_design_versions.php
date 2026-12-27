<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each part of the design: what is waiting to be published, and what was published before.
        Schema::create('design_versions', function (Blueprint $table) {
            $table->id();
            $table->string('piece', 40);
            $table->boolean('draft')->default(false);
            $table->json('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['piece', 'draft']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_versions');
    }
};
