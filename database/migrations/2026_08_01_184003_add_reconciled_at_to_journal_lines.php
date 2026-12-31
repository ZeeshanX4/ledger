<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a line was ticked off against the real bank statement.
     *
     * On the line rather than the document, because a bank statement is
     * reconciled line by line: one supplier payment run leaves several
     * lines, and they may clear on different days.
     *
     * A line is recreated whenever its document is edited, which drops
     * the tick with it. That is the honest outcome: if the amount or the
     * date has changed, it needs checking against the bank again.
     */
    public function up(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->timestamp('reconciled_at')->nullable()->after('employee_id');
            $table->foreignId('reconciled_by')->nullable()->after('reconciled_at')
                ->constrained('users')->nullOnDelete();

            $table->index(['account_id', 'reconciled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropIndex(['account_id', 'reconciled_at']);
            $table->dropConstrainedForeignId('reconciled_by');
            $table->dropColumn('reconciled_at');
        });
    }
};
