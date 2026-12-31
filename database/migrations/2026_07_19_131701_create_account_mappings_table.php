<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where each operational thing lands in the chart of accounts.
     *
     * This is the seam of the whole system: operational screens know
     * nothing about accounts, and the ledger knows nothing about tills or
     * platforms. A row here is the translation between them, editable in
     * the UI because it changes whenever a till, card provider or bank
     * account changes - which must never need a deploy.
     *
     * One row per source; several sources may share an account, which is
     * how Regular cash and Grub24 cash both land in the till.
     */
    public function up(): void
    {
        Schema::create('account_mappings', function (Blueprint $table) {
            $table->id();

            // e.g. daily_sales.regular.cash, system.accounts_payable
            $table->string('source_key')->unique();

            // Both sides are nullable because not every source needs
            // both: a daily sale names its asset and income accounts,
            // while a bank receipt only names the account it clears - the
            // bank it landed in is chosen on the record itself.
            $table->foreignId('debit_account_id')->nullable()
                ->constrained('accounts')->nullOnDelete();
            $table->foreignId('credit_account_id')->nullable()
                ->constrained('accounts')->nullOnDelete();

            $table->timestamps();

            $table->index('debit_account_id');
            $table->index('credit_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_mappings');
    }
};
