<script>
	/**
	 * The chart of accounts as one tree under the five kinds, with each
	 * account's balance (a heading's is everything under it). A search keeps
	 * a match's parents on screen, so a found account is shown where it sits.
	 */
	import { invalidateAll } from '$app/navigation';
	import { route } from '#routes';
	import { accounts as accountsApi } from '#ledger/api.js';
	import { ledger } from '#ledger/config.js';
	import AccountDrawer from '#ledger/components/AccountDrawer.svelte';
	import BulkAccountsDrawer from '#ledger/components/BulkAccountsDrawer.svelte';
	import LedgerTabs from '#ledger/components/LedgerTabs.svelte';
	import MoveLinesDrawer from '#ledger/components/MoveLinesDrawer.svelte';
	import ConfirmDialog from '#lib/ui/ConfirmDialog.svelte';
	import Icon from '#lib/ui/Icon.svelte';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	let { data } = $props();

	let chart = $derived(data.chart.data);
	let search = $state('');
	let showInactive = $state(false);

	/* Siblings sort among themselves, so the tree keeps its shape whatever the order. */
	const sorting = new Sorting(
		{
			code: (account) => account.code,
			name: (account) => account.name.toLowerCase(),
			balance: (account) => Number(account.balance)
		},
		'code'
	);

	let childrenOf = $derived.by(() => {
		const ids = new Set(chart.map((account) => account.id));
		const map = new Map();

		for (const account of chart) {
			const parent = account.parent_id !== null && ids.has(account.parent_id) ? account.parent_id : `top-${account.type}`;
			map.set(parent, [...(map.get(parent) ?? []), account]);
		}

		return map;
	});

	/** Whether an account shows: it matches, or something under it does. */
	let shown = $derived.by(() => {
		const term = search.trim().toLowerCase();
		const visible = new Set();

		const visit = (account) => {
			const children = childrenOf.get(account.id) ?? [];
			const childShown = children.map(visit).some(Boolean);
			const matches = (term === '' || `${account.code} ${account.name}`.toLowerCase().includes(term)) && (showInactive || account.active);

			if (matches || childShown) {
				visible.add(account.id);
			}

			return matches || childShown;
		};

		for (const type of data.chart.types) {
			(childrenOf.get(`top-${type.value}`) ?? []).forEach(visit);
		}

		return visible;
	});

	/** Each kind with its accounts flattened in tree order, each with its depth. */
	let sections = $derived(
		data.chart.types.map((type) => {
			const rows = [];

			const walk = (accounts, depth) => {
				for (const account of sorting.apply(accounts.filter((candidate) => shown.has(candidate.id)))) {
					rows.push({ account, depth });
					walk(childrenOf.get(account.id) ?? [], depth + 1);
				}
			};

			walk(childrenOf.get(`top-${type.value}`) ?? [], 0);

			return { type, rows };
		})
	);

	let searching = $derived(search.trim() !== '');
	let anything = $derived(sections.some((section) => section.rows.length > 0));
	let shownIds = $derived(sections.flatMap((section) => section.rows.map((row) => row.account.id)));

	/* Picking several to change together. */
	let selected = $state([]);
	let pickedAccounts = $derived(chart.filter((account) => selected.includes(account.id)));
	let allShownSelected = $derived(shownIds.length > 0 && shownIds.every((id) => selected.includes(id)));
	let pickedKind = $derived(new Set(pickedAccounts.map((account) => account.type)).size === 1 ? pickedAccounts[0].type : null);

	function toggleSelected(id) {
		selected = selected.includes(id) ? selected.filter((other) => other !== id) : [...selected, id];
	}

	function toggleAllShown() {
		selected = allShownSelected ? selected.filter((id) => !shownIds.includes(id)) : [...new Set([...selected, ...shownIds])];
	}

	let editing = $state(null);
	let moving = $state(null);
	let bulk = $state(null);
	let deleting = $state(null);
	let removing = $state(false);
	let toggling = $state({});

	async function refresh() {
		await invalidateAll();
	}

	async function toggle(account) {
		toggling = { ...toggling, [account.id]: true };

		try {
			const saved = await accountsApi.toggle(account.id);
			toasts.success(saved.active ? `${saved.name} switched on` : `${saved.name} switched off`);
			await refresh();
		} catch (failure) {
			toasts.problem(failure.message);
		} finally {
			toggling = { ...toggling, [account.id]: false };
		}
	}

	async function remove() {
		removing = true;

		try {
			await accountsApi.remove(deleting.id);
			toasts.success(`${deleting.name} deleted`);
			selected = selected.filter((id) => id !== deleting.id);
			deleting = null;
			editing = null;
			await refresh();
		} catch (failure) {
			toasts.problem(failure.message);
			deleting = null;
		} finally {
			removing = false;
		}
	}

	function kindLabel(type) {
		return data.chart.types.find((option) => option.value === type)?.label.toLowerCase() ?? '';
	}
