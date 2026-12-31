<script>
	/**
	 * Moves an account's hand-written journal lines to another account of
	 * the same kind, for splitting an account that turned out to be
	 * several. Lines a document posted stay, since the document decides
	 * where they land.
	 */
	import { accounts as accountsApi } from '#ledger/api.js';
	import Drawer from '#lib/ui/Drawer.svelte';
	import SearchSelect from '#lib/ui/SearchSelect.svelte';
	import { money } from '#lib/ui/format.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	/** account: the one to move from, or null when closed. */
	let { account, chart, onclose, onmoved } = $props();

	let activity = $state(null);
	let destination = $state(null);
	let error = $state(null);
	let moving = $state(false);

	$effect.pre(() => {
		if (account) {
			activity = null;
			destination = null;
			error = null;
			load(account.id);
		}
	});

	async function load(id) {
		try {
			activity = await accountsApi.activity(id);
		} catch (failure) {
			toasts.problem(failure.message);
		}
	}

	let destinations = $derived(
		account
			? [
					{
						label: 'Accounts of the same kind',
						options: chart
							.filter((other) => other.type === account.type && !other.is_group && other.id !== account.id)
							.map((other) => ({ value: other.id, label: other.name, hint: other.code }))
					}
				]
			: []
	);

	async function move(event) {
		event.preventDefault();
		moving = true;
		error = null;

		try {
			const result = await accountsApi.move(account.id, destination);
			toasts.success(`${result.moved} ${result.moved === 1 ? 'line' : 'lines'} moved`);
			await onmoved();
		} catch (failure) {
			error = failure.errors?.destination_id?.[0] ?? failure.message;
		} finally {
			moving = false;
		}
	}
</script>

<Drawer open={account !== null} title={`Move entries from ${account?.name ?? ''}`} onclose={() => !moving && onclose()}>
	{#if activity === null}
		<p class="hint">Counting what is on this account…</p>
	{:else}
		<form id="move-form" class="form-stack" onsubmit={move} novalidate>
			<div class="summary">
				<div>
					<p class="label">Typed by hand, can move</p>
					<p class="figure">{activity.movable.lines} {activity.movable.lines === 1 ? 'line' : 'lines'}</p>
					<p class="hint">In {money(activity.movable.debits)}, out {money(activity.movable.credits)}, balance {money(activity.movable.balance)}</p>
				</div>
				<div>
					<p class="label">From documents, stay here</p>
					<p class="figure">{activity.staying.lines} {activity.staying.lines === 1 ? 'line' : 'lines'}</p>
					<p class="hint">Change these through the expense, payment or sale they came from.</p>
				</div>
			</div>

			{#if activity.movable.lines > 0}
				<div class="field">
					<label class="label" for="move-destination">Move them to</label>
					<SearchSelect id="move-destination" groups={destinations} bind:value={destination} placeholder="Choose an account" invalid={Boolean(error)} />
					{#if error}<p class="field-error">{error}</p>{:else}<p class="hint">Each line keeps its date, amount and memo.</p>{/if}
				</div>
			{:else}
				<p class="hint">Nothing typed by hand sits on this account, so there is nothing to move.</p>
			{/if}
		</form>
	{/if}

	{#snippet footer()}
		<button type="button" class="btn btn-secondary" onclick={onclose} disabled={moving}>Cancel</button>
		<button type="submit" form="move-form" class="btn btn-primary" disabled={moving || !activity || activity.movable.lines === 0 || destination === null}>
			{#if moving}<span class="spinner"></span>{/if}
			Move entries
		</button>
	{/snippet}
</Drawer>

<style>
	.summary {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 1rem;
	}

	.summary > div {
		padding: 0.875rem 1rem;
		border: 1px solid var(--line);
		border-radius: var(--radius);
	}

	.summary p {
		margin: 0;
	}

	.figure {
		margin: 0.25rem 0;
		font-size: 1.25rem;
		font-weight: 600;
		font-variant-numeric: tabular-nums;
	}
</style>
