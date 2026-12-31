/**
 * Where the host app put the ledger: the API prefix it mounted
 * LedgerRoutes under (inside /api/v1), the name prefix of the pages
 * ledgerPages() added, and how to open the document behind an entry.
 * Change them with configureLedger() before the first page loads.
 */
export const ledger = {
	api: '/admin/money',
	routes: 'admin.money.',

	/**
	 * The address of the screen showing an entry's document, given the
	 * { kind, label, id } the API sends, or null when there is none.
	 *
	 * @type {(source: { kind: string, label: string, id: number | null }) => string | null}
	 */
	documentLink: () => null
};

/** @param {Partial<typeof ledger>} settings */
export function configureLedger(settings) {
	Object.assign(ledger, settings);
}
