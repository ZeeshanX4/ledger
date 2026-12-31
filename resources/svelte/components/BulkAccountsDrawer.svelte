<script>
	/**
	 * Changes several accounts at once: where they sit, whether they are in
	 * use, and whether money can be paid from them. Anything left on "Keep"
	 * stays as it is.
	 */
	import { accounts as accountsApi } from '#ledger/api.js';
	import Drawer from '#lib/ui/Drawer.svelte';
	import SearchSelect from '#lib/ui/SearchSelect.svelte';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	/** picked: the accounts to change, or null when closed. */
	let { picked, chart, onclose, onsaved } = $props();

	let parent = $state('');
	let parentId = $state(null);
	let active = $state('');
	let payment = $state('');
	let errors = $state({});
	let saving = $state(false);

	$effect.pre(() => {
		if (picked) {
			parent = '';
			parentId = null;
			active = '';
			payment = '';
			errors = {};
		}
	});

	/** One kind across the picked accounts, which a new parent needs. */
	let kind = $derived(picked && new Set(picked.map((account) => account.type)).size === 1 ? picked[0].type : null);

	let parentGroups = $derived.by(() => {
		if (!picked || kind === null) {
			return [];
		}

		const ids = new Set(picked.map((account) => account.id));

		return [
			{
				label: 'Accounts of the same kind',
				options: chart.filter((other) => other.type === kind && !ids.has(other.id)).map((other) => ({ value: other.id, label: other.name, hint: other.code }))
			}
		];
	});

	async function save(event) {
		event.preventDefault();
		saving = true;
		errors = {};

		try {
			const result = await accountsApi.bulk({
				account_ids: picked.map((account) => account.id),
				parent: parent === 'under' ? (parentId === null ? '' : String(parentId)) : parent,
				active,
				payment
			});
			toasts.success(`${result.updated} ${result.updated === 1 ? 'account' : 'accounts'} updated`);
			await onsaved();
		} catch (failure) {
			errors = failure.errors ?? {};

			if (Object.keys(errors).length === 0) {
				toasts.problem(failure.message);
			}
		} finally {
			saving = false;
		}
	}
</script>

<Drawer open={picked !== null} title={`Edit ${picked?.length ?? 0} ${picked?.length === 1 ? 'account' : 'accounts'}`} onclose={() => !saving && onclose()}>
	<form id="bulk-form" class="form-stack" onsubmit={save} novalidate>
		{#if errors.account_ids}<p class="field-error">{errors.account_ids[0]}</p>{/if}

		<div class="field">
			<label class="label" for="bulk-parent">Sits under</label>
			<select id="bulk-parent" class="input" bind:value={parent}>
				<option value="">Keep as it is</option>
				<option value="top">Top level</option>
				<option value="under" disabled={kind === null}>Another account…</option>
			</select>
			{#if parent === 'under'}
				<SearchSelect id="bulk-parent-account" groups={parentGroups} bind:value={parentId} placeholder="Choose an account" invalid={Boolean(errors.parent)} />
			{/if}
			{#if errors.parent}
				<p class="field-error">{errors.parent[0]}</p>
			{:else if kind === null}
				<p class="hint">These are more than one kind of account, so they can only go to the top level together.</p>
			{/if}
		</div>

		<div class="field">
			<span class="label">In use</span>
			<div class="segmented" role="group" aria-label="In use">
				<button type="button" aria-pressed={active === ''} onclick={() => (active = '')}>Keep</button>
				<button type="button" aria-pressed={active === 'on'} onclick={() => (active = 'on')}>On</button>
				<button type="button" aria-pressed={active === 'off'} onclick={() => (active = 'off')}>Off</button>
			</div>
		</div>

		<div class="field">
			<span class="label">Money can be paid from them</span>
			<div class="segmented" role="group" aria-label="Money can be paid from them">
				<button type="button" aria-pressed={payment === ''} onclick={() => (payment = '')}>Keep</button>
				<button type="button" aria-pressed={payment === 'on'} onclick={() => (payment = 'on')}>Yes</button>
				<button type="button" aria-pressed={payment === 'off'} onclick={() => (payment = 'off')}>No</button>
			</div>
			{#if errors.payment}<p class="field-error">{errors.payment[0]}</p>{/if}
		</div>
	</form>

	{#snippet footer()}
		<button type="button" class="btn btn-secondary" onclick={onclose} disabled={saving}>Cancel</button>
		<button type="submit" form="bulk-form" class="btn btn-primary" disabled={saving}>
			{#if saving}<span class="spinner"></span>{/if}
			Update accounts
		</button>
	{/snippet}
</Drawer>
