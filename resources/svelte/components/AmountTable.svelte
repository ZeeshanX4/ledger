<script>
	/**
	 * A short sortable list of names and amounts with a total, such as who
	 * is owed what or which accounts paid into the till. A row with an id
	 * is an account and links to its statement for the period.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';

	/** rows: [{ id?, name, amount }] */
	let { rows, nameLabel = 'Name', total, totalLabel = 'Total', empty = 'Nothing here.', period } = $props();

	const sorting = new Sorting({ name: (row) => row.name.toLowerCase(), amount: (row) => Number(row.amount) }, 'amount', 'desc');

	let sorted = $derived(sorting.apply(rows));

	const statementOf = (row) => `${route(`${ledger.routes}statement`, { account: row.id })}?${new URLSearchParams(period)}`;
</script>

{#if rows.length === 0}
	<p class="nothing">{empty}</p>
{:else}
	<div class="table-wrap">
		<table class="table">
			<thead>
				<tr>
					<SortHeader {sorting} key="name">{nameLabel}</SortHeader>
					<SortHeader {sorting} key="amount" numeric>Amount</SortHeader>
				</tr>
			</thead>
			<tbody>
				{#each sorted as row (row.id ?? row.name)}
					<tr>
						<td class="cell-wrap">
							{#if row.id}<a class="link-button" href={statementOf(row)}>{row.name}</a>{:else}{row.name}{/if}
						</td>
						<td class="cell-num">{money(row.amount)}</td>
					</tr>
				{/each}
			</tbody>
			<tfoot>
				<tr>
					<td class="cell-strong">{totalLabel}</td>
					<td class="cell-num cell-strong">{money(total)}</td>
				</tr>
			</tfoot>
		</table>
	</div>
{/if}

<style>
	.nothing {
		margin: 0;
		padding: 1rem 1.25rem;
		color: var(--muted);
		font-size: 0.875rem;
	}

	tfoot td {
		border-top: 1px solid var(--line);
	}
</style>
