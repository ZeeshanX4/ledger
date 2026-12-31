<script>
	/**
	 * The links across the top of the ledger's screens. Mappings shows how
	 * many sources still need an account.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';

	let { current, unmapped = 0 } = $props();

	const tabs = [
		{ key: 'accounts', label: 'Accounts' },
		{ key: 'mappings', label: 'Mappings' },
		{ key: 'journal', label: 'Journal' }
	];
</script>

<nav class="ledger-tabs" aria-label="Ledger">
	{#each tabs as tab (tab.key)}
		<a href={route(`${ledger.routes}${tab.key}`)} aria-current={current === tab.key ? 'page' : undefined}>
			{tab.label}
			{#if tab.key === 'mappings' && unmapped > 0}
				<span class="pill pill-warning">{unmapped}</span>
			{/if}
		</a>
	{/each}
</nav>

<style>
	.ledger-tabs {
		display: flex;
		gap: 1.5rem;
		margin-bottom: 1.25rem;
		border-bottom: 1px solid var(--line);
	}

	a {
		display: inline-flex;
		align-items: center;
		gap: 0.5rem;
		margin-bottom: -1px;
		padding: 0.5rem 0 0.75rem;
		border-bottom: 2px solid transparent;
		color: var(--muted);
		font-weight: 500;
		text-decoration: none;
	}

	a:hover {
		color: var(--fg);
	}

	a[aria-current='page'] {
		border-bottom-color: var(--fg);
		color: var(--fg);
	}
</style>
