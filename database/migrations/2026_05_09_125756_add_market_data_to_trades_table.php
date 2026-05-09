<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->timestamp('market_data_from')->nullable()->after('user_analysis');
            $table->timestamp('market_data_to')->nullable()->after('market_data_from');
            $table->json('market_data_intervals')->nullable()->after('market_data_to');
            $table->json('market_data_counts')->nullable()->after('market_data_intervals');
        });
    }

    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropColumn(['market_data_from', 'market_data_to', 'market_data_intervals', 'market_data_counts']);
        });
    }
};
