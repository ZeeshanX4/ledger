import { accounts } from '#ledger/api.js';
import { periodFrom } from '#lib/ui/periods.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, params, url }) => ({
	statement: await whileSignedIn(accounts.statement(params.account, periodFrom(url), { fetch }), url)
});
