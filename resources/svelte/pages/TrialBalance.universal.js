import { reportPeriod, reports } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => ({
	report: await whileSignedIn(reports.trialBalance(reportPeriod(url), { fetch }), url)
});
