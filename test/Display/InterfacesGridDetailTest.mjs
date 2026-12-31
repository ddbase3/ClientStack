import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { GridStateStore } from '../../assets/modulargrid/core/GridStateStore.js';
import { GridEventBus } from '../../assets/modulargrid/core/GridEventBus.js';
import { CompactFiltersPlugin } from '../../assets/modulargrid/plugins/CompactFiltersPlugin.js';

// Exercise the real template helpers and the real compact-filter commands.
// The DOM double tests behavior and text preservation, not visual layout.
const template = readFileSync(new URL('../../tpl/Display/ServicesAdminDisplay.php', import.meta.url), 'utf8');
const readSection = (start, end) => {
	const from = template.indexOf(start);
	const to = template.indexOf(end, from);
	assert.ok(from >= 0 && to > from);
	return template.slice(from, to);
};
const text = new Proxy({}, { get: (_, key) => key });
const strings = { search: 'Search', yesLabel: 'Yes', noLabel: 'No', clearFilters: 'Clear filters' };
const options = { modules: [], namespaces: [] };
const filterHelpers = readSection('const option = (value, label)', 'const column =');
const filterOptions = readSection('compactFilters: {', 'columnVisibility:');
const configuration = new Function('text', 'strings', 'options', filterHelpers + 'return ({' + filterOptions + '});')(text, strings, options);
const scope = configuration.compactFilters.fields.find(field => field.key === 'scope');
assert.equal(configuration.compactFilters.fields.some(field => field.key === 'registered'), false);
assert.deepEqual(scope.options.map(option => option.value), ['preferred', 'all', 'container']);

const store = new GridStateStore({ query: { search: '', page: 1 } });
const events = new GridEventBus();
const calls = [];
const context = {
	grid: {},
	events,
	getString: key => key,
	getPluginOptions: () => configuration.compactFilters,
	peekState: () => store.peek(),
	setState: patch => store.setState(patch),
	execute(command, payload) {
		calls.push([command, payload]);
		if (command === 'setSearch') store.setState({ query: { search: payload, page: 1 } });
		else CompactFiltersPlugin.commands[command](context, payload);
	}
};
CompactFiltersPlugin.install(context);
assert.equal(store.peek().filters.scope, 'preferred');
context.execute('clearFilters');
assert.equal(store.peek().filters.scope, 'all');
context.execute('setFilterValue', { key: 'scope', value: 'container' });

class ElementDouble extends EventTarget {
	constructor(tag) {
		super();
		this.tag = tag;
		this.children = [];
		this.ownText = '';
	}
	set textContent(value) { this.ownText = String(value); this.children = []; }
	get textContent() { return this.ownText + this.children.map(child => child.textContent).join(''); }
	append(...children) { this.children.push(...children); }
	appendChild(child) { this.append(child); return child; }
}
const document = {
	createElement: tag => new ElementDouble(tag),
	createTextNode: value => Object.assign(new ElementDouble('#text'), { textContent: value })
};
const descendants = (node, tag) => node.children.flatMap(child => [
	...(child.tag === tag ? [child] : []), ...descendants(child, tag)
]);
const copyButton = (value, label) => Object.assign(document.createElement('button'), { textContent: label, value });
const render = new Function('document', 'Node', 'root', 'grid', 'strings', 'text', 'copyButton',
	readSection('const el = (tag', 'const headers =')
	+ readSection('const unknown = value', 'function renderImplementations(context)')
	+ 'return { typeLinks, definition, block, methodView, implementationDetails, assignedService };'
)(document, ElementDouble, { id: 'grid' }, context, strings, text, copyButton);

assert.equal(render.assignedService({ registered: true, service: 'Example\\Service' }), 'Example\\Service');
assert.equal(render.assignedService({ registered: true, service: null }), 'unknown');
assert.equal(render.assignedService({ registered: false, service: null }), 'notRegistered');

