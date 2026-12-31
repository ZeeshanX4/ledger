<script>
	/**
	 * Every account with movement in the period, net in the column it leans
	 * to. The two columns agree when the books are sound; if they do not,
	 * nothing built on them can be trusted.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';

	let { data } = $props();

	let report = $derived(data.report);
	let search = $state('');
	let difference = $derived(Number(report.debits) - Number(report.credits));
	let agrees = $derived(Math.abs(difference) < 0.005);

	const typeLabels = { asset: 'Asset', liability: 'Liability', equity: 'Equity', income: 'Income', expense: 'Expense' };

	const sorting = new Sorting(
		{
			code: (row) => row.code,
			name: (row) => row.name.toLowerCase(),
			type: (row) => row.type,
			debit: (row) => Number(row.debit),
			credit: (row) => Number(row.credit)
		},
		'code',
		'asc'
	);

	let rows = $derived.by(() => {
		const needle = search.trim().toLowerCase();
		const matching = needle === '' ? report.rows : report.rows.filter((row) => row.name.toLowerCase().includes(needle) || row.code.toLowerCase().includes(needle));

		return sorting.apply(matching);
	});

	const statementOf = (row) => `${route(`${ledger.routes}statement`, { account: row.id })}?${new URLSearchParams(report.period)}`;
</script>

<svelte:head>
	<title>Trial balance</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Trial balance</h1>
		<p class="page-description">Every account's net movement, in the column it leans to. The two totals should agree.</p>
	</div>
</header>

<div class="report-toolbar">
	<PeriodPicker period={report.period} />
	<input class="input search" type="search" placeholder="Find an account" aria-label="Find an account" bind:value={search} />
</div>

<div class="stat-grid">
	<StatTile label="Debits" value={money(report.debits)} detail="{report.rows.length} {report.rows.length === 1 ? 'account' : 'accounts'} moved" />
	<StatTile label="Credits" value={money(report.credits)} detail="In this period" />
	<StatTile label="Difference" value={money(Math.abs(difference))} detail={agrees ? 'The books balance' : 'The books do not balance'} tone={agrees ? 'good' : 'bad'} />
</div>

<div class="card">
	{#if report.rows.length === 0}
		<div class="empty-state"><p>Nothing was posted in this period.</p></div>
	{:else if rows.length === 0}
		<div class="empty-state"><p>No account matches "{search}".</p></div>
	{:else}
		<div class="table-wrap">
			<table class="table">
				<thead>
					<tr>
						<SortHeader {sorting} key="code">Code</SortHeader>
						<SortHeader {sorting} key="name">Account</SortHeader>
						<SortHeader {sorting} key="type">Type</SortHeader>
						<SortHeader {sorting} key="debit" numeric>Debit</SortHeader>
						<SortHeader {sorting} key="credit" numeric>Credit</SortHeader>
					</tr>
				</thead>
				<tbody>
					{#each rows as row (row.id)}
						<tr>
							<td class="cell-soft code">{row.code}</td>
							<td class="cell-wrap"><a class="link-button" href={statementOf(row)}>{row.name}</a></td>
							<td class="cell-soft">{typeLabels[row.type] ?? row.type}</td>
							<td class="cell-num">{Number(row.debit) > 0 ? money(row.debit) : ''}</td>
							<td class="cell-num">{Number(row.credit) > 0 ? money(row.credit) : ''}</td>
						</tr>
					{/each}
				</tbody>
				<tfoot>
					<tr>
						<td colspan="3" class="cell-strong">Total{search.trim() !== '' ? ', every account' : ''}</td>
						<td class="cell-num cell-strong">{money(report.debits)}</td>
						<td class="cell-num cell-strong">{money(report.credits)}</td>
					</tr>
				</tfoot>
			</table>
		</div>
	{/if}
</div>

<style>
	.search {
		width: auto;
		min-width: 14rem;
		margin-left: auto;
	}

	.code {
		width: 4.5rem;
		font-variant-numeric: tabular-nums;
	}

	tfoot td {
		border-top: 1px solid var(--line);
	}
</style>
