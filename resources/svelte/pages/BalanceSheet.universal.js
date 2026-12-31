import { reportPeriod, reports } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => ({
	report: await whileSignedIn(reports.balanceSheet({ ...reportPeriod(url, 'thisMonth'), all: url.searchParams.get('all') }, { fetch }), url)
});
