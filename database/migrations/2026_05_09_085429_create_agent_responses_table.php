<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->enum('agent_role', ['vision', 'strategist', 'critic']);
            $table->string('provider');
            $table->string('model');

            $table->enum('status', ['pending', 'running', 'completed', 'failed'])->default('pending');
            $table->json('raw_response')->nullable();
            $table->json('parsed_response')->nullable();

            $table->integer('score')->nullable();
            $table->enum('verdict', ['go', 'caution', 'no_go'])->nullable();
            $table->text('summary')->nullable();
            $table->json('rules_check')->nullable();

            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->integer('latency_ms')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['trade_id', 'agent_role']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_responses');
    }
};
