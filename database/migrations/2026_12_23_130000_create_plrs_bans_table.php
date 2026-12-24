<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bans that end by themselves. "created" is what the server's file says about this very ban, so that a later one is never lifted.
        Schema::create('plrs_bans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('uuid', 36)->nullable();
            $table->string('name', 64);
            $table->string('created', 40)->default('');
            $table->unsignedBigInteger('asked_at');
            $table->unsignedBigInteger('until');
            $table->unsignedBigInteger('next_at');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->index('next_at');
            $table->unique(['server_id', 'name']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plrs_bans');
    }
};
