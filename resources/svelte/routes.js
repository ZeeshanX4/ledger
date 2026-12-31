/**
 * The ledger's pages, for a host using sveltekit-explicit-routes. Pass the
 * host's Route and the folder these screens sit in; mount the result under
 * a prefix and name, e.g. Route.prefix('/money').name('money.').group(ledgerPages(Route, folder)).
 *
 * @param {any} Route
 * @param {string} folder
 */
export function ledgerPages(Route, folder) {
	const page = (name) => `${folder}/pages/${name}.svelte`;

	return [
		Route.page('/accounts', page('Accounts')).name('accounts'),
		Route.page('/accounts/{account}', page('Statement')).name('statement'),
		Route.page('/mappings', page('Mappings')).name('mappings'),
		Route.page('/journal', page('Journal')).name('journal')
	];
}
