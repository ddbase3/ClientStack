import assert from 'node:assert/strict';
import { RowDetailPlugin } from '../../assets/modulargrid/plugins/RowDetailPlugin.js';
import { GridStateStore } from '../../assets/modulargrid/core/GridStateStore.js';
import { GridEventBus } from '../../assets/modulargrid/core/GridEventBus.js';

const events = new GridEventBus();
const store = new GridStateStore({ data: { rows: [{ id: 'a' }, { id: 'b' }] } });
store.subscribe(event => events.emit('state:changed', event));
const pending = [];
const childPending = [];
const context = {
	grid: {},
	events,
	peekState: () => store.peek(),
	setState: patch => store.setState(patch),
	getString: key => key,
	getPluginOptions: () => ({
		cache: false, clearOnDataReload: true, clearOnAppend: false,
		asyncDetail: {
			load: ({ rowId }) => new Promise(resolve => pending.push({ rowId, resolve })),
			loadChildDetail: ({ childId }) => new Promise(resolve => childPending.push({ childId, resolve }))
		}
	}),
	execute: (command, payload) => RowDetailPlugin.commands[command](context, payload)
};
const flush = () => new Promise(resolve => setImmediate(resolve));
const detail = () => store.peek().detailView;

RowDetailPlugin.install(context);
context.execute('setDetailRow', 'a');
context.execute('setDetailRow', 'a');
assert.equal(pending.length, 1, 'No duplicate in-flight request');
context.execute('setDetailRow', 'b');
pending[0].resolve({ stale: true });
await flush();
assert.equal(detail().rowId, 'b');
assert.equal(detail().entries.a, undefined);
pending[1].resolve({ methods: ['example'] });
await flush();
assert.equal(detail().entries.b.status, 'loaded');
context.execute('setDetailSection', { rowId: 'b', section: 'methods' });
events.emit('data:loading', { mode: 'append' });
assert.equal(detail().rowId, 'b');
assert.equal(detail().entries.b.section, 'methods');
context.execute('toggleDetailChild', { rowId: 'b', childId: 'c', parentPath: ['c'] });
context.execute('toggleDetailChild', { rowId: 'b', childId: 'c', parentPath: ['c'] });
childPending[0].resolve({ class: 'c' });
await flush();
assert.equal(detail().entries.b.childEntries.c.expanded, false);
events.emit('data:loading', { mode: 'replace' });
assert.equal(detail().rowId, null);
assert.equal(detail().entries, null);
context.execute('setDetailRow', 'a');
events.emit('grid:reset', { sections: ['detailView'] });
pending[2].resolve({ stale: true });
await flush();
assert.equal(detail().entries, null);
context.execute('setDetailRow', 'b');
RowDetailPlugin.destroy(context);
pending[3].resolve({ stale: true });
await flush();
assert.equal(detail().entries.b.status, 'loading');
console.log('RowDetail lifecycle: passed');
