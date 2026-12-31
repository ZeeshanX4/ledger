<script>
	/**
	 * Memorised forms for one kind of form: pick one to fill the form in,
	 * or keep what is typed under a name. Saving a name that exists
	 * replaces it. current() gives the form's fields to keep; onuse gets a
	 * template's fields back.
	 */
	import { templates } from '#ledger/api.js';
	import Icon from '#lib/ui/Icon.svelte';
	import { money } from '#lib/ui/format.js';
	import { toasts } from '#lib/ui/toasts.svelte.js';

	let { kind, current, onuse } = $props();

	let open = $state(false);
	let list = $state(null);
	let saving = $state(false);
	let naming = $state(false);
	let name = $state('');
	let description = $state('');
	let error = $state(null);
	let host = $state();

	async function toggle() {
		open = !open;

		if (open) {
			naming = false;
			error = null;

			try {
				list = await templates.list(kind);
			} catch (failure) {
				toasts.problem(failure.message);
			}
		}
	}

	function use(template) {
		onuse(template.payload, template);
		name = template.name;
		description = template.description ?? '';
		open = false;
		toasts.success(`Filled in from ${template.name}`);
	}

	async function save() {
		saving = true;
		error = null;

		try {
			const saved = await templates.save({ kind, name, description: description.trim() || null, payload: current() });
			toasts.success(`Kept as ${saved.name}`);
			list = await templates.list(kind);
			naming = false;
		} catch (failure) {
			error = failure.errors?.name?.[0] ?? failure.message;
		} finally {
			saving = false;
		}
	}

	async function remove(template) {
		try {
			await templates.remove(template.id);
			list = list.filter((other) => other.id !== template.id);
			toasts.success(`${template.name} deleted`);
		} catch (failure) {
			toasts.problem(failure.message);
		}
	}

	function onwindowclick(event) {
		if (open && host && !host.contains(event.target)) {
			open = false;
		}
	}
</script>

<svelte:window onclick={onwindowclick} />

<div class="templates" bind:this={host}>
	<button type="button" class="btn btn-secondary btn-sm" aria-expanded={open} onclick={toggle}>
		<Icon name="copy" size={14} />
		Templates
	</button>

	{#if open}
		<div class="menu" role="dialog" aria-label="Templates">
			{#if list === null}
				<p class="hint">Loading…</p>
			{:else if list.length === 0}
				<p class="hint">Nothing kept yet. Fill in the form, then keep it here to use again.</p>
			{:else}
				<ul>
					{#each list as template (template.id)}
						<li>
							<button type="button" class="pick" onclick={() => use(template)}>
								<span class="name">{template.name}</span>
								<span class="hint">
									{[Number(template.amount) > 0 ? money(template.amount) : null, template.accounts.join(', ') || null, template.description].filter(Boolean).join('. ')}
								</span>
							</button>
							<button type="button" class="icon-btn" aria-label="Delete {template.name}" onclick={() => remove(template)}><Icon name="trash" size={14} /></button>
						</li>
					{/each}
				</ul>
			{/if}

			<div class="keep">
				{#if naming}
					<input class="input" placeholder="Name, such as Monthly rent" aria-label="Template name" bind:value={name} aria-invalid={error ? 'true' : undefined} />
					<input class="input" placeholder="Note (optional)" aria-label="Template note" bind:value={description} />
					{#if error}<p class="field-error">{error}</p>{/if}
					<div class="keep-actions">
						<button type="button" class="btn btn-ghost btn-sm" onclick={() => (naming = false)}>Cancel</button>
						<button type="button" class="btn btn-primary btn-sm" disabled={saving} onclick={save}>
							{#if saving}<span class="spinner"></span>{/if}
							Keep
						</button>
					</div>
				{:else}
					<button type="button" class="btn btn-ghost btn-sm" onclick={() => (naming = true)}>
						<Icon name="plus" size={14} />
						Keep this form as a template
					</button>
				{/if}
			</div>
		</div>
	{/if}
</div>

<style>
	.templates {
		position: relative;
	}

	.menu {
		position: absolute;
		top: calc(100% + 0.375rem);
		right: 0;
		z-index: 30;
		width: 22rem;
		padding: 0.5rem;
		border: 1px solid var(--line);
		border-radius: var(--radius);
		background: var(--surface);
		box-shadow: var(--shadow-lg, 0 8px 24px rgb(0 0 0 / 0.12));
	}

	.menu > .hint {
		margin: 0.5rem;
	}

	ul {
		display: flex;
		flex-direction: column;
		max-height: 16rem;
		margin: 0;
		padding: 0;
		overflow-y: auto;
		list-style: none;
	}

	li {
		display: flex;
		align-items: center;
		gap: 0.25rem;
	}

	.pick {
		flex: 1;
		min-width: 0;
		padding: 0.5rem;
		border: 0;
		border-radius: calc(var(--radius) - 2px);
		background: none;
		color: var(--fg);
		font: inherit;
		text-align: left;
		cursor: pointer;
	}

	.pick:hover {
		background: var(--hover);
	}

	.pick .hint {
		display: block;
		margin: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.name {
		font-weight: 500;
	}

	.keep {
		display: flex;
		flex-direction: column;
		gap: 0.5rem;
		margin-top: 0.5rem;
		padding-top: 0.5rem;
		border-top: 1px solid var(--line);
	}

	.keep .field-error {
		margin: 0;
	}

	.keep-actions {
		display: flex;
		justify-content: flex-end;
		gap: 0.5rem;
	}
</style>
