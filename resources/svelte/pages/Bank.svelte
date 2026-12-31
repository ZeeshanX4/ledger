<script>
	/**
	 * A bank, cash or card account as the bank's own statement shows it:
	 * this account alone, newest first, each line ticked off once checked
	 * against the real one. The ticked lines' total is what should match
	 * the paper statement.
	 */
	import { goto, invalidateAll } from '$app/navigation';
	import { page } from '$app/state';
	import { route } from '#routes';
	import { bank, journal } from '#ledger/api.js';
	import { ledger } from '#ledger/config.js';
	import ConfirmDialog from '#lib/ui/ConfirmDialog.svelte';
	import Icon from '#lib/ui/Icon.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import Tabs from '#lib/ui/Tabs.svelte';
	import { displayDay } from '#lib/ui/dates.js';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	let { data } = $props();

	/* The host's own header actions, if it gave any. */
	const Actions = ledger.bankActions;

	let statement = $derived(data.statement);
	let search = $state('');
	let ticking = $state(null);
	let deleting = $state(null);
	let busy = $state(false);

	/** The other bank screens keep showing the account and period chosen here. */
	let tabs = $derived.by(() => {
		const kept = statement.account ? new URLSearchParams({ account: String(statement.account.id), ...statement.period }) : new URLSearchParams();

		return ledger.bankTabs.map((tab) => ({
			href: kept.size > 0 ? `${route(tab.route)}?${kept}` : route(tab.route),
			label: tab.label,
			current: tab.route === `${ledger.routes}bank`
		}));
	});

	const sorting = new Sorting(
		{
			date: (line) => `${line.date}-${String(line.id).padStart(10, '0')}`,
			description: (line) => line.description.toLowerCase(),
			reference: (line) => line.reference ?? '',
			in: (line) => Number(line.debit),
			out: (line) => Number(line.credit),
			balance: (line) => Number(line.balance),
			reconciled: (line) => (line.reconciled ? 1 : 0)
		},
		'date',
		'desc'
	);

	/** Matches the words on a line, or its amount typed as 1234.50 or 1,234.50. */
	let lines = $derived.by(() => {
		const needle = search.trim().toLowerCase();
		const all = statement.lines ?? [];

		if (needle === '') {
			return sorting.apply(all);
		}

		return sorting.apply(
			all.filter((line) => {
				const amount = Number(line.debit) > 0 ? Number(line.debit) : Number(line.credit);
				const text = [line.description, line.reference, line.memo, line.party, amount.toFixed(2), amount.toLocaleString('en-GB', { minimumFractionDigits: 2 })];

				return text.some((part) => part?.toLowerCase().includes(needle));
			})
		);
	});

	function chooseAccount(event) {
		const url = new URL(page.url);
		url.searchParams.set('account', event.currentTarget.value);
		goto(url, { keepFocus: true, noScroll: true });
	}

	async function tick(line) {
		ticking = line.id;

		try {
			await bank.reconcile(line.id);
			await invalidateAll();
		} catch (failure) {
			toasts.problem(failure.message);
		} finally {
			ticking = null;
		}
	}

	async function remove() {
		busy = true;

		try {
			const result = await journal.remove(deleting.entry_id);
			toasts.success(`${result?.deleted ?? 'Entry'} deleted`);
			deleting = null;
			await invalidateAll();
		} catch (failure) {
			toasts.problem(failure.message);
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>Bank statement</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Bank</h1>
		<p class="page-description">Each account as its own statement shows it. Tick a line once it matches the real one.</p>
	</div>
	{#if Actions}
		<div class="page-actions"><Actions /></div>
	{/if}
</header>

{#if tabs.length > 0}<Tabs {tabs} label="Bank" />{/if}

{#if statement.account === null}
	<div class="card empty-state">
		<p>No account is marked as one money is paid from yet.</p>
		<a class="btn btn-secondary btn-sm" href={route(`${ledger.routes}accounts`)}>Open the chart of accounts</a>
	</div>
{:else}
	<div class="report-toolbar">
		<select class="input account" aria-label="Account" value={String(statement.account.id)} onchange={chooseAccount}>
			{#each statement.accounts as account (account.id)}
				<option value={String(account.id)}>{account.code} {account.name}</option>
			{/each}
		</select>
		<PeriodPicker period={statement.period} />
	</div>

	<div class="stat-grid">
		<StatTile label="Holds today" value={money(statement.today)} detail={Number(statement.post_dated) !== 0 ? `${money(statement.post_dated)} more dated after today` : 'Up to and including today'} />
		<StatTile label="In" value={money(statement.in)} detail="In this period" />
		<StatTile label="Out" value={money(statement.out)} detail="In this period" />
		<StatTile
			label="Ticked off"
			value="{statement.reconciliation.done} of {statement.reconciliation.total}"
			detail="{money(statement.reconciliation.cleared)} cleared, {money(statement.reconciliation.outstanding)} still to match"
			tone={statement.reconciliation.total > 0 && statement.reconciliation.done === statement.reconciliation.total ? 'good' : undefined}
		/>
	</div>

	{#if statement.pots.length > 0}
		<p class="pots">
			Pots under this account, not on its statement:
			{#each statement.pots as pot, index (pot.id)}
				<a href={route(`${ledger.routes}statement`, { account: pot.id })}>{pot.name}</a> {money(pot.balance)}{index < statement.pots.length - 1 ? ', ' : ''}
			{/each}
		</p>
	{/if}

	<div class="card">
		<div class="list-toolbar">
			<input class="input search" type="search" placeholder="Search description, reference, party or amount" aria-label="Search the statement" bind:value={search} />
		</div>

		<div class="table-wrap">
			<table class="table">
				<thead>
					<tr>
						<SortHeader {sorting} key="reconciled"><span class="visually-hidden">Ticked</span><Icon name="check" size={14} /></SortHeader>
						<SortHeader {sorting} key="date">Date</SortHeader>
						<SortHeader {sorting} key="description">Description</SortHeader>
						<SortHeader {sorting} key="reference">Reference</SortHeader>
						<SortHeader {sorting} key="in" numeric>In</SortHeader>
						<SortHeader {sorting} key="out" numeric>Out</SortHeader>
						<SortHeader {sorting} key="balance" numeric>Balance</SortHeader>
						<th><span class="visually-hidden">Actions</span></th>
					</tr>
				</thead>
				<tbody>
					{#each lines as line (line.id)}
						<tr class={line.reconciled ? 'ticked' : ''}>
							<td>
								<input
									type="checkbox"
									checked={line.reconciled}
									disabled={ticking === line.id}
									aria-label="{line.reconciled ? 'Untick' : 'Tick'} {line.description} on {displayDay(line.date)}"
									onchange={() => tick(line)}
								/>
							</td>
							<td class="cell-nowrap">{displayDay(line.date)}</td>
							<td class="cell-wrap">
								{line.description}
								{#if line.memo}<span class="cell-sub">{line.memo}</span>{/if}
								{#if line.party}<span class="cell-sub">{line.party}</span>{/if}
							</td>
							<td class="cell-soft">{line.reference ?? ''}</td>
							<td class="cell-num">{Number(line.debit) > 0 ? money(line.debit) : ''}</td>
							<td class="cell-num">{Number(line.credit) > 0 ? money(line.credit) : ''}</td>
							<td class="cell-num cell-strong">{money(line.balance)}</td>
							<td class="cell-actions">
								{#if ledger.documentLink(line.source)}
									<a class="icon-btn" href={ledger.documentLink(line.source)} aria-label="Open the {line.source.label}" title="Open the {line.source.label}"><Icon name="pencil" size={16} /></a>
								{/if}
								<button type="button" class="icon-btn" aria-label="Delete {line.description}" title="Delete" onclick={() => (deleting = line)}><Icon name="trash" size={16} /></button>
							</td>
						</tr>
					{:else}
						<tr>
							<td colspan="8" class="empty-state">{search ? 'No line matches that search.' : 'Nothing moved through this account in this period.'}</td>
						</tr>
					{/each}
				</tbody>
				<tfoot>
					<tr>
						<td colspan="4">Brought forward {money(statement.opening)}</td>
						<td class="cell-num">{money(statement.in)}</td>
						<td class="cell-num">{money(statement.out)}</td>
						<td class="cell-num cell-strong">{money(statement.closing)}</td>
						<td></td>
					</tr>
				</tfoot>
			</table>
		</div>
	</div>
{/if}

<ConfirmDialog
	open={deleting !== null}
	title="Delete this {deleting?.source?.label?.toLowerCase() ?? 'entry'}?"
	message={deleting?.is_manual ? 'The journal entry comes out of the books.' : `The ${deleting?.source?.label?.toLowerCase() ?? 'document'} it came from is deleted too, with everything it posted.`}
	confirmLabel="Delete"
	{busy}
	onconfirm={remove}
	oncancel={() => (deleting = null)}
/>

<style>
	.account {
		width: auto;
		min-width: 14rem;
	}

	.search {
		flex: 1;
		max-width: 26rem;
	}

	.pots {
		margin: 0 0 1rem;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.pots a {
		color: var(--fg);
	}

	tr.ticked td {
		color: var(--muted);
	}

	tfoot td {
		border-top: 1px solid var(--line);
		color: var(--muted);
	}
</style>
