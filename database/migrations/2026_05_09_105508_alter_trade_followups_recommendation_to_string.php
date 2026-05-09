<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite : on recrée la colonne en VARCHAR via une rename + add
        // Plus simple : drop + add (les followups existants perdent juste leur valeur)
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->dropColumn('recommendation');
        });

        Schema::table('trade_followups', function (Blueprint $table) {
            $table->string('recommendation', 30)->nullable()->after('summary');
            $table->enum('mode', ['pre_entry', 'in_position'])->default('pre_entry')->after('recommendation');
        });
    }

    public function down(): void
    {
        Schema::table('trade_followups', function (Blueprint $table) {
            $table->dropColumn(['recommendation', 'mode']);
        });

        Schema::table('trade_followups', function (Blueprint $table) {
            $table->enum('recommendation', [
                'hold', 'partial_close', 'close', 'move_sl_be', 'move_sl_profit', 'add_to_position',
            ])->nullable()->after('summary');
        });
    }
};
