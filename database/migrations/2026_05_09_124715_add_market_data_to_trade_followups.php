<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->timestamp('market_data_from')->nullable()->after('user_note');
            $table->timestamp('market_data_to')->nullable()->after('market_data_from');
            $table->string('market_data_interval', 10)->nullable()->after('market_data_to');
            $table->integer('market_data_count')->nullable()->after('market_data_interval');
        });
    }

    public function down(): void
    {
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->dropColumn(['market_data_from', 'market_data_to', 'market_data_interval', 'market_data_count']);
        });
    }
};
