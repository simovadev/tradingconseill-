<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_screenshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->enum('timeframe_role', ['high', 'mid', 'low']);
            $table->string('timeframe_label');
            $table->string('original_path');
            $table->string('processed_path');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->integer('size_bytes')->nullable();
            $table->timestamps();

            $table->index(['trade_id', 'timeframe_role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_screenshots');
    }
};
