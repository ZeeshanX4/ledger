<script>
	/**
	 * Money that actually came into and left the tills and bank accounts
	 * over a period, by where it came from or went, split between till and
	 * bank, and how that takes the opening balance to the closing one.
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
	let net = $derived(Number(report.net.total));

	const sorting = new Sorting(
		{
			name: (row) => `${row.code} ${row.name}`.toLowerCase(),
			cash: (row) => Number(row.cash),
			bank: (row) => Number(row.bank),
			total: (row) => Number(row.total)
		},
		'name',
		'asc'
	);

	/** The other section is left out when nothing moved through it. */
	let sections = $derived(report.sections.filter((section) => section.rows.length > 0 || section.key !== 'other').map((section) => ({ ...section, rows: sorting.apply(section.rows) })));

	const statementOf = (row) => `${route(`${ledger.routes}statement`, { account: row.id })}?${new URLSearchParams(report.period)}`;

	/** A dash for nothing, and a minus sign for money going out. */
	function figure(value) {
		const amount = Number(value);

		return Math.abs(amount) < 0.005 ? '—' : `${amount < 0 ? '−' : ''}${money(Math.abs(amount))}`;
	}

	const tone = (value) => (Number(value) < -0.005 ? 'down' : Number(value) > 0.005 ? 'up' : 'cell-soft');
</script>

<svelte:head>
	<title>Cash flow statement</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Cash flow statement</h1>
		<p class="page-description">Money actually in and out, split between the tills and the bank.</p>
	</div>
</header>

<div class="report-toolbar">
	<PeriodPicker period={report.period} />
</div>

<div class="stat-grid">
	<StatTile label="Opening cash" value={figure(report.position.opening.total)} detail="Tills and bank at the start" />
	<StatTile label="Net movement" value={figure(report.net.total)} detail="Money in less money out" tone={net < -0.005 ? 'bad' : net > 0.005 ? 'good' : undefined} />
	<StatTile label="Closing cash" value={figure(report.position.closing.total)} detail="Tills and bank at the end" />
</div>

<section class="card">
	<div class="table-wrap">
		<table class="table">
			<thead>
				<tr>
					<SortHeader {sorting} key="name">Where from or to</SortHeader>
					<SortHeader {sorting} key="cash" numeric>Cash</SortHeader>
					<SortHeader {sorting} key="bank" numeric>Bank</SortHeader>
					<SortHeader {sorting} key="total" numeric>Total</SortHeader>
				</tr>
			</thead>
			{#each sections as section (section.key)}
				<tbody>
					<tr class="section-row">
						<td class="cell-strong">{section.title}</td>
						<td class="cell-num cell-strong {tone(section.cash)}">{figure(section.cash)}</td>
						<td class="cell-num cell-strong {tone(section.bank)}">{figure(section.bank)}</td>
						<td class="cell-num cell-strong {tone(section.total)}">{figure(section.total)}</td>
					</tr>
					{#each section.rows as row (row.id)}
						<tr>
							<td class="cell-wrap indent">
								<a class="link-button" href={statementOf(row)}><span class="cell-soft code">{row.code}</span> {row.name}</a>
							</td>
							<td class="cell-num">{figure(row.cash)}</td>
							<td class="cell-num">{figure(row.bank)}</td>
							<td class="cell-num">{figure(row.total)}</td>
						</tr>
					{:else}
						<tr><td colspan="4" class="cell-soft indent">Nothing in this period.</td></tr>
					{/each}
				</tbody>
			{/each}
			<tfoot>
				<tr>
					<td class="cell-strong">Net cash movement</td>
					<td class="cell-num cell-strong {tone(report.net.cash)}">{figure(report.net.cash)}</td>
					<td class="cell-num cell-strong {tone(report.net.bank)}">{figure(report.net.bank)}</td>
					<td class="cell-num cell-strong {tone(report.net.total)}">{figure(report.net.total)}</td>
				</tr>
			</tfoot>
		</table>
	</div>

	<div class="table-wrap position">
		<table class="table">
			<tbody>
				<tr>
					<td>Cash at the start</td>
					<td class="cell-num">{figure(report.position.opening.cash)}</td>
					<td class="cell-num">{figure(report.position.opening.bank)}</td>
					<td class="cell-num">{figure(report.position.opening.total)}</td>
				</tr>
				<tr>
					<td>Net movement</td>
					<td class="cell-num">{figure(report.net.cash)}</td>
					<td class="cell-num">{figure(report.net.bank)}</td>
					<td class="cell-num">{figure(report.net.total)}</td>
				</tr>
				<tr>
					<td class="cell-strong">Cash at the end</td>
					<td class="cell-num cell-strong">{figure(report.position.closing.cash)}</td>
					<td class="cell-num cell-strong">{figure(report.position.closing.bank)}</td>
					<td class="cell-num cell-strong">{figure(report.position.closing.total)}</td>
				</tr>
			</tbody>
		</table>
	</div>

	{#if Math.abs(Number(report.card_spending)) >= 0.005}
		<div class="memo">
			<p class="memo-line"><span>Put on credit cards</span> <strong>{money(report.card_spending)}</strong></p>
			<p class="cell-soft">Bought on a card this period. It moves no cash, so it is not in the totals above; the money leaves when the card bill is paid, under other cash movements.</p>
		</div>
	{/if}
</section>

<style>
	.section-row td {
		background: var(--sunken);
	}

	.indent {
		padding-left: 2rem;
	}

	.code {
		margin-right: 0.375rem;
		font-variant-numeric: tabular-nums;
	}

	tfoot td {
		border-top: 1px solid var(--line);
	}

	.position {
		border-top: 1px solid var(--line);
	}

	.position td:first-child {
		width: 40%;
	}

	.memo {
		padding: 1rem 1.25rem;
		border-top: 1px solid var(--line);
		font-size: 0.875rem;
	}

	.memo p {
		margin: 0;
	}

	.memo-line {
		display: flex;
		justify-content: space-between;
		margin-bottom: 0.25rem !important;
	}

	.up {
		color: var(--success);
	}

	.down {
		color: var(--danger);
	}
</style>
