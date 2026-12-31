<script>
	/**
	 * Adds or edits one account. A card (a liability money is paid from)
	 * also takes its statement and direct debit days, and can put its next
	 * debit on the host's calendar.
	 */
	import { accounts as accountsApi } from '#ledger/api.js';
	import Drawer from '#lib/ui/Drawer.svelte';
	import SearchSelect from '#lib/ui/SearchSelect.svelte';
	import { displayDay } from '#lib/ui/dates.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	/** account: null when closed, {} to add one, or the account to edit. */
	let { account, chart, types, canSchedule = false, onclose, onsaved, ondelete } = $props();

	let form = $state({});
	let errors = $state({});
	let saving = $state(false);
	let scheduling = $state(false);
	let scheduled = $state(null);

	let editing = $derived(account?.id ? account : null);

	/* Fills the form each time the drawer opens on something new. */
	$effect.pre(() => {
		if (account) {
			const type = account.type ?? types[0].value;

			form = {
				type,
				code: account.code ?? suggestionFor(type),
				name: account.name ?? '',
				parent_id: account.parent_id ?? null,
				description: account.description ?? '',
				is_group: account.is_group ?? false,
				is_payment_account: account.is_payment_account ?? false,
				active: account.active ?? true,
				statement_day: account.statement_day ?? '',
				debit_day: account.debit_day ?? '',
				debit_month_offset: account.debit_month_offset ?? 1,
				debit_working_days: account.debit_working_days ?? ''
			};
			errors = {};
			scheduled = null;
		}
	});

	function suggestionFor(type) {
		return types.find((option) => option.value === type)?.suggested_code ?? '';
	}

	let typeHint = $derived(types.find((option) => option.value === form.type)?.hint ?? '');

	/** A new account's code follows the kind until someone types their own. */
	function changeType(type) {
		if (!editing && (form.code === '' || form.code === suggestionFor(form.type))) {
			form.code = suggestionFor(type);
		}

		form.type = type;
		form.parent_id = null;
	}

	/** Everything under the account being edited, which it cannot sit beneath. */
	let beneath = $derived.by(() => {
		if (!editing) {
			return new Set();
		}

		const found = new Set([editing.id]);
		let grew = true;

		while (grew) {
			grew = false;

			for (const other of chart) {
				if (other.parent_id !== null && found.has(other.parent_id) && !found.has(other.id)) {
					found.add(other.id);
					grew = true;
				}
			}
		}

		return found;
	});

	let parentGroups = $derived([
		{
			label: types.find((option) => option.value === form.type)?.label ?? '',
			options: chart
				.filter((other) => other.type === form.type && !beneath.has(other.id))
				.map((other) => ({ value: other.id, label: other.name, hint: other.code }))
		}
	]);

	let isCard = $derived(!form.is_group && form.is_payment_account && form.type === 'liability');

	const blankToNull = (value) => (value === '' || value === null || value === undefined ? null : Number(value));

	async function save(event) {
		event.preventDefault();
		saving = true;
		errors = {};

		const input = {
			...form,
			is_payment_account: form.is_group ? false : form.is_payment_account,
			description: form.description.trim() || null,
			statement_day: isCard ? blankToNull(form.statement_day) : null,
			debit_day: isCard ? blankToNull(form.debit_day) : null,
			debit_month_offset: isCard ? blankToNull(form.debit_month_offset) : null,
			debit_working_days: isCard ? blankToNull(form.debit_working_days) : null
		};

		try {
			const saved = editing ? await accountsApi.update(editing.id, input) : await accountsApi.create(input);
			toasts.success(editing ? `${saved.name} updated` : `${saved.name} added`);
			await onsaved(saved);
		} catch (failure) {
			errors = failure.errors ?? {};

			if (Object.keys(errors).length === 0) {
				toasts.problem(failure.message);
			}
		} finally {
			saving = false;
		}
	}

	async function scheduleDirectDebit() {
		scheduling = true;

		try {
			const result = await accountsApi.scheduleDirectDebit(editing.id);
			scheduled = `Added to the calendar for ${displayDay(result.due_date)}`;
			toasts.success(scheduled);
		} catch (failure) {
			toasts.problem(failure.message);
		} finally {
			scheduling = false;
		}
	}
</script>

