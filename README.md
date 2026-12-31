# Ledger

A double-entry ledger for Laravel. It covers the chart of accounts and journal entries, written by hand or posted from your own documents through mappings. It also has statements and financial reports. A JSON API and Svelte screens come with it.

## Install

The repository is private, so add it as a VCS repository:

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/ZeeshanX4/ledger" }],
"require": { "zeeshanx4/ledger": "^0.2" }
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

The response shapes are JSON Schemas in `contracts/`, with `$id`s under `https://contracts.local/ledger/`.

## Screens

`resources/svelte` holds the Svelte 5 pages: chart of accounts, account statement, mappings, journal, bank statement with reconciling, and the reports (profit and loss, balance sheet, trial balance, cash flow statement and cash analysis). They import each other through `#ledger/`. Point that alias at the folder in Vite, and let Vite serve files from it:

```js
resolve: { alias: [{ find: /^#ledger\//, replacement: `${ledgerScreens}/` }] },
server: { fs: { allow: ['.', ledgerScreens] } }
```

They use these from the host app:

- `#lib/api/client.js` (`api.get/post/put/delete`, throwing errors with `status`, `message` and `errors`)
- `#lib/session/guard.js` (`whileSignedIn`)
- `#lib/ui/`: `ConfirmDialog`, `DatePicker`, `Drawer`, `Icon`, `Pager`, `PeriodPicker`, `SearchSelect`, `SortHeader`, `StatTile`, `Tabs` (`tabs: [{ href, label, current, badge? }]`, `label`), `dates.js`, `format.js`, `periods.js`, `sorting.svelte.js` and `toasts.svelte.js`
- `#routes`, from sveltekit-explicit-routes

With sveltekit-explicit-routes, `routes.js` lists the pages:

```js
Route.prefix('/money').name('money.').group(ledgerPages(Route, ledgerScreens))
```

The screens expect the API at `/admin/money` and the pages named `admin.money.*`. Call `configureLedger({ api, routes })` from `#ledger/config.js` if the host put them elsewhere.

To let the journal and statements open the document behind an entry, pass `documentLink`: it gets the `{ kind, label, id }` your `DescribesDocuments` gives and returns an address, or null.

```js
configureLedger({ documentLink: (source) => (source.kind === 'expense' ? `/admin/expenses?expense=${source.id}` : null) });
```

The bank statement can show tabs for the host's own bank screens, such as receipts and payments. Pass them as route names and labels, the statement's own route included; the chosen account and period carry across:

```js
configureLedger({ bankTabs: [{ route: 'admin.money.bank', label: 'Statement' }, { route: 'admin.money.bank-receipts', label: 'Receipts' }] });
```

The reports read accounts payable and wages owed from the `system.accounts_payable` and `system.wages_payable` mappings, falling back to accounts coded 2000 and 2100.

### Templates

`components/Templates.svelte` keeps any form under a name to fill it in again later. The journal entry form uses it with kind `journal`; a host form can use its own kind:

```svelte
<Templates kind="expense" current={() => form} onuse={(payload) => Object.assign(form, payload)} />
```

They are stored in `memorised_transactions` through the `templates` endpoints, and never post anything themselves.

## Configuration

`php artisan vendor:publish --tag=ledger-config` copies `config/ledger.php`. It holds the locked period (`LEDGER_LOCKED_UNTIL`), the rounding tolerance, the models and the routes.
