<script>
	/**
	 * Where each thing the app posts lands in the chart. The app's documents
	 * know nothing about accounts and the ledger knows nothing about them;
	 * these choices are the translation, kept here so a new bank account or
	 * card provider never needs a code change.
	 */
	import { invalidateAll } from '$app/navigation';
	import { mappings as mappingsApi } from '#ledger/api.js';
	import LedgerTabs from '#ledger/components/LedgerTabs.svelte';
	import SearchSelect from '#lib/ui/SearchSelect.svelte';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	let { data } = $props();

	let screen = $derived(data.screen);
	let chosen = $state({});
	let errors = $state({});
	let saving = $state(false);

	/* Starts from what is saved, and again after each save. */
	$effect.pre(() => {
		chosen = Object.fromEntries(
			screen.groups.flatMap((group) => group.sources.map((source) => [source.key, { debit: source.debit_account_id, credit: source.credit_account_id }]))
		);
	});

	/** The accounts a side can use, grouped by kind. */
	function optionsFor(allowed) {
		return data.types
			.filter((type) => allowed.includes(type.value))
			.map((type) => ({
				label: type.label,
				options: screen.accounts.filter((account) => account.type === type.value).map((account) => ({ value: account.id, label: account.name, hint: account.code }))
			}))
			.filter((group) => group.options.length > 0);
	}

	let incomplete = $derived(
		screen.groups.flatMap((group) => group.sources).filter((source) => (source.debit !== null && !chosen[source.key]?.debit) || (source.credit !== null && !chosen[source.key]?.credit)).length
	);

	async function save(event) {
		event.preventDefault();
		saving = true;
		errors = {};

		try {
			await mappingsApi.save(chosen);
			toasts.success('Mappings saved');
			await invalidateAll();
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

<svelte:head>
	<title>Account mappings</title>
</svelte:head>

<header class="page-header">
	<div>
		<h1 class="page-title">Account mappings</h1>
		<p class="page-description">Where each sale, payment and charge lands in the chart.</p>
	</div>
</header>

<LedgerTabs current="mappings" unmapped={screen.unmapped.length} />

<form class="mappings" onsubmit={save} novalidate>
	{#each screen.groups as group (group.label)}
		<section class="card">
			<h2 class="group-title">{group.label}</h2>
			{#each group.sources as source (source.key)}
				<div class={['source', { unset: screen.unmapped.includes(source.key) }]}>
					<div>
						<p class="source-name">
							{source.label}
							{#if screen.unmapped.includes(source.key)}<span class="pill pill-warning">Not set</span>{/if}
						</p>
						{#if source.hint}<p class="hint">{source.hint}</p>{/if}
					</div>
					{#each ['debit', 'credit'] as side (side)}
						{#if source[side] === null}
							<div></div>
						{:else}
							<div class="field">
								<label class="label" for="map-{source.key}-{side}">{source[side]}</label>
								<SearchSelect
									id="map-{source.key}-{side}"
									groups={optionsFor(source[`${side}_types`])}
									bind:value={chosen[source.key][side]}
									placeholder="Choose an account"
									clearable
									invalid={Boolean(errors[`mappings.${source.key}.${side}`])}
								/>
								{#if errors[`mappings.${source.key}.${side}`]}<p class="field-error">{errors[`mappings.${source.key}.${side}`][0]}</p>{/if}
							</div>
						{/if}
					{/each}
				</div>
			{/each}
		</section>
	{/each}

	<div class="save-bar">
		<button type="submit" class="btn btn-primary" disabled={saving}>
			{#if saving}<span class="spinner"></span>{/if}
			Save mappings
		</button>
		<span class="hint">{incomplete > 0 ? `${incomplete} still without an account.` : 'Everything is pointed somewhere.'}</span>
	</div>
</form>

<style>
	.mappings {
		display: flex;
		flex-direction: column;
		gap: 1.25rem;
	}

	.group-title {
		margin: 0;
		padding: 0.875rem 1rem;
		border-bottom: 1px solid var(--line);
		font-size: 14px;
		font-weight: 600;
	}

	.source {
		display: grid;
		grid-template-columns: repeat(3, minmax(0, 1fr));
		gap: 1rem;
		align-items: start;
		padding: 0.875rem 1rem;
	}

	.source + .source {
		border-top: 1px solid var(--line);
	}

	.unset {
		background: var(--warning-soft);
	}

	.source p {
		margin: 0;
	}

	.source-name {
		display: flex;
		align-items: center;
		gap: 0.5rem;
		font-weight: 500;
	}

	.save-bar {
		position: sticky;
		bottom: 0;
		display: flex;
		align-items: center;
		gap: 1rem;
		padding: 1rem 0;
		border-top: 1px solid var(--line);
		background: var(--canvas);
	}

	@media (max-width: 800px) {
		.source {
			grid-template-columns: 1fr;
		}
	}
</style>
