<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_examples', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->enum('category', ['valid', 'invalid', 'pedagogical']);
            $table->string('title');
            $table->text('annotation');
            $table->text('lesson')->nullable();
            $table->json('rules_respected')->nullable();
            $table->json('rules_violated')->nullable();
            $table->json('image_paths');
            $table->boolean('is_seed')->default(false);
            $table->foreignId('source_trade_id')->nullable()->constrained('trades')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('category');
            $table->index('active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_examples');
    }
};