</script>

<svelte:head>
	<title>Chart of accounts</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Chart of accounts</h1>
		<p class="page-description">Every account money can sit in, land in or be spent on.</p>
	</div>
	<button type="button" class="btn btn-primary" onclick={() => (editing = {})}>
		<Icon name="plus" size={16} />
		New account
	</button>
</header>

<LedgerTabs current="accounts" unmapped={data.chart.unmapped} />

{#if data.chart.unmapped > 0}
	<div class="notice">
		<Icon name="alert" size={16} />
		<p>
			<strong>{data.chart.unmapped} {data.chart.unmapped === 1 ? 'source still needs' : 'sources still need'} an account.</strong>
			Anything unmapped refuses to save until it is pointed somewhere.
			<a href={route(`${ledger.routes}mappings`)}>Set them now</a>
		</p>
	</div>
{/if}

<section class="card">
	<div class="list-toolbar">
		<div class="toolbar-start">
			<div class="search">
				<Icon name="search" size={16} />
				<input class="input" type="search" placeholder="Account name or code" aria-label="Search the chart of accounts" bind:value={search} />
			</div>
			<label class="inactive">
				<input class="switch" type="checkbox" bind:checked={showInactive} />
				Show switched-off accounts
			</label>
		</div>

		{#if pickedAccounts.length > 0}
			<div class="picked">
				<span>
					<strong>{pickedAccounts.length} selected</strong>
					<span class="hint">{pickedKind ? `All ${kindLabel(pickedKind)}` : 'More than one kind'}</span>
				</span>
				<button type="button" class="btn btn-ghost btn-sm" onclick={() => (selected = [])}>Clear</button>
				<button type="button" class="btn btn-secondary btn-sm" onclick={() => (bulk = pickedAccounts)}>Edit selected</button>
			</div>
		{/if}
	</div>

	<div class="table-wrap">
		<table class="table chart">
			<thead>
				<tr>
					<th class="pick">
						<input type="checkbox" aria-label="Select every account on screen" checked={allShownSelected} onchange={toggleAllShown} />
					</th>
					<SortHeader {sorting} key="code">Code</SortHeader>
					<SortHeader {sorting} key="name">Account</SortHeader>
					<SortHeader {sorting} key="balance" numeric>Balance</SortHeader>
					<th><span class="visually-hidden">Actions</span></th>
				</tr>
			</thead>
			<tbody>
				{#each sections as section (section.type.value)}
					{#if section.rows.length > 0 || !searching}
						<tr class="kind">
							<th colspan="5" scope="rowgroup">{section.type.label}</th>
						</tr>
						{#each section.rows as row (row.account.id)}
							{@render accountRow(row.account, row.depth)}
						{:else}
							<tr>
								<td colspan="5" class="cell-soft nothing">Nothing here yet.</td>
							</tr>
						{/each}
					{/if}
				{/each}
			</tbody>
		</table>

		{#if !anything}
			<div class="empty-state">
				<p class="empty-title">No account matches “{search.trim()}”</p>
				<p>Try part of the name or the code.</p>
			</div>
		{/if}
	</div>
</section>

{#snippet accountRow(account, depth)}
	<tr class={{ group: account.is_group, off: !account.active }}>
		<td class="pick">
			<input type="checkbox" aria-label="Select {account.name}" checked={selected.includes(account.id)} onchange={() => toggleSelected(account.id)} />
		</td>
		<td class="code">{account.code}</td>
		<td>
			<div class="account" style:padding-left="{depth * 1.5}rem">
				{#if account.is_group}
					<span class="cell-strong">{account.name}</span>
				{:else}
					<a class="link-button" href={route(`${ledger.routes}statement`, { account: account.id })}>{account.name}</a>
				{/if}
				{#if account.is_payment_account}
					<span class="pill pill-muted">{account.is_card ? 'Card' : 'Cash'}</span>
				{/if}
				{#if account.is_group}
					<span class="tag">Non-posting</span>
				{/if}
				{#if !account.active}
					<span class="tag">Off</span>
				{/if}
				{#if account.mapped > 0}
					<span class="pill pill-accent" title="{account.mapped} {account.mapped === 1 ? 'source lands' : 'sources land'} here">← {account.mapped}</span>
				{/if}
			</div>
		</td>
		<td class="cell-num">
			{#if Number(account.balance) !== 0}{money(account.balance)}{:else}<span class="cell-soft">—</span>{/if}
		</td>
		<td class="cell-actions">
			<button type="button" class="icon-btn" aria-label="Edit {account.name}" title="Edit" onclick={() => (editing = account)}><Icon name="pencil" size={16} /></button>
			<button type="button" class="btn btn-ghost btn-sm" onclick={() => (moving = account)}>Move</button>
			<button type="button" class="btn btn-ghost btn-sm" disabled={toggling[account.id]} onclick={() => toggle(account)}>{account.active ? 'Off' : 'On'}</button>
			<button type="button" class="icon-btn" aria-label="Delete {account.name}" title="Delete" onclick={() => (deleting = account)}><Icon name="trash" size={16} /></button>
		</td>
	</tr>
{/snippet}

<AccountDrawer
	account={editing}
	{chart}
	types={data.chart.types}
	canSchedule={data.chart.can_schedule_direct_debits}
	onclose={() => (editing = null)}
	onsaved={async () => {
		editing = null;
		await refresh();
	}}
	ondelete={(account) => (deleting = account)}
/>

<MoveLinesDrawer
	account={moving}
	{chart}
	onclose={() => (moving = null)}
	onmoved={async () => {
		moving = null;
		await refresh();
	}}
/>

<BulkAccountsDrawer
	picked={bulk}
	{chart}
	onclose={() => (bulk = null)}
	onsaved={async () => {
		bulk = null;
		selected = [];
		await refresh();
	}}
/>

<ConfirmDialog
	open={deleting !== null}
	title={`Delete ${deleting?.name}?`}
	message="Only possible while nothing uses it: no entries, no accounts under it and no mapping. This cannot be undone."
	busy={removing}
	onconfirm={remove}
	oncancel={() => (deleting = null)}
/>

<style>
	.notice {
		display: flex;
		align-items: flex-start;
		gap: 0.625rem;
		margin-bottom: 1rem;
		padding: 0.75rem 1rem;
		border: 1px solid var(--warning);
		border-radius: var(--radius);
		background: var(--warning-soft);
		color: var(--fg);
	}

	.notice :global(svg) {
		flex: none;
		margin-top: 0.15rem;
		color: var(--warning);
	}

	.notice p {
		margin: 0;
	}

	.notice a {
		color: inherit;
		font-weight: 600;
	}

	.toolbar-start {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 0.75rem 1.25rem;
	}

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
		width: 18rem;
		height: 2.25rem;
		padding-left: 2rem;
	}

	.inactive {
		display: inline-flex;
		align-items: center;
		gap: 0.5rem;
		color: var(--muted);
		cursor: pointer;
	}

	.picked {
		display: flex;
		align-items: center;
		gap: 0.75rem;
	}

	.picked .hint {
		display: block;
		margin: 0;
	}

	.pick {
		width: 2.5rem;
	}

	.code {
		width: 6rem;
		color: var(--muted);
		font-variant-numeric: tabular-nums;
	}

	.account {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 0.5rem;
	}

	.kind th {
		padding-top: 1.25rem;
		background: var(--sunken);
		font-size: 13px;
		font-weight: 600;
		text-align: left;
	}

	.group td {
		background: color-mix(in srgb, var(--sunken) 50%, transparent);
	}

	.off td {
		opacity: 0.55;
	}

	.account a {
		text-decoration: none;
	}

	.account a:hover {
		text-decoration: underline;
	}

	.tag {
		color: var(--muted);
		font-size: 12px;
	}

	.nothing {
		padding: 1rem;
	}
</style>
