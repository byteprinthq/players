<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who the panel saw on a server, for the games whose files it cannot read.
        Schema::create('plrs_seen', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('who', 100);
            $table->string('name', 80);
            $table->string('player_id', 80)->nullable();
            $table->unsignedBigInteger('first_at');
            $table->unsignedBigInteger('last_at');
            $table->unique(['server_id', 'who']);
            $table->index(['server_id', 'last_at']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
        // What was done to whom, and the notes people wrote. "lift_at": a ban the panel has to take back.
        Schema::create('plrs_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('who', 100);
            $table->string('name', 80);
            $table->string('player_id', 80)->nullable();
            $table->string('action', 16);
            $table->string('text', 500)->default('');
            $table->string('by_name', 80)->default('');
            $table->unsignedInteger('by_id')->nullable();
            $table->unsignedBigInteger('at');
            $table->unsignedBigInteger('until')->nullable();
            $table->unsignedBigInteger('lift_at')->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->index(['server_id', 'who', 'at']);
            $table->index(['server_id', 'action', 'at']);
            $table->index('lift_at');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plrs_log');
        Schema::dropIfExists('plrs_seen');
    }
};
