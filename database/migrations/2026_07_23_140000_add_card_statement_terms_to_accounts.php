<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment terms for a credit card account: when its statement closes and
 * when the direct debit for it is taken - the day of the month, how many
 * months on, plus a working-day delay. Nullable; only credit cards use
 * them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->unsignedTinyInteger('statement_day')->nullable()->after('is_payment_account');
            $table->unsignedTinyInteger('debit_day')->nullable()->after('statement_day');
            $table->unsignedTinyInteger('debit_month_offset')->default(1)->after('debit_day');
            $table->unsignedTinyInteger('debit_working_days')->default(0)->after('debit_month_offset');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['statement_day', 'debit_day', 'debit_month_offset', 'debit_working_days']);
        });
    }
};
