<script>
	/**
	 * Writes or changes a hand-written journal entry: for what no document
	 * produces, such as opening balances, the owner's money in or out, and
	 * year-end adjustments. Leaving an amount fills the first empty line's
	 * other side with whatever keeps the entry balanced.
	 */
	import { accounts as accountsApi, journal } from '#ledger/api.js';
	import AccountDrawer from '#ledger/components/AccountDrawer.svelte';
	import Templates from '#ledger/components/Templates.svelte';
	import DatePicker from '#lib/ui/DatePicker.svelte';
	import Drawer from '#lib/ui/Drawer.svelte';
	import Icon from '#lib/ui/Icon.svelte';
	import SearchSelect from '#lib/ui/SearchSelect.svelte';
	import { isoDay } from '#lib/ui/dates.js';
	import { money } from '#lib/ui/format.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	/** entry: null when closed, {} to write one, or the entry to change. */
	let { entry, accountGroups, onclose, onsaved } = $props();

	const blankLine = () => ({ account_id: null, memo: '', debit: '', credit: '' });

	let form = $state({ entry_date: '', description: '', reference: '', lines: [] });
	let errors = $state({});
	let saving = $state(false);
	let extraGroups = $state([]);

	let editing = $derived(entry?.id ? entry : null);

	$effect.pre(() => {
		if (entry) {
			form = {
				entry_date: entry.entry_date ?? isoDay(new Date()),
				description: entry.description ?? '',
				reference: entry.reference ?? '',
				lines: entry.lines?.length
					? entry.lines.map((line) => ({
							account_id: line.account_id,
							memo: line.memo ?? '',
							debit: Number(line.debit) > 0 ? line.debit : '',
							credit: Number(line.credit) > 0 ? line.credit : ''
						}))
					: [blankLine(), blankLine()]
			};
			errors = {};
		}
	});

	let groups = $derived(
		[...accountGroups, ...extraGroups].map((group) => ({
			label: group.label,
			options: group.options.map((option) => ({ value: option.id, label: option.name, hint: option.code }))
		}))
	);

	const amount = (value) => Math.round((Number(value) || 0) * 100) / 100;

	let totals = $derived.by(() => {
		const debits = form.lines.reduce((sum, line) => sum + amount(line.debit), 0);
		const credits = form.lines.reduce((sum, line) => sum + amount(line.credit), 0);

		return { debits, credits, difference: Math.round((debits - credits) * 100) / 100 };
	});

	/** On leaving an amount: clear the line's other side, and offer the shortfall to the first empty line. */
	function filled(index, side) {
		const opposite = side === 'debit' ? 'credit' : 'debit';

		if (amount(form.lines[index][side]) <= 0) {
			return;
		}

		form.lines[index][opposite] = '';

		const shortfall = side === 'debit' ? totals.difference : -totals.difference;

		if (shortfall < 0.005) {
			return;
		}

		const order = [...form.lines.keys()].filter((other) => other > index).concat([...form.lines.keys()].filter((other) => other < index));
		const target = order.find((other) => amount(form.lines[other].debit) === 0 && amount(form.lines[other].credit) === 0);

		if (target !== undefined) {
			form.lines[target][opposite] = shortfall.toFixed(2);
		}
	}

	/** The form as a template keeps it: everything but the date. */
	function templatePayload() {
		return {
			description: form.description,
			reference: form.reference,
			lines: form.lines.map((line) => ({ account_id: line.account_id, memo: line.memo, debit: line.debit || null, credit: line.credit || null }))
		};
	}

	/** Fills the form from a template, keeping today's date. */
	function useTemplate(payload) {
		form.description = payload.description ?? '';
		form.reference = payload.reference ?? '';

		const lines = (payload.lines ?? []).map((line) => ({
			account_id: line.account_id ?? null,
			memo: line.memo ?? '',
			debit: line.debit ?? '',
			credit: line.credit ?? ''
		}));

		form.lines = lines.length >= 2 ? lines : [...lines, ...Array.from({ length: 2 - lines.length }, blankLine)];
	}

	function lineError(index) {
		return errors[`lines.${index}.account_id`]?.[0] ?? errors[`lines.${index}.debit`]?.[0] ?? errors[`lines.${index}.credit`]?.[0] ?? null;
	}

	/* Adding an account from a line's picker, without leaving the entry. */
	let newAccount = $state(null);
	let newAccountFor = $state(null);
	let chart = $state(null);

	async function startNewAccount(index) {
		try {
			chart = await accountsApi.chart();
			newAccountFor = index;
			newAccount = {};
		} catch (failure) {
			toasts.problem(failure.message);
		}
	}

	function accountAdded(saved) {
		if (!saved.is_group) {
			extraGroups = [...extraGroups, { label: 'Just added', options: [{ id: saved.id, code: saved.code, name: saved.name }] }];
			form.lines[newAccountFor].account_id = saved.id;
		}

		newAccount = null;
	}

	async function save(event) {
		event.preventDefault();
		saving = true;
		errors = {};

		const input = {
			entry_date: form.entry_date,
			description: form.description,
			reference: form.reference.trim() || null,
			lines: form.lines.map((line) => ({
				account_id: line.account_id,
				memo: line.memo.trim() || null,
				debit: amount(line.debit) > 0 ? amount(line.debit) : null,
				credit: amount(line.credit) > 0 ? amount(line.credit) : null
			}))
		};

		try {
			editing ? await journal.update(editing.id, input) : await journal.create(input);
			toasts.success(editing ? 'Entry updated' : 'Entry posted');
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

<Drawer
	open={entry !== null}
	title={editing ? 'Edit journal entry' : 'New journal entry'}
	description="For what no document produces: opening balances, money in or out of the business, depreciation, year-end adjustments."
	onclose={() => !saving && newAccount === null && onclose()}
>
	<form id="journal-form" class="form-stack" onsubmit={save} novalidate>
		<div class="template-bar">
			<Templates kind="journal" current={templatePayload} onuse={useTemplate} />
		</div>
		<div class="heading-fields">
			<div class="field">
				<label class="label" for="journal-date">Date</label>
				<DatePicker id="journal-date" bind:value={form.entry_date} invalid={Boolean(errors.entry_date)} />
				{#if errors.entry_date}<p class="field-error">{errors.entry_date[0]}</p>{/if}
			</div>
			<div class="field">
				<label class="label" for="journal-reference">Reference</label>
				<input id="journal-reference" class="input" autocomplete="off" bind:value={form.reference} />
			</div>
		</div>
		<div class="field">
			<label class="label" for="journal-description">Description</label>
			<input id="journal-description" class="input" autocomplete="off" placeholder="Opening balances" bind:value={form.description} aria-invalid={errors.description ? 'true' : undefined} />
			{#if errors.description}<p class="field-error">{errors.description[0]}</p>{/if}
		</div>

		<div class="lines">
			{#each form.lines as line, index (index)}
				<div class="line">
					<div class="line-top">
						<div class="line-account">
							<SearchSelect
								id="journal-line-{index}"
								{groups}
								bind:value={line.account_id}
								placeholder="Choose an account"
								invalid={Boolean(errors[`lines.${index}.account_id`])}
								actionLabel="New account…"
								onaction={() => startNewAccount(index)}
							/>
						</div>
						{#if form.lines.length > 2}
							<button type="button" class="icon-btn" aria-label="Remove line {index + 1}" onclick={() => form.lines.splice(index, 1)}><Icon name="x" size={16} /></button>
						{/if}
					</div>
					<div class="line-bottom">
						<input class="input" autocomplete="off" placeholder="Note" aria-label="Note for line {index + 1}" bind:value={line.memo} />
						<input class="input money" inputmode="decimal" autocomplete="off" placeholder="In" aria-label="In for line {index + 1}" bind:value={line.debit} onblur={() => filled(index, 'debit')} />
						<input class="input money" inputmode="decimal" autocomplete="off" placeholder="Out" aria-label="Out for line {index + 1}" bind:value={line.credit} onblur={() => filled(index, 'credit')} />
					</div>
					{#if lineError(index)}<p class="field-error">{lineError(index)}</p>{/if}
				</div>
			{/each}

			<div class="totals">
				<button type="button" class="btn btn-secondary btn-sm" onclick={() => form.lines.push(blankLine())}>
					<Icon name="plus" size={14} />
					Add a line
				</button>
				<span class="figures">In {money(totals.debits)}, out {money(totals.credits)}</span>
			</div>
		</div>

		{#if errors.lines}
			<p class="field-error">{errors.lines[0]}</p>
		{:else if totals.difference === 0 && totals.debits > 0}
			<p class="balanced">Balances.</p>
		{:else if totals.debits > 0 || totals.credits > 0}
			<p class="field-error">Out by {money(Math.abs(totals.difference))}. It has to balance before it can be posted.</p>
		{/if}
	</form>

	{#snippet footer()}
		<button type="button" class="btn btn-secondary" onclick={onclose} disabled={saving}>Cancel</button>
		<button type="submit" form="journal-form" class="btn btn-primary" disabled={saving}>
			{#if saving}<span class="spinner"></span>{/if}
			{editing ? 'Save entry' : 'Post entry'}
		</button>
	{/snippet}
</Drawer>

{#if chart}
	<AccountDrawer account={newAccount} chart={chart.data} types={chart.types} onclose={() => (newAccount = null)} onsaved={accountAdded} ondelete={() => {}} />
{/if}

<style>
	.template-bar {
		display: flex;
		justify-content: flex-end;
		margin-bottom: -0.5rem;
	}

	.heading-fields {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 1rem;
	}

	.lines {
		display: flex;
		flex-direction: column;
		gap: 0.75rem;
	}

	.line {
		display: flex;
		flex-direction: column;
		gap: 0.5rem;
		padding: 0.75rem;
		border: 1px solid var(--line);
		border-radius: var(--radius);
	}

	.line-top {
		display: flex;
		align-items: center;
		gap: 0.5rem;
	}

	.line-account {
		flex: 1;
		min-width: 0;
	}

	.line-bottom {
		display: grid;
		grid-template-columns: 1fr 6.5rem 6.5rem;
		gap: 0.5rem;
	}

	.line .field-error {
		margin: 0;
	}

	.money {
		text-align: right;
		font-variant-numeric: tabular-nums;
	}

	.totals {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 1rem;
	}

	.figures {
		font-weight: 600;
		font-variant-numeric: tabular-nums;
	}

	.balanced {
		margin: 0;
		color: var(--success);
	}
</style>