const parent = 'Base3\\CoreFoundation\\Api\\IBase';
const other = 'Base3\\CoreFoundation\\Api\\IOutput';
const links = render.typeLinks([parent, other, 'Countable'], [parent, other]);
assert.deepEqual(links.children.map(child => child.tag), ['a', 'br', 'a', 'br', '#text']);
assert.equal(links.children[4].textContent, 'Countable');
links.children[0].dispatchEvent(new Event('click', { cancelable: true }));
assert.deepEqual(calls.slice(-2), [['clearFilters', undefined], ['setSearch', parent]]);
assert.equal(store.peek().filters.scope, 'all');
assert.equal(store.peek().query.search, parent);

const doc = 'List verified accounts.\nRequires explicit authority.\n\n@param int $page Index.\n'
	+ '@param string $search Literal text.\n@return array{rows:array,total:int} Page and count.\n'
	+ '  Stable ID tie-breaker.\n@throws \\RuntimeException On failure.\n@see Another contract.';
const block = render.block(doc);
assert.equal(descendants(block, 'p')[0].textContent, 'List verified accounts.\nRequires explicit authority.');
assert.deepEqual(descendants(block, 'th').map(cell => cell.textContent),
	['@param', '@param', '@return', '@throws', '@see']);
assert.ok(descendants(block, 'th').every(cell => cell.scope === 'row'));
assert.equal(descendants(block, 'td')[2].textContent, 'array{rows:array,total:int} Page and count.\n  Stable ID tie-breaker.');
assert.equal(descendants(render.block('Text with an inline @ mention.'), 'table').length, 0);
assert.equal(descendants(render.block('@return string Value.'), 'p').length, 0);

const method = { signature: 'public function pendingAccounts(int $page): array;',
	declaringType: 'Example\\Implementation', deprecated: false, phpDoc: '', inContract: true,
	contracts: [{ id: parent, phpDoc: doc }, { id: other, phpDoc: '@return array Another contract.' }] };
const view = render.methodView(method, [parent, other]);
const body = view.children[1];
assert.equal(body.className, 'mg-row-detail-method-body');
const fields = body.children[0];
assert.deepEqual(descendants(fields, 'th').map(cell => cell.textContent), ['declaringType', 'interfaceContracts', 'deprecated']);
assert.deepEqual(descendants(fields, 'a').map(link => link.textContent), [parent, other]);
assert.ok(descendants(view, 'h4').some(heading => heading.textContent === 'inheritedDocumentation'));
assert.equal(descendants(view, 'p').some(p => p.textContent === 'noDocumentation'), false);
const actions = body.children.at(-1);
assert.deepEqual(actions.children.map(button => button.textContent), ['copySignatures', 'copyInheritedDocumentation']);
assert.equal(actions.children[1].value, parent + '\n' + doc + '\n\n' + other + '\n@return array Another contract.');
const own = render.methodView({ ...method, phpDoc: doc, contracts: [{ id: parent, phpDoc: '' }] }, [parent]);
assert.equal(descendants(own, 'h4').length, 0);
assert.equal(descendants(own, 'button').at(-1).value, doc);
const extra = render.methodView({ ...method, contracts: [], inContract: false }, []);
assert.ok(descendants(extra, 'td').some(cell => cell.textContent === 'noInterfaceContracts'));

const implementation = render.implementationDetails({
	id: method.declaringType, module: 'Example', file: 'src/Implementation.php',
	parents: ['Example\\Base'], interfaces: [parent, other, 'Countable'],
	phpDoc: 'Class documentation.', methods: [method], interfaceLinks: [parent, other]
});
const implementationInterfaces = descendants(implementation.children[0], 'tr').at(-1);
assert.deepEqual(descendants(implementationInterfaces, 'a').map(link => link.textContent), [parent, other]);
assert.equal(descendants(implementationInterfaces, 'br').length, 2);
CompactFiltersPlugin.destroy(context);
console.log('Interfaces grid: initial scope, link navigation, PHPDoc tags and method origins passed (DOM double).');
