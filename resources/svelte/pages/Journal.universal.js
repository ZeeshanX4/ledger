import { journal, journalFiltersFrom, templates } from '#ledger/api.js';
import { whileSignedIn } from '#lib/session/guard.js';

/**
 * ?new=1 opens a blank entry; ?template= one filled in from that journal
 * template, or blank if it no longer exists.
 */
async function opening(url) {
	const templateId = url.searchParams.get('template');

	if (templateId) {
		const found = (await templates.list('journal').catch(() => [])).find((template) => String(template.id) === templateId);

		return found ? { ...found.payload } : {};
	}

	return url.searchParams.has('new') ? {} : null;
}

export const load = async ({ fetch, url }) => ({
	list: await whileSignedIn(journal.list(journalFiltersFrom(url), { fetch }), url),
	opening: await opening(url)
});
