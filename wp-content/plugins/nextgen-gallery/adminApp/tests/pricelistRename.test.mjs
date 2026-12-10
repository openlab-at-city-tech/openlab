/**
 * Renaming a pricelist (#374): the list and the pricelist selectors must show the new title, and
 * leaving the editor must not drop an edit the autosave has not stored yet.
 *
 * Run: yarn --cwd adminApp test   (node --test, no browser, no WordPress)
 *
 * The sources are transpiled with the app's own Babel presets and evaluated with stubbed
 * react-query / api-fetch modules, so the mutation's onSuccess runs exactly as in the app.
 */
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import {dirname, resolve} from 'node:path';
import {test} from 'node:test';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const appRequire = createRequire(resolve(here, '../package.json'));
const babel = appRequire('@babel/core');

function load(relativePath, stubs = {}) {
	const file = resolve(here, '../src', relativePath);
	const {code} = babel.transformSync(readFileSync(file, 'utf8'), {
		filename: file,
		babelrc: false,
		configFile: false,
		presets: [
			[appRequire.resolve('@babel/preset-env'), {targets: {node: 'current'}, modules: 'commonjs'}],
			appRequire.resolve('@babel/preset-typescript')
		]
	});
	const module = {exports: {}};
	const localRequire = id => {
		if (id in stubs) {
			return stubs[id];
		}
		throw new Error(`unexpected import ${id}`);
	};
	new Function('require', 'module', 'exports', code)(localRequire, module, module.exports);
	return module.exports;
}

const keys = invalidated => invalidated.map(key => JSON.stringify(key));

function saveHook(cachedPricelist) {
	const invalidated = [];
	const hooks = load('hooks/usePricelistItemQueries.ts', {
		'@tanstack/react-query': {
			useQueryClient: () => ({
				invalidateQueries: filters => invalidated.push(filters),
				getQueryData: queryKey =>
					JSON.stringify(queryKey) === '["pricelist",42]' ? cachedPricelist : undefined
			}),
			// The hook returns useMutation(options): hand the options back so the test can call onSuccess.
			useMutation: options => options,
			useQuery: options => options
		},
		'@wordpress/api-fetch': {default: async () => ({})}
	});
	return {mutation: hooks.useSavePricelistLegacy(), invalidated};
}

const savePayload = title => ({id: 42, pricelist: {title}, pricelist_item: {}, deleted_items: []});

test('a save that renames the pricelist refetches the list and every cached selector', () => {
	const {mutation, invalidated} = saveHook({id: 42, title: 'Old Name'});
	mutation.onSuccess({}, savePayload('New Name'));

	// ['pricelists'] is the prefix of the list's ['pricelists', params] key and of the selectors'.
	// usePricelists does not refetch on mount, so inactive copies must be refetched, not only marked stale.
	const pricelists = invalidated.find(filters => JSON.stringify(filters.queryKey) === '["pricelists"]');
	assert.ok(pricelists, `['pricelists'] is invalidated (got ${keys(invalidated.map(f => f.queryKey)).join(', ')})`);
	assert.equal(pricelists.refetchType, 'all');
	assert.ok(keys(invalidated.map(f => f.queryKey)).includes('["pricelist",42]'), 'the edited pricelist is refreshed');
	assert.ok(keys(invalidated.map(f => f.queryKey)).includes('["pricelist-items"]'), 'its items are refreshed');
});

test('a save that keeps the name leaves the pricelist list and selectors alone', () => {
	const {mutation, invalidated} = saveHook({id: 42, title: 'Same Name'});
	mutation.onSuccess({}, savePayload('Same Name'));

	assert.ok(
		!keys(invalidated.map(f => f.queryKey)).includes('["pricelists"]'),
		'a price or settings autosave does not re-walk every pricelist page'
	);
	assert.ok(keys(invalidated.map(f => f.queryKey)).includes('["pricelist",42]'), 'the edited pricelist is refreshed');
});

test('with no cached pricelist to compare, the save refetches the lists to be safe', () => {
	const {mutation, invalidated} = saveHook(undefined);
	mutation.onSuccess({}, savePayload('Any Name'));

	assert.ok(keys(invalidated.map(f => f.queryKey)).includes('["pricelists"]'));
});

const {pricelistLeaveAction, withoutSentPending, withoutSentProducts} = load('utils/pricelistLeave.ts');

test('nothing edited: leave at once', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 0, savedSeq: 0, failedSeq: -1}),
		'leave'
	);
});

test('a rename still waiting for the autosave timer is saved before leaving', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 3, savedSeq: 0, failedSeq: -1}),
		'save'
	);
});

test('the autosave already stored every edit: leave at once', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 3, savedSeq: 3, failedSeq: -1}),
		'leave'
	);
});

test('a save in flight is waited for, never sent twice', () => {
	for (const state of [
		{editSeq: 3, savedSeq: 0, failedSeq: -1},
		{editSeq: 5, savedSeq: 3, failedSeq: -1},
		{editSeq: 3, savedSeq: 3, failedSeq: -1}
	]) {
		assert.equal(pricelistLeaveAction({saveInFlight: true, ...state}), 'wait');
	}
});

test('an edit made after the last save is saved before leaving', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 5, savedSeq: 3, failedSeq: -1}),
		'save'
	);
});

test('edits the server just rejected are not retried on leave', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 4, savedSeq: 0, failedSeq: 4}),
		'leave'
	);
});

test('a new edit after a rejected save is saved before leaving', () => {
	assert.equal(
		pricelistLeaveAction({saveInFlight: false, editSeq: 5, savedSeq: 0, failedSeq: 4}),
		'save'
	);
});

test('a follow-up save leaves out the new products the earlier save already created', () => {
	const payload = {
		id: 42,
		pricelist: {title: 'Renamed'},
		pricelist_item: {'new-1': {title: 'Sent'}, 'new-2': {title: 'Added later'}, 7: {title: 'Existing'}},
		deleted_items: [9]
	};
	const result = withoutSentProducts(payload, {'new-1': -11, 'new-2': -22}, [-11]);

	assert.deepEqual(Object.keys(result.pricelist_item).sort(), ['7', 'new-2']);
	assert.equal(result.pricelist.title, 'Renamed', 'the title still goes out');
	assert.deepEqual(result.deleted_items, [9], 'deletions are resent (idempotent)');
	assert.equal(Object.keys(payload.pricelist_item).length, 3, 'the original payload is untouched');
});

test('with nothing sent before, the follow-up payload is unchanged', () => {
	const payload = {id: 42, pricelist: {title: 'T'}, pricelist_item: {'new-1': {}, 7: {}}};
	assert.deepEqual(withoutSentProducts(payload, {'new-1': -11}, []), payload);
});

test('a landed save keeps the new products added while it was in flight', () => {
	const pending = {
		ngg_category_prints: [{id: -11, title: 'Sent'}, {id: -22, title: 'Added during the save'}],
		ngg_category_canvas: [{id: -33, title: 'Sent too'}]
	};

	assert.deepEqual(withoutSentPending(pending, [-11, -33]), {
		ngg_category_prints: [{id: -22, title: 'Added during the save'}]
	});
	assert.deepEqual(withoutSentPending(pending, [-11, -22, -33]), {}, 'all sent: nothing pending');
});
