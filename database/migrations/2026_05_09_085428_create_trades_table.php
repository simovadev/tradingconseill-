<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->string('instrument')->default('XAUUSD');
            $table->enum('direction', ['long', 'short']);
            $table->decimal('entry_price', 15, 5)->nullable();
            $table->decimal('stop_loss', 15, 5);
            $table->decimal('take_profit', 15, 5);
            $table->decimal('risk_reward', 8, 2)->nullable();

            $table->string('tf_high')->default('H1');
            $table->string('tf_mid')->default('M15');
            $table->string('tf_low')->default('M1');

            $table->text('user_analysis');

            $table->enum('status', [
                'pending', 'analyzing', 'completed', 'failed',
            ])->default('pending');

            $table->integer('consensus_score')->nullable();
            $table->enum('verdict', ['go', 'caution', 'no_go'])->nullable();
            $table->json('verdict_summary')->nullable();

            $table->enum('execution_status', [
                'not_executed', 'executed', 'cancelled',
            ])->default('not_executed');
            $table->enum('result', ['win', 'loss', 'breakeven'])->nullable();
            $table->decimal('actual_rr', 8, 2)->nullable();
            $table->text('post_trade_notes')->nullable();

            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('verdict');
            $table->index('execution_status');
            $table->index('result');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
