<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What connected sites have done here. The site name is copied so it survives a disconnect.
        Schema::create('remote_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('site_name');
            $table->string('actor')->nullable();
            $table->string('method', 10);
            $table->string('path');
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_calls');
    }
};
