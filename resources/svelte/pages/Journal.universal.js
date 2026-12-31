import { journal, journalFiltersFrom } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => ({
	list: await whileSignedIn(journal.list(journalFiltersFrom(url), { fetch }), url)
});
