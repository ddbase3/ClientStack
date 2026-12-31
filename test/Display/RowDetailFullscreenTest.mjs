import assert from 'node:assert/strict';
import { RowDetailPlugin } from '../../assets/modulargrid/plugins/RowDetailPlugin.js';
import { GridStateStore } from '../../assets/modulargrid/core/GridStateStore.js';
import { GridEventBus } from '../../assets/modulargrid/core/GridEventBus.js';

class ElementDouble extends EventTarget {
	constructor() {
		super();
		this.dataset = {};
		this.children = [];
		this.classList = { add() {} };
		this.attributes = {};
		this.isConnected = true;
	}
	set textContent(value) { this.text = value; this.children = []; }
	get textContent() { return this.text; }
	setAttribute(key, value) { this.attributes[key] = value; }
	prepend(node) { this.children.unshift(node); }
	appendChild(node) { this.children.push(node); return node; }
}
const doc = new EventTarget();
globalThis.document = Object.assign(doc, {
	fullscreenElement: null,
	fullscreenEnabled: true,
	createElement: () => new ElementDouble(),
	createElementNS: () => new ElementDouble(),
	async exitFullscreen() {
		this.fullscreenElement = null;
		this.dispatchEvent(new Event('fullscreenchange'));
	}
});
const wrapper = new ElementDouble();
let requests = 0;
wrapper.requestFullscreen = async () => {
	requests++;
	doc.fullscreenElement = wrapper;
	doc.dispatchEvent(new Event('fullscreenchange'));
};
const events = new GridEventBus();
const store = new GridStateStore({ detailView: { rowId: 'entry', entries: {} } });
store.subscribe(event => events.emit('state:changed', event));
let errors = 0;
const context = {
	grid: {}, events,
	peekState: () => store.peek(),
	setState: patch => store.setState(patch),
	getPluginOptions: () => ({ fullscreen: {
		label: 'Fullscreen', exitLabel: 'Exit fullscreen', unavailableLabel: 'Unavailable',
		onError: () => errors++
	} }),
	execute: (command, payload) => RowDetailPlugin.commands[command](context, payload)
};
const flush = () => new Promise(resolve => setImmediate(resolve));
RowDetailPlugin.install(context);
context.execute('mountRowDetail', { rowId: 'entry', wrapper });
const button = context._rowDetailLifetime.fullscreen.button;
assert.equal(button.textContent, 'Fullscreen');
button.dispatchEvent(new Event('click'));
await flush();
assert.equal(requests, 1);
assert.equal(doc.fullscreenElement, wrapper);
assert.equal(button.textContent, 'Exit fullscreen');
assert.equal(button.attributes['aria-pressed'], 'true');
button.dispatchEvent(new Event('click'));
await flush();
assert.equal(doc.fullscreenElement, null);
assert.equal(button.textContent, 'Fullscreen');
button.dispatchEvent(new Event('click'));
await flush();
context.execute('clearDetailRow');
await flush();
assert.equal(doc.fullscreenElement, null);
assert.equal(context._rowDetailLifetime.fullscreen, null);
store.setState({ detailView: { rowId: 'entry' } });
context.execute('mountRowDetail', { rowId: 'entry', wrapper });
const again = context._rowDetailLifetime.fullscreen.button;
wrapper.requestFullscreen = async () => { throw new Error('Rejected'); };
again.dispatchEvent(new Event('click'));
await flush();
assert.equal(errors, 1);
assert.equal(doc.fullscreenElement, null);
RowDetailPlugin.destroy(context);
console.log('Native fullscreen lifecycle (mock browser API): passed');
