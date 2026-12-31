import { bank } from '#ledger/api.js';
import { periodFrom } from '#lib/ui/periods.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => ({
	statement: await whileSignedIn(bank.statement({ ...periodFrom(url), account: url.searchParams.get('account') }, { fetch }), url)
});
