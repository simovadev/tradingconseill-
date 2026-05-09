<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop l'ancienne colonne single + count, ajoute json + count_total
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->dropColumn(['market_data_interval', 'market_data_count']);
        });

        Schema::table('trade_followups', function (Blueprint $table) {
            $table->json('market_data_intervals')->nullable()->after('market_data_to');
            $table->json('market_data_counts')->nullable()->after('market_data_intervals');
        });
    }

    public function down(): void
    {
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->dropColumn(['market_data_intervals', 'market_data_counts']);
        });

        Schema::table('trade_followups', function (Blueprint $table) {
            $table->string('market_data_interval', 10)->nullable()->after('market_data_to');
            $table->integer('market_data_count')->nullable()->after('market_data_interval');
        });
    }
};
