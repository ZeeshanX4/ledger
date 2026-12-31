<script>
	/**
	 * What the business owns and owes at the end of a period, beside where
	 * it stood the day before the period began, and the check that what it
	 * owns equals what it owes plus what is left over.
	 */
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import ReportSection from '#ledger/components/ReportSection.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { displayDay } from '#lib/ui/dates.js';
	import { money } from '#lib/ui/format.js';

	let { data } = $props();

	let report = $derived(data.report);
	let comparing = $state(true);
	let showingEmpty = $derived(page.url.searchParams.get('all') === '1');
	let balanced = $derived(Math.abs(Number(report.balances.difference)) < 0.005);

	let columns = $derived(
		comparing
			? [
					{ key: 'opening', label: `At ${displayDay(report.opening_date)}` },
					{ key: 'closing', label: `At ${displayDay(report.period.to)}` },
					{ key: 'movement', label: 'Moved', signed: true }
				]
			: [{ key: 'closing', label: `At ${displayDay(report.period.to)}` }]
	);

	const withMovement = (pair) => ({ ...pair, movement: (Number(pair.closing) - Number(pair.opening)).toFixed(2) });

	/** Equity accounts plus the profit kept in the business, which is not an account of its own and so has no id. */
	let leftOver = $derived([...report.equity, { id: null, code: '', name: 'Profit kept in the business', children: [], ...withMovement(report.totals.profit) }]);

	let leftOverTotal = $derived(
		withMovement({
			opening: (Number(report.totals.equity.opening) + Number(report.totals.profit.opening)).toFixed(2),
			closing: (Number(report.totals.equity.closing) + Number(report.totals.profit.closing)).toFixed(2)
		})
	);

	function toggleEmpty(event) {
		const url = new URL(page.url);
		event.currentTarget.checked ? url.searchParams.set('all', '1') : url.searchParams.delete('all');
		goto(url, { keepFocus: true, noScroll: true });
	}
</script>

<svelte:head>
	<title>Balance sheet</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Balance sheet</h1>
		<p class="page-description">What the business owns and owes.</p>
	</div>
</header>

<div class="report-toolbar">
	<PeriodPicker period={report.period} />
	<label class="check-row toolbar-check">
		<span class="label">Compare with the start</span>
		<input class="switch" type="checkbox" bind:checked={comparing} />
	</label>
	<label class="check-row">
		<span class="label">Show empty accounts</span>
		<input class="switch" type="checkbox" checked={showingEmpty} onchange={toggleEmpty} />
	</label>
</div>

<div class="stat-grid">
	<StatTile label="What you own" value={money(report.balances.assets)} detail="At {displayDay(report.period.to)}" />
	<StatTile label="Owed plus what's left over" value={money(report.balances.claims)} detail="Liabilities, equity and profit to date" />
	<StatTile
		label="Difference"
		value={money(report.balances.difference)}
		detail={balanced ? 'The two sides agree' : 'The books do not balance; check the trial balance'}
		tone={balanced ? 'good' : 'bad'}
	/>
</div>

{#if !comparing}
	<p class="snapshot">A snapshot at {displayDay(report.period.to)}. Everything up to and including that day counts; the start date only matters with the comparison on.</p>
{/if}

<div class="report-columns">
	<ReportSection title="What you own" tree={report.assets} {columns} total={withMovement(report.totals.assets)} totalLabel="Total assets" empty="Nothing recorded yet." period={report.period} />
	<div class="stack">
		<ReportSection title="What you owe" tree={report.liabilities} {columns} total={withMovement(report.totals.liabilities)} totalLabel="Total liabilities" empty="Nothing owed." period={report.period} />
		<ReportSection title="What's left over" tree={leftOver} {columns} total={leftOverTotal} totalLabel="Total left over" period={report.period} />
	</div>
</div>

<style>
	.toolbar-check {
		margin-left: auto;
	}

	.snapshot {
		margin: 0 0 1rem;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.report-columns {
		display: grid;
		gap: 1.5rem;
		align-items: start;
	}

	.stack {
		display: grid;
		gap: 1.5rem;
	}

	@media (min-width: 1024px) {
		.report-columns {
			grid-template-columns: 1fr 1fr;
		}
	}

</style>
