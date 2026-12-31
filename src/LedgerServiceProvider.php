<?php

namespace Ledger;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Ledger\Contracts\DescribesDocuments;
use Ledger\Services\Ledger;
use Ledger\Support\DocumentNames;

/**
 * A double-entry ledger: the chart of accounts, journal entries, posting
 * from the application's documents through mappings, and reports.
 */
class LedgerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ledger.php', 'ledger');

        $this->app->scoped(Ledger::class);
        $this->app->bindIf(DescribesDocuments::class, DocumentNames::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([__DIR__.'/../config/ledger.php' => config_path('ledger.php')], 'ledger-config');

        if (config('ledger.routes.enabled')) {
            Route::prefix(config('ledger.routes.prefix'))
                ->middleware(config('ledger.routes.middleware'))
                ->name(config('ledger.routes.name'))
                ->group(fn () => LedgerRoutes::register());
        }
    }
}
