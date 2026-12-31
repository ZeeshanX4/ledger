# Ledger

A double-entry ledger for Laravel. It covers the chart of accounts and journal entries, written by hand or posted from your own documents through mappings. It also has statements and financial reports. A JSON API and Svelte screens come with it.

## Install

The repository is private, so add it as a VCS repository:

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/ZeeshanX4/ledger" }],
"require": { "zeeshanx4/ledger": "^0.1" }
```

The service provider is discovered automatically. The migrations load from the package; run `php artisan migrate`.

## What the application provides

The ledger knows nothing about your business. You tell it:

- **Posting sources.** Each is something that posts through a mapping, such as a till, a card provider, or the account unpaid bills sit in. Register them in a service provider:

  ```php
  MappingSources::register([
      'system.accounts_payable' => MappingSources::single('system.accounts_payable', 'Accounts payable', 'System accounts', 'Where unpaid bills sit', [AccountType::Liability]),
  ]);
  ```

  A closure works too, so a list built from configuration is read when it is needed.

- **Documents.** A model that posts uses `Ledger\Concerns\PostsToLedger`. To let the screens open the document behind an entry, bind `Ledger\Contracts\DescribesDocuments`.

- **Direct debit reminders (optional).** Bind `Ledger\Contracts\SchedulesDirectDebits` to put a card's next direct debit on your calendar. With nothing bound, the button is hidden.

- **Models a line can name.** Set `ledger.models.supplier` and `ledger.models.employee`, and add any foreign keys to those tables in your own migrations.

## API

Either set `ledger.routes.enabled` with a prefix and middleware, or mount the routes in your own group:

```php
Route::prefix('money')->name('api.money.')->group(fn () => Ledger\LedgerRoutes::register());
```

The response shapes are JSON Schemas in `contracts/`.

## Screens

`resources/svelte` holds the Svelte 5 pages and their API client. The host app must provide these import aliases:

- `#lib/api/client.js` (`api.get/post/put/delete`)
- the UI kit under `#lib/ui/`
- `#routes`

Then it can mount the pages in its own router.

## Configuration

`php artisan vendor:publish --tag=ledger-config` copies `config/ledger.php`. It holds the locked period (`LEDGER_LOCKED_UNTIL`), the rounding tolerance, the models and the routes.
