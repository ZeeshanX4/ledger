/**
 * Where the host app put the ledger: the API prefix it mounted
 * LedgerRoutes under (inside /api/v1), and the name prefix of the pages
 * ledgerPages() added. Change them with configureLedger() before the first
 * page loads.
 */
export const ledger = {
	api: '/admin/money',
	routes: 'admin.money.'
};

/** @param {{ api?: string, routes?: string }} settings */
export function configureLedger(settings) {
	Object.assign(ledger, settings);
}
