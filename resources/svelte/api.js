/**
 * Every call the ledger's screens make, through the host's API client.
 * Shapes: the package's contracts/ folder.
 */
import { api } from '#lib/api/client.js';
import { ledger } from '#ledger/config.js';
import { periodFrom, presetPeriod } from '#lib/ui/periods.js';

const at = (path) => `${ledger.api}${path}`;

/** The query string for a period and any other filters, leaving blanks out. */
function query(filters = {}) {
	const params = new URLSearchParams();

	for (const [key, value] of Object.entries(filters)) {
		if (value !== undefined && value !== null && value !== '') {
			params.set(key, String(value));
		}
	}

	const text = params.toString();

	return text === '' ? '' : `?${text}`;
}

export const accounts = {
	/** { data, types, unmapped, can_schedule_direct_debits } */
	async chart({ fetch } = {}) {
		return api.get(at('/accounts'), { fetch });
	},

	async create(input) {
		return (await api.post(at('/accounts'), input)).data;
	},

	async update(id, input) {
		return (await api.put(at(`/accounts/${id}`), input)).data;
	},

	/** Switches it off, or back on. */
	async toggle(id) {
		return (await api.post(at(`/accounts/${id}/toggle`))).data;
	},

	/** Refused with a 409 while anything uses it. */
	async remove(id) {
		await api.delete(at(`/accounts/${id}`));
	},

	/** { updated } */
	async bulk(input) {
		return api.post(at('/accounts/bulk'), input);
	},

	/** { movable, staying }, each { lines, debits, credits, balance }. */
	async activity(id) {
		return api.get(at(`/accounts/${id}/activity`));
	},

	/** { moved } */
	async move(id, destinationId) {
		return api.post(at(`/accounts/${id}/move`), { destination_id: destinationId });
	},

	/** { due_date, task } */
	async scheduleDirectDebit(id) {
		return api.post(at(`/accounts/${id}/direct-debit`));
	},

	/** { account, period, opening, closing, in, out, overall, lines } */
	async statement(id, period = {}, { fetch } = {}) {
		return api.get(at(`/accounts/${id}/statement${query(period)}`), { fetch });
	}
};

export const mappings = {
	/** { groups, accounts, unmapped } */
	async list({ fetch } = {}) {
		return api.get(at('/mappings'), { fetch });
	},

	/** Saves every mapping, keyed by source: { debit, credit }. Answers the screen again. */
	async save(mappings) {
		return api.put(at('/mappings'), { mappings });
	}
};

export const journal = {
	/** { data, meta, totals, period, filters, accounts } */
	async list(filters = {}, { fetch } = {}) {
		return api.get(at(`/journal${query(filters)}`), { fetch });
	},

	async create(input) {
		return (await api.post(at('/journal'), input)).data;
	},

	async update(id, input) {
		return (await api.put(at(`/journal/${id}`), input)).data;
	},

	async reverse(id) {
		return (await api.post(at(`/journal/${id}/reverse`))).data;
	},

	/** { deleted }: what went, the entry or the document behind it. */
	async remove(id) {
		return api.delete(at(`/journal/${id}`));
	}
};

export const bank = {
	/** One payment account's statement: { accounts, account, period, lines, reconciliation, pots, ... } */
	async statement(filters = {}, { fetch } = {}) {
		return api.get(at(`/bank${query(filters)}`), { fetch });
	},

	/** Ticks a line off against the real statement, or unticks it. */
	async reconcile(lineId) {
		return (await api.post(at(`/lines/${lineId}/reconcile`))).reconciled;
	}
};

/** The financial statements: each takes { from, to }, and ?all=1 where it can hide empty accounts. */
export const reports = {
	async profitAndLoss(filters = {}, { fetch } = {}) {
		return api.get(at(`/reports/profit-and-loss${query(filters)}`), { fetch });
	},

	async balanceSheet(filters = {}, { fetch } = {}) {
		return api.get(at(`/reports/balance-sheet${query(filters)}`), { fetch });
	},

	async trialBalance(filters = {}, { fetch } = {}) {
		return api.get(at(`/reports/trial-balance${query(filters)}`), { fetch });
	},

	async cashFlowStatement(filters = {}, { fetch } = {}) {
		return api.get(at(`/reports/cash-flow-statement${query(filters)}`), { fetch });
	},

	async cashAnalysis(filters = {}, { fetch } = {}) {
		return api.get(at(`/reports/cash-analysis${query(filters)}`), { fetch });
	}
};

/** The period in the address, or the given preset when there is none. */
export function reportPeriod(url, preset) {
	return url.searchParams.has('from') || !preset ? periodFrom(url) : presetPeriod(preset);
}

export const templates = {
	/** The templates of one kind, by name. */
	async list(kind) {
		return (await api.get(at(`/templates${query({ kind })}`))).data;
	},

	/** Saves under a name, replacing one of the same kind and name. */
	async save(input) {
		return (await api.post(at('/templates'), input)).data;
	},

	async remove(id) {
		await api.delete(at(`/templates/${id}`));
	}
};

/** The journal's filters as the address carries them. */
export function journalFiltersFrom(url) {
	const get = (key) => url.searchParams.get(key) ?? undefined;

	return {
		from: get('from'),
		to: get('to'),
		show: get('show'),
		search: get('search'),
		sort: get('sort'),
		direction: get('direction'),
		page: get('page')
	};
}
