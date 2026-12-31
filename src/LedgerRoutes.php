<?php

namespace Ledger;

use Illuminate\Support\Facades\Route;
use Ledger\Http\Controllers\AccountController;
use Ledger\Http\Controllers\BankController;
use Ledger\Http\Controllers\JournalController;
use Ledger\Http\Controllers\MappingController;
use Ledger\Http\Controllers\ReportController;
use Ledger\Http\Controllers\StatementController;
use Ledger\Http\Controllers\TemplateController;

/**
 * The ledger's JSON API. Call register() inside a route group that sets
 * the prefix, the middleware and the name prefix.
 */
final class LedgerRoutes
{
    public static function register(): void
    {
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::post('accounts/bulk', [AccountController::class, 'bulk'])->name('accounts.bulk');
        Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
        Route::post('accounts/{account}/toggle', [AccountController::class, 'toggle'])->name('accounts.toggle');
        Route::get('accounts/{account}/activity', [AccountController::class, 'activity'])->name('accounts.activity');
        Route::post('accounts/{account}/move', [AccountController::class, 'move'])->name('accounts.move');
        Route::post('accounts/{account}/direct-debit', [AccountController::class, 'directDebit'])->name('accounts.direct-debit');
        Route::get('accounts/{account}/statement', [StatementController::class, 'show'])->name('accounts.statement');

        Route::get('mappings', [MappingController::class, 'index'])->name('mappings.index');
        Route::put('mappings', [MappingController::class, 'update'])->name('mappings.update');

        Route::get('journal', [JournalController::class, 'index'])->name('journal.index');
        Route::post('journal', [JournalController::class, 'store'])->name('journal.store');
        Route::put('journal/{entry}', [JournalController::class, 'update'])->name('journal.update');
        Route::delete('journal/{entry}', [JournalController::class, 'destroy'])->name('journal.destroy');
        Route::post('journal/{entry}/reverse', [JournalController::class, 'reverse'])->name('journal.reverse');

        Route::get('reports/profit-and-loss', [ReportController::class, 'profitAndLoss'])->name('reports.profit-and-loss');
        Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
        Route::get('reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance');
        Route::get('reports/cash-flow-statement', [ReportController::class, 'cashFlowStatement'])->name('reports.cash-flow-statement');
        Route::get('reports/cash-analysis', [ReportController::class, 'cashAnalysis'])->name('reports.cash-analysis');

        Route::get('bank', [BankController::class, 'show'])->name('bank.show');
        Route::post('lines/{line}/reconcile', [BankController::class, 'reconcile'])->name('lines.reconcile');

        Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    }
}
