<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->enum('probability_label', [
                'excellent', 'good', 'mediocre', 'bad', 'avoid',
            ])->nullable()->after('verdict');

            $table->text('final_recommendation')->nullable()->after('probability_label');
            $table->json('attention_points')->nullable()->after('final_recommendation');

            $table->decimal('suggested_entry', 15, 5)->nullable()->after('attention_points');
            $table->decimal('suggested_stop_loss', 15, 5)->nullable()->after('suggested_entry');
            $table->decimal('suggested_take_profit', 15, 5)->nullable()->after('suggested_stop_loss');
        });
    }

    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropColumn([
                'probability_label',
                'final_recommendation',
                'attention_points',
                'suggested_entry',
                'suggested_stop_loss',
                'suggested_take_profit',
            ]);
        });
    }
};
