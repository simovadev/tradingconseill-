<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->text('user_note')->nullable();

            $table->json('screenshot_paths');

            $table->enum('status', ['pending', 'analyzing', 'completed', 'failed'])->default('pending');
            $table->json('ai_analysis')->nullable();
            $table->text('summary')->nullable();
            // Recommandations (selon mode pre-entry ou in-position)
            // Pre-entry : enter_now / wait / abort / adjust_plan
            // In-position : hold / partial_close / close / move_sl_be / move_sl_profit / add_to_position
            $table->string('recommendation', 30)->nullable();
            $table->text('recommendation_reason')->nullable();

            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->integer('latency_ms')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();

            $table->index(['trade_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_followups');
    }
};
