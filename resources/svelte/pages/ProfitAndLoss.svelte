<script>
	/**
	 * What was earned over a period and what it cost, by account, and the
	 * profit or loss left. Bills count from the day they arrived and
	 * takings from the day they were earned, not when the money moved.
	 */
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import ReportSection from '#ledger/components/ReportSection.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { money } from '#lib/ui/format.js';

	let { data } = $props();

	let report = $derived(data.report);
	let profit = $derived(Number(report.profit));
	let showingEmpty = $derived(page.url.searchParams.get('all') === '1');

	function toggleEmpty(event) {
		const url = new URL(page.url);
		event.currentTarget.checked ? url.searchParams.set('all', '1') : url.searchParams.delete('all');
		goto(url, { keepFocus: true, noScroll: true });
	}
</script>

<svelte:head>
	<title>Profit and loss</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Profit and loss</h1>
		<p class="page-description">What was earned, and what it cost.</p>
	</div>
</header>

<div class="report-toolbar">
	<PeriodPicker period={report.period} />
	<label class="check-row toolbar-check">
		<span class="label">Show empty accounts</span>
		<input class="switch" type="checkbox" checked={showingEmpty} onchange={toggleEmpty} />
	</label>
</div>

<div class="stat-grid">
	<StatTile label="Income" value={money(report.total_income)} detail="Everything earned in this period" />
	<StatTile label="Expenses" value={money(report.total_expenses)} detail="Everything it cost to earn it" />
	<StatTile label={profit < 0 ? 'Loss' : 'Profit'} value={money(report.profit)} detail={report.margin === null ? 'No income to compare against' : `${report.margin}% of income`} tone={profit < 0 ? 'bad' : 'good'} />
</div>

<div class="report-columns">
	<ReportSection title="Income" tree={report.income} columns={[{ key: 'balance', label: 'Amount' }]} total={{ balance: report.total_income }} totalLabel="Total income" empty="Nothing was earned in this period." period={report.period} />
	<ReportSection title="Expenses" tree={report.expenses} columns={[{ key: 'balance', label: 'Amount' }]} total={{ balance: report.total_expenses }} totalLabel="Total expenses" empty="Nothing was spent in this period." period={report.period} />
</div>

<section class="card bottom-line">
	<div>
		<h2>{profit < 0 ? 'Loss for the period' : 'Profit for the period'}</h2>
		<p>Income less expenses. Unpaid bills count from the day they arrived and takings from the day they were earned, so this is what the business made, not what moved through the bank.</p>
	</div>
	<strong class={profit < 0 ? 'down' : 'up'}>{money(report.profit)}</strong>
</section>

<style>
	.toolbar-check {
		margin-left: auto;
	}

	.report-columns {
		display: grid;
		gap: 1.5rem;
		align-items: start;
	}

	@media (min-width: 1024px) {
		.report-columns {
			grid-template-columns: 1fr 1fr;
		}
	}

	.bottom-line {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 1rem;
		margin-top: 1.5rem;
		padding: 1.25rem;
	}

	.bottom-line h2 {
		margin: 0;
		font-size: 1rem;
		font-weight: 600;
	}

	.bottom-line p {
		max-width: 60ch;
		margin: 0.25rem 0 0;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.bottom-line strong {
		font-size: 1.875rem;
		font-weight: 700;
		font-variant-numeric: tabular-nums;
	}

	.up {
		color: var(--success);
	}

	.down {
		color: var(--danger);
	}
</style>
