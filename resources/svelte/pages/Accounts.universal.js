import { accounts } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => ({
	chart: await whileSignedIn(accounts.chart({ fetch }), url)
});
