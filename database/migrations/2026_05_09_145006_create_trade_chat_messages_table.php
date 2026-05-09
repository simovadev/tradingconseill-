<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();

            // user = message du trader, assistant = réponse IA
            $table->enum('role', ['user', 'assistant']);

            // Contenu textuel principal
            $table->text('content');

            // Pièces jointes (screenshots) pour les messages user
            $table->json('attachment_paths')->nullable();

            // Données marché (multi-TF) pour les messages user
            $table->timestamp('market_data_from')->nullable();
            $table->timestamp('market_data_to')->nullable();
            $table->json('market_data_intervals')->nullable();
            $table->json('market_data_counts')->nullable();

            // Métadonnées IA pour les messages assistant
            $table->enum('mode', ['pre_entry', 'in_position'])->nullable();
            $table->string('recommendation', 30)->nullable();
            $table->json('structured_data')->nullable(); // suggested_entry, suggested_sl, risks, etc.

            // Status (utile pendant que l'IA répond)
            $table->enum('status', ['pending', 'analyzing', 'completed', 'failed'])->default('completed');
            $table->text('error_message')->nullable();

            // Stats
            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->integer('latency_ms')->nullable();

            $table->timestamps();

            $table->index(['trade_id', 'created_at']);
            $table->index(['trade_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_chat_messages');
    }
};
