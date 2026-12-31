<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One side of an entry: an account, and an amount moving in or out.
     *
     * Suppliers and employees ride along as dimensions rather than each
     * getting their own account. They are plain columns here: the ledger
     * does not know the application's tables, so the application adds any
     * foreign keys to them itself.
     */
    public function up(): void
    {
        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();

            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();

            // Kept as two columns rather than one signed amount: it reads
            // the way a ledger reads, and "did this balance" stays a
            // simple comparison of two sums.
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);

            $table->string('memo')->nullable();

            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->unsignedBigInteger('employee_id')->nullable()->index();

            $table->timestamps();

            $table->index('account_id');
            $table->index(['account_id', 'journal_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
    }
};
