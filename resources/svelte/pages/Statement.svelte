<script>
	/**
	 * One account's movements over a period, with the balance before, after
	 * and running down the lines, and where it stands across all time.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';
	import Icon from '#lib/ui/Icon.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { displayDay } from '#lib/ui/dates.js';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';

	let { data } = $props();

	let statement = $derived(data.statement);
	let account = $derived(statement.account);

	const kinds = { asset: 'Asset', liability: 'Liability', equity: 'Equity', income: 'Income', expense: 'Expense' };

	const sorting = new Sorting(
		{
			date: (line) => `${line.date}-${String(line.id).padStart(10, '0')}`,
			description: (line) => line.description.toLowerCase(),
			reference: (line) => line.reference ?? '',
			in: (line) => Number(line.debit),
			out: (line) => Number(line.credit),
			balance: (line) => Number(line.balance)
		},
		'date'
	);

	let lines = $derived(sorting.apply(statement.lines));
	let differsOverall = $derived(Number(statement.overall) !== Number(statement.closing));
</script>

<svelte:head>
	<title>{account.name}</title>
</svelte:head>

<a class="back" href={route(`${ledger.routes}accounts`)}>
	<Icon name="chevron-left" size={16} />
	Chart of accounts
</a>

<header class="page-header">
	<div>
		<h1 class="page-title">{account.name}</h1>
		<p class="page-description">{account.code}, {kinds[account.type] ?? account.type}{account.is_group ? ', a heading: figures include everything under it' : ''}</p>
	</div>
</header>

<div class="report-toolbar"><PeriodPicker period={statement.period} /></div>

<div class="stat-grid">
	<StatTile label="Brought forward" value={money(statement.opening)} detail="Before this period" />
	<StatTile label="In" value={money(statement.in)} detail="Debits in this period" />
	<StatTile label="Out" value={money(statement.out)} detail="Credits in this period" />
	<StatTile label="Carried forward" value={money(statement.closing)} detail="At the end of this period" tone={Number(statement.closing) < 0 ? 'bad' : null} />
</div>

{#if differsOverall}
	<p class="overall">
		Across all time this account stands at <strong>{money(statement.overall)}</strong>. Widen the dates to see the movements that make it up.
	</p>
{/if}

<section class="card">
	<div class="list-toolbar">
		<h2 class="section-title">Movements</h2>
		<span class="hint">{statement.lines.length} {statement.lines.length === 1 ? 'line' : 'lines'}</span>
	</div>

	<div class="table-wrap">
		<table class="table">
			<thead>
				<tr>
					<SortHeader {sorting} key="date">Date</SortHeader>
					<SortHeader {sorting} key="description">Description</SortHeader>
					<SortHeader {sorting} key="reference">Reference</SortHeader>
					<SortHeader {sorting} key="in" numeric>In</SortHeader>
					<SortHeader {sorting} key="out" numeric>Out</SortHeader>
					<SortHeader {sorting} key="balance" numeric>Balance</SortHeader>
				</tr>
			</thead>
			<tbody>
				<tr class="edge">
					<td colspan="5">Brought forward</td>
					<td class="cell-num">{money(statement.opening)}</td>
				</tr>
				{#each lines as line (line.id)}
					<tr>
						<td class="cell-nowrap">{displayDay(line.date)}</td>
						<td class="cell-wrap">
							{line.description}
							{#if line.memo}<span class="cell-sub">{line.memo}</span>{/if}
							{#if line.party}<span class="cell-sub">{line.party}</span>{/if}
							{#if line.source}
								<span class="cell-sub">
									{#if ledger.documentLink(line.source)}
										<a class="source" href={ledger.documentLink(line.source)}>From {line.source.label}</a>
									{:else}
										From {line.source.label}
									{/if}
								</span>
							{/if}
						</td>
						<td class="cell-soft">{line.reference ?? '—'}</td>
						<td class="cell-num">{Number(line.debit) > 0 ? money(line.debit) : ''}</td>
						<td class="cell-num">{Number(line.credit) > 0 ? money(line.credit) : ''}</td>
						<td class="cell-num cell-strong">{money(line.balance)}</td>
					</tr>
				{:else}
					<tr>
						<td colspan="6" class="empty-state">Nothing moved through this account in this period.</td>
					</tr>
				{/each}
				<tr class="edge total">
					<td colspan="3">Carried forward</td>
					<td class="cell-num">{money(statement.in)}</td>
					<td class="cell-num">{money(statement.out)}</td>
					<td class="cell-num">{money(statement.closing)}</td>
				</tr>
			</tbody>
		</table>
	</div>
</section>

<style>
	.back {
		display: inline-flex;
		align-items: center;
		gap: 0.25rem;
		margin-bottom: 0.75rem;
		color: var(--muted);
		font-size: 13px;
		text-decoration: none;
	}

	.back:hover {
		color: var(--fg);
	}

	.overall {
		margin: 0 0 1rem;
		padding: 0.75rem 1rem;
		border-radius: var(--radius);
		background: var(--sunken);
		color: var(--muted);
	}

	.overall strong {
		color: var(--fg);
	}

	.source {
		color: inherit;
	}

	.source:hover {
		color: var(--fg);
	}

	.section-title {
		margin: 0;
		font-size: 14px;
		font-weight: 600;
	}

	.edge td {
		background: var(--sunken);
		color: var(--muted);
	}

	.total td {
		color: var(--fg);
		font-weight: 600;
	}
</style>
