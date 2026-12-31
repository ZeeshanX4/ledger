<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Bank account" turned out to be the wrong idea.
     *
     * The flag was always answering "can money move through here?", and a
     * credit card answers yes - it is just a liability rather than an
     * asset. Paying a supplier by card spends no cash at all; it moves
     * the debt from the supplier to the card issuer, and the cash only
     * leaves later when the card bill is paid.
     *
     * That is the exact mirror of card takings, which are earned before
     * they arrive. Same shape, opposite direction.
     *
     * Reports that mean actual cash ask for asset accounts as well, so
     * a card balance can never be mistaken for money in hand.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->renameColumn('is_bank', 'is_payment_account');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->renameColumn('is_payment_account', 'is_bank');
        });
    }
};