<Drawer open={account !== null} title={editing ? `Edit ${editing.name}` : 'New account'} onclose={() => !saving && onclose()}>
	<form id="account-form" class="form-stack" onsubmit={save} novalidate>
		<div class="field">
			<label class="label" for="account-type">Kind of account</label>
			<select id="account-type" class="input" value={form.type} onchange={(event) => changeType(event.currentTarget.value)}>
				{#each types as option (option.value)}
					<option value={option.value}>{option.label}</option>
				{/each}
			</select>
			{#if typeHint}<p class="hint">{typeHint}</p>{/if}
		</div>

		<div class="code-name">
			<div class="field">
				<label class="label" for="account-code">Code</label>
				<input id="account-code" class="input" autocomplete="off" bind:value={form.code} aria-invalid={errors.code ? 'true' : undefined} />
				{#if errors.code}<p class="field-error">{errors.code[0]}</p>{/if}
			</div>
			<div class="field">
				<label class="label" for="account-name">Name</label>
				<input id="account-name" class="input" autocomplete="off" placeholder="Business current account" bind:value={form.name} aria-invalid={errors.name ? 'true' : undefined} />
				{#if errors.name}<p class="field-error">{errors.name[0]}</p>{/if}
			</div>
		</div>

		<div class="field">
			<label class="label" for="account-parent">Sits under</label>
			<SearchSelect id="account-parent" groups={parentGroups} bind:value={form.parent_id} placeholder="Top level" clearable invalid={Boolean(errors.parent_id)} />
			{#if errors.parent_id}
				<p class="field-error">{errors.parent_id[0]}</p>
			{:else}
				<p class="hint">Grouping keeps the chart readable, and a report pointed at a heading picks up accounts added under it later.</p>
			{/if}
		</div>

		<div class="field">
			<label class="label" for="account-description">Description</label>
			<input id="account-description" class="input" autocomplete="off" placeholder="What lands here, in your own words" bind:value={form.description} />
		</div>

		<fieldset class="choices">
			<label class="choice">
				<input type="checkbox" bind:checked={form.is_group} />
				<span>
					<span class="choice-title">Non-posting</span>
					<span class="hint">Holds other accounts. Money is never recorded directly against it.</span>
				</span>
			</label>
			{#if !form.is_group}
				<label class="choice">
					<input type="checkbox" bind:checked={form.is_payment_account} />
					<span>
						<span class="choice-title">Money can be paid from here</span>
						<span class="hint">A bank account, a cash drawer or a credit card. These can be picked as where a payment came out of, and have a statement.</span>
					</span>
				</label>
			{/if}
			<label class="choice">
				<input type="checkbox" bind:checked={form.active} />
				<span>
					<span class="choice-title">In use</span>
					<span class="hint">Switch off to hide it from pickers while its history stays readable.</span>
				</span>
			</label>
		</fieldset>

		{#if isCard}
			<fieldset class="choices">
				<legend>Card payment terms</legend>
				<p class="hint">When the statement closes and when the direct debit is taken. Used to put the debit on the calendar; it posts nothing.</p>
				<div class="terms">
					<div class="field">
						<label class="label" for="account-statement-day">Statement day</label>
						<input id="account-statement-day" class="input" type="number" min="1" max="28" bind:value={form.statement_day} aria-invalid={errors.statement_day ? 'true' : undefined} />
						{#if errors.statement_day}<p class="field-error">{errors.statement_day[0]}</p>{/if}
					</div>
					<div class="field">
						<label class="label" for="account-debit-day">Debit day</label>
						<input id="account-debit-day" class="input" type="number" min="1" max="28" bind:value={form.debit_day} aria-invalid={errors.debit_day ? 'true' : undefined} />
						{#if errors.debit_day}<p class="field-error">{errors.debit_day[0]}</p>{/if}
					</div>
					<div class="field">
						<label class="label" for="account-debit-month">Debit month</label>
						<select id="account-debit-month" class="input" bind:value={form.debit_month_offset}>
							<option value={0}>Same month</option>
							<option value={1}>Next month</option>
							<option value={2}>In 2 months</option>
							<option value={3}>In 3 months</option>
						</select>
					</div>
					<div class="field">
						<label class="label" for="account-working-days">Plus working days</label>
						<input id="account-working-days" class="input" type="number" min="0" max="15" bind:value={form.debit_working_days} aria-invalid={errors.debit_working_days ? 'true' : undefined} />
						{#if errors.debit_working_days}<p class="field-error">{errors.debit_working_days[0]}</p>{/if}
					</div>
				</div>

				{#if editing?.next_direct_debit}
					<p class="next">Next direct debit: <strong>{displayDay(editing.next_direct_debit)}</strong></p>
				{/if}

				{#if editing && canSchedule}
					<div class="schedule">
						<button type="button" class="btn btn-secondary btn-sm" onclick={scheduleDirectDebit} disabled={scheduling || !editing.next_direct_debit}>
							{#if scheduling}<span class="spinner"></span>{/if}
							Add next direct debit to calendar
						</button>
						{#if scheduled}<span class="hint">{scheduled}</span>{/if}
					</div>
				{:else if !editing}
					<p class="hint">Save the card first, then open it again to put a debit on the calendar.</p>
				{/if}
			</fieldset>
		{/if}
	</form>

	{#snippet footer()}
		{#if editing}
			<button type="button" class="btn btn-ghost danger push" onclick={() => ondelete(editing)} disabled={saving}>Delete</button>
		{/if}
		<button type="button" class="btn btn-secondary" onclick={onclose} disabled={saving}>Cancel</button>
		<button type="submit" form="account-form" class="btn btn-primary" disabled={saving}>
			{#if saving}<span class="spinner"></span>{/if}
			{editing ? 'Save account' : 'Add account'}
		</button>
	{/snippet}
</Drawer>

<style>
	.code-name {
		display: grid;
		grid-template-columns: 8rem 1fr;
		gap: 1rem;
		align-items: start;
	}

	.choices {
		display: flex;
		flex-direction: column;
		gap: 0.875rem;
		margin: 0;
		padding: 1rem;
		border: 1px solid var(--line);
		border-radius: var(--radius);
	}

	.choices legend {
		padding: 0 0.375rem;
		font-weight: 600;
	}

	.choices .hint {
		margin: 0;
	}

	.choice {
		display: flex;
		align-items: flex-start;
		gap: 0.625rem;
		cursor: pointer;
	}

	.choice input {
		margin-top: 0.2rem;
	}

	.choice-title {
		display: block;
		font-weight: 500;
	}

	.terms {
		display: grid;
		grid-template-columns: repeat(2, 1fr);
		gap: 0.875rem 1rem;
	}

	.next {
		margin: 0;
	}

	.schedule {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 0.75rem;
	}

	.danger {
		color: var(--danger);
	}

	.push {
		margin-right: auto;
	}
</style>
