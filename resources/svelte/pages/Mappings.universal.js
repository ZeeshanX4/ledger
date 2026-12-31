import { accounts, mappings } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

export const load = async ({ fetch, url }) => {
	const [screen, chart] = await whileSignedIn(Promise.all([mappings.list({ fetch }), accounts.chart({ fetch })]), url);

	return { screen, types: chart.types };
};
