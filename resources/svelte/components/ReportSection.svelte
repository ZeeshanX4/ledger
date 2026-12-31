<script>
	/**
	 * One section of a financial statement: top-level accounts with the
	 * accounts under them indented, each linked to its statement for the
	 * same period, and a total row. columns names the money figures each
	 * row carries, such as balance, or opening, closing and movement.
	 */
	import { route } from '#routes';
	import { ledger } from '#ledger/config.js';
	import SortHeader from '#lib/ui/SortHeader.svelte';
	import { money } from '#lib/ui/format.js';
	import { Sorting } from '#lib/ui/sorting.svelte.js';

	/**
	 * tree: [{ id, code, name, ...figures, children }]; a row without an id is not an account and has no link.
	 * columns: [{ key, label, signed? }]; a signed column shows + and - and colours them.
	 * total: { [key]: string } for the footer.
	 */
	let { title, tree, columns, total = null, totalLabel = 'Total', empty = 'Nothing here.', period } = $props();

	const sorting = new Sorting(
		{
			code: (row) => row.code,
			name: (row) => row.name.toLowerCase(),
			...Object.fromEntries(columns.map((column) => [column.key, (row) => Number(row[column.key])]))
		},
		'code',
		'asc'
	);

	let rows = $derived(sorting.apply(tree).flatMap((node) => [{ ...node, depth: 0 }, ...sorting.apply(node.children ?? []).map((child) => ({ ...child, depth: 1 }))]));

	const statementOf = (row) => `${route(`${ledger.routes}statement`, { account: row.id })}?${new URLSearchParams(period)}`;

	function signed(value) {
		const amount = Number(value);

		if (Math.abs(amount) < 0.005) {
			return '—';
		}

		return `${amount > 0 ? '+' : '−'}${money(Math.abs(amount))}`;
	}

	const tone = (value) => (Math.abs(Number(value)) < 0.005 ? 'cell-soft' : Number(value) > 0 ? 'up' : 'down');
</script>

<section class="card report-section">
	<h2 class="section-title">{title}</h2>

	{#if tree.length === 0}
		<p class="nothing">{empty}</p>
	{:else}
		<div class="table-wrap">
			<table class="table">
				<thead>
					<tr>
						<SortHeader {sorting} key="code">Code</SortHeader>
						<SortHeader {sorting} key="name">Account</SortHeader>
						{#each columns as column (column.key)}
							<SortHeader {sorting} key={column.key} numeric>{column.label}</SortHeader>
						{/each}
					</tr>
				</thead>
				<tbody>
					{#each rows as row (row.id ?? row.name)}
						<tr class={{ child: row.depth > 0 }}>
							<td class="cell-soft code">{row.code}</td>
							<td class="cell-wrap">
								{#if row.id}
									<a class={['link-button', { 'cell-strong': row.depth === 0 && (row.children ?? []).length > 0 }]} href={statementOf(row)}>{row.name}</a>
								{:else}
									{row.name}
								{/if}
							</td>
							{#each columns as column (column.key)}
								{#if column.signed}
									<td class="cell-num {tone(row[column.key])}">{signed(row[column.key])}</td>
								{:else}
									<td class="cell-num">{money(row[column.key])}</td>
								{/if}
							{/each}
						</tr>
					{/each}
				</tbody>
				{#if total}
					<tfoot>
						<tr>
							<td colspan="2" class="cell-strong">{totalLabel}</td>
							{#each columns as column (column.key)}
								{#if column.signed}
									<td class="cell-num cell-strong {tone(total[column.key])}">{signed(total[column.key])}</td>
								{:else}
									<td class="cell-num cell-strong">{money(total[column.key])}</td>
								{/if}
							{/each}
						</tr>
					</tfoot>
				{/if}
			</table>
		</div>
	{/if}
</section>

<style>
	.report-section {
		overflow: hidden;
	}

	.section-title {
		margin: 0;
		padding: 1rem 1.25rem;
		border-bottom: 1px solid var(--line);
		font-size: 0.9375rem;
		font-weight: 600;
	}

	.nothing {
		margin: 0;
		padding: 1.5rem 1.25rem;
		color: var(--muted);
		font-size: 0.875rem;
	}

	.code {
		width: 4.5rem;
		font-variant-numeric: tabular-nums;
	}

	.child td:nth-child(2) {
		padding-left: 2rem;
	}

	.up {
		color: var(--success);
	}

	.down {
		color: var(--danger);
	}

	tfoot td {
		border-top: 1px solid var(--line);
	}
</style>
