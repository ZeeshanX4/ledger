<script>
	/**
	 * Every pound through the tills and the bank and what was on the other
	 * side of it: what was sold against what arrived as cash, each account
	 * explained by what moved it, and what is still owed either way.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';
	import AmountTable from '#ledger/components/AmountTable.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';

	let { data } = $props();

	let report = $derived(data.report);
	let owedOut = $derived(Number(report.owed.payables) + Number(report.owed.wages) + Number(report.owed.cards));
	let net = $derived(Number(report.net_position));

	const sorting = new Sorting(
		{
			name: (row) => row.name.toLowerCase(),
			earned: (row) => Number(row.earned),
			in_cash: (row) => Number(row.in_cash),
			other: (row) => Number(row.earned) - Number(row.in_cash)
		},
		'earned',
		'desc'
	);

	let sales = $derived(sorting.apply(report.sales.rows));

	const statementOf = (row) => `${route(`${ledger.routes}statement`, { account: row.id })}?${new URLSearchParams(report.period)}`;
	const notCash = (row) => money(Number(row.earned) - Number(row.in_cash));
</script>

<svelte:head>
	<title>Cash analysis</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Cash analysis</h1>
		<p class="page-description">Every pound through the tills and the bank, and what was on the other side of it.</p>
	</div>
</header>

<div class="report-toolbar">
	<PeriodPicker period={report.period} />
</div>

<div class="stat-grid five">
	<StatTile label="Sold" value={money(report.sales.earned)} detail="Everything earned, however it was paid" />
	<StatTile label="Cash and bank held" value={money(report.total_held)} detail="What the books say you hold" />
	<StatTile label="Owed to you" value={money(report.owed.receivables)} detail="Card and platform takings still to arrive" />
	<StatTile label="Owed by you" value={money(owedOut)} detail="Suppliers, wages and cards" tone={owedOut > 0.005 ? 'bad' : undefined} />
	<StatTile label="Net position" value={money(report.net_position)} detail="Held and owed to you, less what you owe" tone={net < -0.005 ? 'bad' : 'good'} />
</div>

{#if !report.ties_out}
	<p class="card warning">These figures do not add up. Some movements could not be matched to another account, so the lists below come to less than the closing balance. The difference shows against each account.</p>
{/if}

<section class="card block">
	<div class="block-head">
		<h2>Sales, and how much of them were cash</h2>
		<p>What each channel earned, against the part that went straight into the drawer. Card and platform takings are earned on the day and reach the bank later, so they show further down as money into the bank, never as cash.</p>
	</div>
	{#if sales.length === 0}
		<p class="nothing">Nothing was sold in this period.</p>
	{:else}
		<div class="table-wrap">
			<table class="table">
				<thead>
					<tr>
						<SortHeader {sorting} key="name">Channel</SortHeader>
						<SortHeader {sorting} key="earned" numeric>Sold</SortHeader>
						<SortHeader {sorting} key="in_cash" numeric>Of that, cash</SortHeader>
						<SortHeader {sorting} key="other" numeric>Not cash</SortHeader>
					</tr>
				</thead>
				<tbody>
					{#each sales as row (row.id)}
						<tr>
							<td class="cell-wrap"><a class="link-button" href={statementOf(row)}>{row.name}</a></td>
							<td class="cell-num">{money(row.earned)}</td>
							<td class="cell-num">{money(row.in_cash)}</td>
							<td class="cell-num cell-soft">{notCash(row)}</td>
						</tr>
					{/each}
				</tbody>
				<tfoot>
					<tr>
						<td class="cell-strong">Total sold</td>
						<td class="cell-num cell-strong">{money(report.sales.earned)}</td>
						<td class="cell-num cell-strong">{money(report.sales.in_cash)}</td>
						<td class="cell-num cell-strong">{notCash(report.sales)}</td>
					</tr>
				</tfoot>
			</table>
		</div>
	{/if}
</section>

{#each report.accounts as account (account.id)}
	<section class="card block">
		<div class="block-head account-head">
			<div>
				<h2><a class="link-button" href={statementOf(account)}>{account.name}</a></h2>
				<p>Opened at {money(account.opening)}, took in {money(account.total_in)}, paid out {money(account.total_out)}.</p>
			</div>
			<div class="closing">
				<span>Closing</span>
				<strong class={{ down: Number(account.closing) < 0 }}>{money(account.closing)}</strong>
			</div>
		</div>
		<div class="halves">
			<div>
				<h3>Money in, and what it came from</h3>
				<AmountTable rows={account.in} nameLabel="From" total={account.total_in} totalLabel="Total in" empty="Nothing came in." period={report.period} />
			</div>
			<div>
				<h3>Money out, and where it went</h3>
				<AmountTable rows={account.out} nameLabel="To" total={account.total_out} totalLabel="Total out" empty="Nothing went out." period={report.period} />
			</div>
		</div>
		<p class="check">
			{money(account.opening)} opening + {money(account.total_in)} in − {money(account.total_out)} out =
			<strong>{money(Number(account.opening) + Number(account.total_in) - Number(account.total_out))}</strong>
			{#if Math.abs(Number(account.unexplained)) >= 0.005}<span class="down">, {money(account.unexplained)} not accounted for against the closing balance</span>{/if}
		</p>
	</section>
{:else}
	<p class="card nothing">No cash or bank accounts are set up yet.</p>
{/each}

<div class="owed">
	<section class="card block">
		<div class="block-head"><h2>Owed to suppliers</h2></div>
		<AmountTable rows={report.owed.suppliers} nameLabel="Supplier" total={report.owed.payables} empty="Nothing outstanding." period={report.period} />
	</section>
	<section class="card block">
		<div class="block-head"><h2>Owed to staff</h2></div>
		<AmountTable rows={report.owed.employees} nameLabel="Employee" total={report.owed.wages} empty="Nothing outstanding." period={report.period} />
	</section>
	<section class="card block">
		<div class="block-head"><h2>Owed to you</h2></div>
		<AmountTable rows={report.owed.owed_to_you} nameLabel="From" total={report.owed.receivables} empty="Nothing outstanding." period={report.period} />
	</section>
</div>

<style>
	@media (min-width: 1280px) {
		.five {
			grid-template-columns: repeat(5, minmax(0, 1fr));
		}
	}

	.warning {
		margin: 0 0 1.5rem;
		padding: 1rem 1.25rem;
		border-color: var(--warning);
		background: var(--warning-soft);
		color: var(--warning);
		font-size: 0.875rem;
	}

	.block {
		margin-bottom: 1.5rem;
		overflow: hidden;
	}

	.block-head {
		padding: 1rem 1.25rem;
		border-bottom: 1px solid var(--line);
	}

	.block-head h2 {
		margin: 0;
		font-size: 0.9375rem;
		font-weight: 600;
	}

	.block-head p {
		max-width: 75ch;
		margin: 0.25rem 0 0;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.account-head {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		justify-content: space-between;
		gap: 1rem;
	}

	.closing {
		text-align: right;
	}

	.closing span {
		display: block;
		color: var(--muted);
		font-size: 0.8125rem;
	}

	.closing strong {
		font-size: 1.5rem;
		font-weight: 700;
		font-variant-numeric: tabular-nums;
	}

	.halves {
		display: grid;
	}

	@media (min-width: 1024px) {
		.halves {
			grid-template-columns: 1fr 1fr;
		}

		.halves > div + div {
			border-left: 1px solid var(--line);
		}
	}

	h3 {
		margin: 0;
		padding: 0.75rem 1.25rem 0.25rem;
		font-size: 0.8125rem;
		font-weight: 600;
		color: var(--fg-soft);
	}

	.check {
		margin: 0;
		padding: 0.75rem 1.25rem;
		border-top: 1px solid var(--line);
		color: var(--muted);
		font-size: 0.8125rem;
		font-variant-numeric: tabular-nums;
	}

	.check strong {
		color: var(--fg);
	}

	.nothing {
		margin: 0;
		padding: 1.25rem;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.owed {
		display: grid;
		gap: 1.5rem;
		align-items: start;
	}

	.owed .block {
		margin-bottom: 0;
	}

	@media (min-width: 1024px) {
		.owed {
			grid-template-columns: repeat(3, minmax(0, 1fr));
		}
	}

	.down {
		color: var(--danger);
	}
</style>
