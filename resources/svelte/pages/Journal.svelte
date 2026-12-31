<script>
	/**
	 * Every entry in the ledger over a period, newest first, with where each
	 * came from. A hand-written entry is edited here; one from a document is
	 * changed through that document, and deleting it deletes the document.
	 */
	import { goto, invalidateAll } from '$app/navigation';
	import { page } from '$app/state';
	import { route } from '#routes';
	import { journal } from '#ledger/api.js';
	import { ledger } from '#ledger/config.js';
	import JournalEntryDrawer from '#ledger/components/JournalEntryDrawer.svelte';
	import LedgerTabs from '#ledger/components/LedgerTabs.svelte';
	import ConfirmDialog from '#lib/ui/ConfirmDialog.svelte';
	import Icon from '#lib/ui/Icon.svelte';
	import Pager from '#lib/ui/Pager.svelte';
	import PeriodPicker from '#lib/ui/PeriodPicker.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import StatTile from '#lib/ui/StatTile.svelte';
	import { displayDay } from '#lib/ui/dates.js';
	import { money } from '#lib/ui/format.js';
	import { ServerSorting } from '#lib/ui/sorting.svelte.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	let { data } = $props();

	let list = $derived(data.list);
	let filters = $derived(list.filters);

	/** Moves the address to new filters; any change but the page goes back to page one. */
	function setFilters(changes) {
		const url = new URL(page.url);

		for (const [name, value] of Object.entries(changes)) {
			if (value === '' || value === null || value === undefined) {
				url.searchParams.delete(name);
			} else {
				url.searchParams.set(name, value);
			}
		}

		if (!('page' in changes)) {
			url.searchParams.delete('page');
		}

		goto(url, { keepFocus: true, noScroll: true });
	}

	let sorting = $derived(new ServerSorting(filters.sort, filters.direction, (key, direction) => setFilters({ sort: key, direction })));

	let searchText = $state(page.url.searchParams.get('search') ?? '');
	let searchTimer;

	/** Searches a moment after typing stops. */
	function onSearch(event) {
		searchText = event.currentTarget.value;
		clearTimeout(searchTimer);
		searchTimer = setTimeout(() => setFilters({ search: searchText.trim() }), 300);
	}

	/** A document kind such as daily_sale, as words: Daily sale. */
	function kindLabel(kind) {
		const words = kind.replaceAll('_', ' ');

		return words.charAt(0).toUpperCase() + words.slice(1);
	}

	let editing = $state(null);
	let reversing = $state(null);

	$effect.pre(() => {
		if (data.opening) {
			editing = data.opening;
		}
	});

	/** Closing drops ?new= and ?template= so a reload does not open the entry again. */
	function close() {
		editing = null;

		if (page.url.searchParams.has('new') || page.url.searchParams.has('template')) {
			const url = new URL(page.url);
			url.searchParams.delete('new');
			url.searchParams.delete('template');
			goto(url, { replaceState: true, keepFocus: true, noScroll: true });
		}
	}
	let deleting = $state(null);
	let busy = $state(false);

	async function reverse() {
		busy = true;

		try {
			await journal.reverse(reversing.id);
			toasts.success('Reversal posted, dated today');
			reversing = null;
			await invalidateAll();
		} catch (failure) {
			toasts.problem(failure.message);
		} finally {
			busy = false;
		}
	}

	async function remove() {
		busy = true;

		try {
			const result = await journal.remove(deleting.id);
			toasts.success(`${result.deleted} deleted`);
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
	<title>Journal</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Journal</h1>
		<p class="page-description">Every entry in the ledger, and where it came from.</p>
	</div>
	<button type="button" class="btn btn-primary" onclick={() => (editing = {})}>
		<Icon name="plus" size={16} />
		New entry
	</button>
</header>

<LedgerTabs current="journal" />

<div class="report-toolbar"><PeriodPicker period={list.period} /></div>

<div class="stat-grid">
	<StatTile label="Entries" value={String(list.totals.entries)} detail="In this period" />
	<StatTile label="Written by hand" value={String(list.totals.manual)} detail="The rest come from documents" />
	<StatTile label="Value posted" value={money(list.totals.debits)} detail="Total of all entries" />
</div>

<section class="card">
	<div class="list-toolbar">
		<div class="search">
			<Icon name="search" size={16} />
			<input class="input" type="search" placeholder="Description, reference or account" aria-label="Search the journal" value={searchText} oninput={onSearch} />
		</div>
		<div class="segmented" role="group" aria-label="Show">
			<button type="button" aria-pressed={filters.show === 'all'} onclick={() => setFilters({ show: '' })}>Everything</button>
			<button type="button" aria-pressed={filters.show === 'manual'} onclick={() => setFilters({ show: 'manual' })}>By hand</button>
			<button type="button" aria-pressed={filters.show === 'derived'} onclick={() => setFilters({ show: 'derived' })}>From documents</button>
		</div>
	</div>

	<div class="table-wrap">
		<table class="table journal">
			<thead>
				<tr>
					<SortHeader {sorting} key="date">Date</SortHeader>
					<SortHeader {sorting} key="description">Entry</SortHeader>
					<th>Note</th>
					<th class="numeric">In</th>
					<th class="numeric">Out</th>
					<th><span class="visually-hidden">Actions</span></th>
				</tr>
			</thead>
			{#each list.data as entry (entry.id)}
				<tbody>
					<tr class="entry">
						<td class="cell-nowrap cell-strong">{displayDay(entry.entry_date)}</td>
						<td colspan="4">
							<div class="entry-head">
								<span class="cell-strong">{entry.description}</span>
								{#if entry.is_manual}
									<span class="pill pill-warning">By hand</span>
								{:else if entry.source}
									<span class="pill pill-muted">{kindLabel(entry.source.kind)}</span>
								{/if}
								{#if entry.reference}<span class="cell-soft">{entry.reference}</span>{/if}
								{#if entry.created_by}<span class="cell-soft">by {entry.created_by}</span>{/if}
							</div>
						</td>
						<td class="cell-actions">
							{#if entry.is_manual}
								<button type="button" class="icon-btn" aria-label="Edit entry" title="Edit" onclick={() => (editing = entry)}><Icon name="pencil" size={16} /></button>
							{:else if entry.source && ledger.documentLink(entry.source)}
								<a class="icon-btn" href={ledger.documentLink(entry.source)} aria-label="Open the {entry.source.label}" title="Opens the {entry.source.label} this came from"><Icon name="pencil" size={16} /></a>
							{/if}
							<button type="button" class="btn btn-ghost btn-sm" onclick={() => (reversing = entry)}>Reverse</button>
							<button
								type="button"
								class="icon-btn"
								aria-label="Delete entry"
								title={entry.source ? `Deletes the ${entry.source.label} this came from` : 'Delete'}
								onclick={() => (deleting = entry)}><Icon name="trash" size={16} /></button
							>
						</td>
					</tr>
					{#each entry.lines as line (line.id)}
						<tr>
							<td></td>
							<td>
								<a class="account" href={route(`${ledger.routes}statement`, { account: line.account_id })}>
									<span class="code">{line.account_code}</span>
									{line.account_name}
								</a>
							</td>
							<td class="cell-soft">{line.memo ?? '—'}</td>
							<td class="cell-num">{Number(line.debit) > 0 ? money(line.debit) : ''}</td>
							<td class="cell-num">{Number(line.credit) > 0 ? money(line.credit) : ''}</td>
							<td></td>
						</tr>
					{/each}
				</tbody>
			{:else}
				<tbody>
					<tr>
						<td colspan="6" class="empty-state">
							<p class="empty-title">Nothing was posted in this period</p>
							<p>Try a wider period, or another search.</p>
						</td>
					</tr>
				</tbody>
			{/each}
		</table>
	</div>

	<Pager page={list.meta.page} lastPage={list.meta.last_page} total={list.meta.total} perPage={list.meta.per_page} noun="entries" onpage={(number) => setFilters({ page: number })} />
</section>

<p class="footnote">An entry from a sale, invoice or payment is changed through that document, and posts again when it is saved. Deleting one deletes the document and everything it posted.</p>

<JournalEntryDrawer
	entry={editing}
	accountGroups={list.accounts}
	onclose={close}
	onsaved={async () => {
		close();
		await invalidateAll();
	}}
/>

<ConfirmDialog
	open={reversing !== null}
	title="Reverse this entry?"
	message={`Posts the opposite of “${reversing?.description}”, dated today, so the two cancel out. The original stays.`}
	confirmLabel="Reverse"
	{busy}
	onconfirm={reverse}
	oncancel={() => (reversing = null)}
/>

<ConfirmDialog
	open={deleting !== null}
	title={deleting?.source ? `Delete the ${deleting.source.label}?` : 'Delete this entry?'}
	message={deleting?.source
		? `“${deleting.description}” came from the ${deleting.source.label}. Deleting it removes the document too, with everything it posted. This cannot be undone.`
		: `“${deleting?.description}” goes for good. This cannot be undone.`}
	{busy}
	onconfirm={remove}
	oncancel={() => (deleting = null)}
/>

<style>
	.search {
		position: relative;
		display: flex;
		align-items: center;
		color: var(--muted);
	}

	.search :global(svg) {
		position: absolute;
		left: 0.625rem;
		pointer-events: none;
	}

	.search .input {
		width: 20rem;
		height: 2.25rem;
		padding-left: 2rem;
	}

	.journal tbody + tbody {
		border-top: 2px solid var(--line);
	}

	.entry td {
		background: var(--sunken);
	}

	.entry-head {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 0.5rem;
	}

	.journal th.numeric {
		text-align: right;
	}

	.account {
		color: var(--fg);
		text-decoration: none;
	}

	.account:hover {
		text-decoration: underline;
		text-underline-offset: 3px;
	}

	.code {
		margin-right: 0.375rem;
		color: var(--muted);
		font-size: 12px;
		font-variant-numeric: tabular-nums;
	}

	.footnote {
		margin: 1rem 0 0;
		color: var(--muted);
		font-size: 13px;
	}
</style>
