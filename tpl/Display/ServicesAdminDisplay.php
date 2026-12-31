<?php
$this->loadBricks('Display');
$strings = $this->getBricks('clientstack_modulargrid');
$text = $this->getBricks('clientstack_services_admin');
$id = 'services-admin-' . bin2hex(random_bytes(8));
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$j = static fn($value): string => json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
?>
<link rel="stylesheet" href="<?php echo $e($this->_['modularGridCssUrl']); ?>" />
<link rel="stylesheet" href="<?php echo $e($this->_['modularDialogCssUrl']); ?>" />
<section id="<?php echo $e($id); ?>">
	<h3><?php echo $e($text['title']); ?></h3>
	<p><?php echo $e($text['subtitle']); ?></p>
	<div data-grid></div>
	<div data-status role="status"></div>
</section>
<script>
(async function() {
	const root = document.getElementById(<?php echo $j($id); ?>);
	if (!root?.isConnected || root.dataset.ready === '1') return;
	root.dataset.ready = '1';
	const strings = <?php echo $j($strings); ?>;
	const text = <?php echo $j($text); ?>;
	const options = <?php echo $j($this->_['options']); ?>;
	const exportOptions = <?php echo $j($this->_['exportOptions']); ?>;
	const endpoints = <?php echo $j($this->_['endpoints']); ?>;
	const exportEndpoint = <?php echo $j($this->_['exportEndpoint']); ?>;
	const gridUrl = <?php echo $j($this->_['modularGridJsUrl']); ?>;
	const dialogUrl = <?php echo $j($this->_['modularDialogJsUrl']); ?>;
	const status = root.querySelector('[data-status]');
	const lifetime = new AbortController();
	let grid = null;
	let copyDialog = null;
	let gone = false;
	const panel = root.closest('[data-base3-tab-panel]');
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.documentElement, { childList: true, subtree: true });
	panel?.addEventListener('base3:tab-control:unload', destroy, { once: true });
	window.addEventListener('pagehide', destroy, { once: true });
	function destroy() {
		if (gone) return;
		gone = true;
		lifetime.abort();
		observer.disconnect();
		panel?.removeEventListener('base3:tab-control:unload', destroy);
		window.removeEventListener('pagehide', destroy);
		copyDialog?.destroy();
		grid?.destroy();
	}
	const alive = () => !gone && root.isConnected;
	const report = (message) => { if (alive()) status.textContent = message; };
	const el = (tag, value = null, className = '') => {
		const node = document.createElement(tag);
		if (value !== null) node.textContent = String(value);
		if (className) node.className = className;
		return node;
	};
	const headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
	async function request(action, params = {}, body = null) {
		const url = new URL(endpoints[action], document.baseURI);
		for (const [key, value] of Object.entries(params)) url.searchParams.set(key, String(value));
		const response = await fetch(url, { method: body === null ? 'GET' : 'POST',
			credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal,
			headers: body === null ? headers : { ...headers, 'Content-Type': 'application/json' },
			...(body === null ? {} : { body: JSON.stringify(body) })
		});
		if (response.status === 401 || response.status === 403) {
			if (alive()) {
				grid?.execute('clearDetailRow');
				grid?.execute('clearSelection');
				copyDialog?.close();
				void grid?.reload({ page: 1 });
			}
			throw new Error(text.denied);
		}
		if (response.status === 413) throw new Error(text.export_too_large);
		if (!response.ok) throw new Error(text.loadFailed);
		const result = await response.json();
		if (!alive() || result?.ok !== true) throw new Error(text.loadFailed);
		return result.data;
	}
	function query() {
		const state = grid.getState();
		return { search: state.query.search || '', sort: state.query.sortKey || 'name',
			direction: state.query.sortDirection || 'asc', filters: state.filters || {} };
	}
	async function download(context) {
		const response = await fetch(new URL(exportEndpoint, document.baseURI), {
			method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal,
			headers: { ...headers, 'Content-Type': 'application/json' },
			body: JSON.stringify({ exporter: context.exporter, scope: context.scope, fields: context.fields,
				selectedRowIds: context.selectedRowIds, request: query() })
		});
		if (response.status === 413) throw new Error(text.export_too_large);
		if (response.status === 401 || response.status === 403) {
			if (alive()) {
				grid.execute('clearDetailRow');
				grid.execute('clearSelection');
				void grid.reload({ page: 1 });
			}
			throw new Error(text.denied);
		}
		if (!response.ok) throw new Error(text.export_failed);
		const blob = await response.blob();
		if (!alive()) return;
		const url = URL.createObjectURL(blob);
		try {
			const link = el('a');
			link.href = url;
			link.download = 'interfaces.' + (context.exporter === 'csvreportexporter' ? 'csv' : 'json');
			document.body.appendChild(link);
			link.click();
			link.remove();
		} finally {
			setTimeout(() => URL.revokeObjectURL(url), 0);
		}
	}
	function documentation(record) {
		const values = [
			record.id,
			[text.module + ': ' + (record.module ?? text.unknown), text.file + ': ' + (record.file ?? text.unknown)].join('\n'),
			record.phpDoc,
			text.parents + ': ' + (record.parents || []).join(', '),
			text.implementations + ': ' + (record.implementations || []).join(', '),
			...(record.constants || []).map(item => item.declaringType + '::' + item.name + (item.value !== null ? ' = ' + item.value : '') + '\n' + item.phpDoc),
			...(record.methods || []).map(item => item.signature + '\n' + item.phpDoc),
			...(record.implementationDetails || []).map(item => [item.id, item.phpDoc, item.constructor?.signature || '',
				...(item.methods || []).map(method => method.signature + '\n' + method.phpDoc)].join('\n\n'))
		];
		return values.filter(Boolean).join('\n\n');
	}
	const allFields = exportOptions.fields.map(field => field.key);
	const formats = {
		json: { key: 'copyRecord', fields: allFields, render: (rows, single) => JSON.stringify(single ? rows[0] : rows, null, 2) },
		names: { key: 'copyInterface', fields: ['id'], render: rows => rows.map(row => row.id).join('\n') },
		imports: { key: 'copyUse', fields: ['id'], render: rows => rows.map(row => 'use ' + row.id + ';').join('\n') },
		service: { key: 'copyService', fields: ['service'], render: rows => rows.map(row => row.service).filter(Boolean).join('\n') },
		implementations: { key: 'copyImplementations', fields: ['id', 'implementations'], render: rows => rows.map(row => [row.id, ...row.implementations].join('\n')).join('\n\n') },
		signatures: { key: 'copySignatures', fields: ['id', 'methods'], render: rows => rows.map(row => [row.id, ...row.methods.map(method => method.signature)].join('\n')).join('\n\n') },
		documentation: { key: 'copyDocumentation', fields: ['id','module','file','phpDoc','parents','implementations','constants','methods','implementationDetails'], render: rows => rows.map(documentation).join('\n\n') }
	};
	async function clipboard(value) {
		if (!alive() || typeof value !== 'string' || value === '') throw new Error(text.copyFailed);
		await navigator.clipboard.writeText(value);
		if (!alive()) return false;
		report(text.copied);
		return true;
	}
	async function copy(ids, format, single = false, current = alive) {
		try {
			const definition = formats[format];
			const records = await request('copy', {}, { selectedRowIds: ids, fields: definition.fields });
			if (!Array.isArray(records) || records.length !== new Set(ids).size) throw new Error(text.copyFailed);
			if (!current()) return false;
			return await clipboard(definition.render(records, single));
		} catch (error) {
			if (alive()) report(error?.message === text.denied || error?.message === text.export_too_large ? error.message : text.copyFailed);
			return false;
		}
	}
	try {
		const g = await import(new URL(gridUrl, document.baseURI).href);
		if (!alive()) return;
		const d = await import(new URL(dialogUrl, document.baseURI).href);
		if (!alive()) return;
		function button(label, icon, handler) {
			const control = el('button', label, 'mg-button');
			control.type = 'button';
			if (icon) g.addControlIcon(control, icon);
			control.addEventListener('click', handler);
			return control;
		}
		function copyButton(value, label) {
			const control = button(label, 'copy', async () => {
				try {
					if (await clipboard(value)) control.textContent = text.copied;
				} catch (_) {
					control.textContent = text.copyFailed;
					report(text.copyFailed);
				}
			});
			control.setAttribute('aria-live', 'polite');
			return control;
		}
		function copyMore(ids) {
			const form = el('div');
			const label = el('label', text.copyFormat);
			const select = el('select', null, 'mg-select');
			for (const key of ['names','imports','implementations','signatures','documentation']) {
				const option = el('option', text[formats[key].key]);
				option.value = key;
				select.appendChild(option);
			}
			label.appendChild(select);
			form.appendChild(label);
			copyDialog?.destroy();
			copyDialog = d.createStandardDialog(null, {
				id: root.id + '-copy', title: text.moreCopy, content: form, strings: { close: text.close, closeDialog: text.close },
				closeButtonPlugin: { label: text.close, ariaLabel: text.close },
				statusPlugin: { renderEmpty: false }, buttons: [{
					key: 'copy', label: text.copySelection, primary: true,
					action: async () => {
						const dialog = copyDialog;
						const success = await copy(ids, select.value, false, () => alive() && copyDialog === dialog && dialog.getState().open);
						if (alive() && copyDialog === dialog) {
							if (success) dialog.close();
							else dialog.execute('setStatus', { type: 'error', message: status.textContent });
						}
					}
				}]
			});
			copyDialog.init();
			copyDialog.open();
		}
		const unknown = value => value === null || value === '' || value === undefined ? text.unknown : value;
		const assignedService = row => row.registered ? unknown(row.service) : text.notRegistered;
		const yesNo = value => value ? strings.yesLabel : strings.noLabel;
		function typeLinks(types, searchable) {
			const node = el('div');
			const allowed = new Set(searchable || []);
			(types || []).forEach((name, index) => {
				if (index > 0) node.append(document.createElement('br'));
				if (!allowed.has(name)) {
					// Native or external types are metadata, not selectable inventory records.
					node.append(document.createTextNode(name));
					return;
				}
				const link = el('a', name);
				link.href = '#' + root.id;
				link.title = strings.search + ': ' + name;
				link.addEventListener('click', event => {
					event.preventDefault();
					event.stopPropagation();
					grid.execute('clearFilters');
					grid.execute('setSearch', name);
				});
				node.appendChild(link);
			});
			return node;
		}
		function definition(fields) {
			const table = el('table', null, 'mg-row-detail-info-table');
			const body = el('tbody');
			for (const [label, value] of fields) {
				const row = el('tr');
				const header = el('th', label instanceof Node ? null : label);
				header.scope = 'row';
				if (label instanceof Node) header.appendChild(label);
				const entry = el('td', value instanceof Node ? null : value);
				if (value instanceof Node) entry.appendChild(value);
				row.append(header, entry);
				body.appendChild(row);
			}
			table.appendChild(body);
			return table;
		}
		function block(doc) {
			const node = el('div', null, 'mg-row-detail-doc');
			if (!doc) {
				node.appendChild(el('p', text.noDocumentation));
				return node;
			}
			const prose = [];
			const tags = [];
			let active = null;
			for (const line of doc.split('\n')) {
				// PHPDoc block tags start on their own line. Keep multiline
				// expressions and descriptions with their original tag.
				const match = line.match(/^[ \t]*(@[A-Za-z][\w\\:-]*)(?:[ \t]+(.*))?$/);
				if (match) {
					active = [match[1], match[2] || ''];
					tags.push(active);
				} else if (active) {
					active[1] += '\n' + line;
				} else {
					prose.push(line);
				}
			}
			const description = prose.join('\n').trim();
			if (description) node.appendChild(el('p', description, 'mg-row-detail-doc-prose'));
			if (tags.length) node.appendChild(definition(tags.map(([tag, value]) => [el('code', tag), value.trim()])));
			return node;
		}
		function heading(label) { return el('h4', label); }
		function copyActions(...buttons) {
			const group = el('div', null, 'mg-inline-buttons');
			group.append(...buttons);
			return group;
		}
		function methodView(method, searchable) {
			const element = el('details', null, 'mg-row-detail-method');
			const summary = el('summary');
			summary.appendChild(el('code', method.signature));
			const body = el('div', null, 'mg-row-detail-method-body');
			const fields = [[text.declaringType, typeLinks([method.declaringType], searchable)], [text.deprecated, yesNo(method.deprecated)]];
			if (Array.isArray(method.contracts)) {
				fields.splice(1, 0, [text.interfaceContracts, method.contracts.length
					? typeLinks(method.contracts.map(contract => contract.id), searchable) : text.noInterfaceContracts]);
			}
			body.appendChild(definition(fields));
			const inherited = (method.contracts || []).filter(contract => contract.phpDoc);
			if (method.phpDoc || !inherited.length) body.appendChild(block(method.phpDoc));
			if (inherited.length) {
				body.appendChild(heading(text.inheritedDocumentation));
				for (const contract of inherited) {
					body.append(typeLinks([contract.id], searchable), block(contract.phpDoc));
				}
			}
			const actions = copyActions(copyButton(method.signature, text.copySignatures));
			if (method.phpDoc) actions.appendChild(copyButton(method.phpDoc, text.copyDocumentation));
			if (inherited.length) {
				const documentation = inherited.length === 1 ? inherited[0].phpDoc
					: inherited.map(contract => contract.id + '\n' + contract.phpDoc).join('\n\n');
				actions.appendChild(copyButton(documentation, text.copyInheritedDocumentation));
			}
			if (method.inContract === false) body.appendChild(el('p', text.additionalMethod));
			body.appendChild(actions);
			element.append(summary, body);
			return element;
		}
		function methodList(methods, searchable) {
			const container = el('div');
			for (const method of methods || []) container.appendChild(methodView(method, searchable));
			if (!(methods || []).length) container.appendChild(el('p', strings.noRecords));
			return container;
		}
		function implementationDetails(data) {
			const node = el('div');
			node.append(definition([[text.id, data.id], [text.module, unknown(data.module)], [text.file, unknown(data.file)],
				[text.parents, typeLinks(data.parents, data.interfaceLinks)], [text.implementations, typeLinks(data.interfaces, data.interfaceLinks)]]), block(data.phpDoc));
			if (data.constructor) node.append(heading(text.constructor), methodView(data.constructor, data.interfaceLinks));
			node.append(heading(text.methods), methodList(data.methods, data.interfaceLinks));
			return node;
		}
		function renderImplementations(context) {
			const node = el('div');
			for (const name of context.payload.implementations || []) {
				const entry = context.entry?.childEntries?.[name];
				const expanded = entry?.expanded === true;
				const toggle = button(name, expanded ? 'chevron-down' : 'chevron-right', () =>
					context.grid.execute('toggleDetailChild', { rowId: context.rowId, row: context.row, childId: name, parentPath: [name], level: 2 }));
				toggle.setAttribute('aria-expanded', String(expanded));
				toggle.dataset.mgFocusKey = 'class-' + name;
				const item = el('section', null, 'mg-row-detail-list-item');
				item.appendChild(toggle);
				if (expanded) {
					if (entry.status === 'loaded') item.appendChild(implementationDetails(entry.payload));
					else item.appendChild(el('p', entry.status === 'error' ? text.loadFailed : strings.loadingDetail));
				}
				node.appendChild(item);
			}
			if (!(context.payload.implementations || []).length) node.appendChild(el('p', strings.noRecords));
			return node;
		}
		function renderDetail(context) {
			const data = context.payload;
			const root = el('div');
			root.append(heading(data.id));
			root.append(g.createRowDetailSections(context, [
				{ key: 'overview', label: text.overview, render: () => {
					const node = el('div');
					const fields = [[text.id, data.id]];
					if (data.parents?.length) fields.push([text.parents, typeLinks(data.parents, data.interfaceLinks)]);
					fields.push([text.module, unknown(data.module)], [text.namespace, unknown(data.namespace)],
						[text.file, unknown(data.file)], [text.deprecated, yesNo(data.deprecated)]);
					node.append(definition(fields), block(data.phpDoc));
					const actions = copyActions(copyButton(data.id, text.copyInterface), copyButton('use ' + data.id + ';', text.copyUse));
					if (data.phpDoc) actions.appendChild(copyButton(data.phpDoc, text.copyDocumentation));
					node.appendChild(actions);
					return node;
				} },
				{ key: 'methods', label: text.methods, render: () => {
					const node = methodList(data.methods, data.interfaceLinks);
					if (data.methods.length) node.prepend(copyButton(data.methods.map(method => method.signature).join('\n'), text.copySignatures));
					return node;
				} },
				{ key: 'inheritance', label: text.constants, render: () => {
					const node = el('div');
					for (const item of data.constants || []) node.append(el('code', item.name + (item.value !== null ? ' = ' + item.value : ' (' + text.unknown + ')')),
						definition([[text.declaringType, typeLinks([item.declaringType], data.interfaceLinks)]]), block(item.phpDoc));
					if (!(data.constants || []).length) node.appendChild(el('p', strings.noRecords));
					return node;
				} },
				{ key: 'implementations', label: text.implementations, render: () => renderImplementations(context) },
				{ key: 'container', label: text.container, render: () => {
					const node = el('div');
					node.append(definition([[text.registered, yesNo(data.registered)], [text.service, assignedService(data)]]),
						el('p', text.registrationHint));
					if (data.service) node.appendChild(copyButton(data.service, text.copyService));
					return node;
				} }
			], text.sections));
			return root;
		}
		const actions = { name: 'servicesActions', layoutContributions: [{ zone: 'toolbar', order: 5, render() {
			const wrapper = el('div', null, 'mg-inline-buttons');
			wrapper.appendChild(button(strings.reload, 'arrow-clockwise', () => grid.reload({ page: 1 })));
			return wrapper;
		} }] };
		const adapter = new g.AjaxAdapter({
			url: endpoints.list, method: 'GET', headers, fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal },
			mapRequest(request) {
				const filters = grid.getState().filters || {};
				return { page: request.page, pageSize: request.pageSize, search: request.search,
					sort: request.sortKey || 'name', direction: request.sortDirection || 'asc',
					...Object.fromEntries(Object.entries(filters).map(([key,value]) => ['filters[' + key + ']', value])) };
			},
			mapResponse(response) {
				if (response?.ok !== true || !Array.isArray(response.data?.rows) || !Number.isInteger(response.data.total))
					throw new Error(text.loadFailed);
				return { rows: response.data.rows, total: response.data.total };
			}
		});
		const option = (value, label) => ({ value, label });
		const all = (key, values) => [option('', text[key]), ...values.map(value => option(value, value))];
		const pair = (key, positive, negative, visibility = 'always') => ({
			key, label: text[key], type: 'select', visibility,
			options: [option('', text[key] + ': ' + text.all), option('1', text[positive]), option('0', text[negative])]
		});
		const column = (key, width, visible = true, render = undefined) => ({
			key, label: text[key], width, visible, headerMenu: { defaultSortKey: key, sortOptions: [{ key, label: text[key] }] },
			...(render ? { render } : {})
		});
		const labelColumn = (value) => g.createCellLabel(unknown(value));
		grid = new g.ModularGrid(root.querySelector('[data-grid]'), {
			strings, adapter,
			layout: { type: 'stack', children: [{type:'zone',key:'toolbar'}, {type:'zone',key:'filters'}, {type:'view',key:'main',className:'mg-admin-table-view'}, {type:'zone',key:'footerInfo'}] },
			dataMode: 'server', server: { searchDebounceMs: 220, watchStateKeys: ['query','filters'] },
			features: { paging: false }, pageSize: 50, sort: { key: 'name', direction: 'asc' },
			plugins: [actions, g.SearchPlugin, g.CompactFiltersPlugin, g.HeaderMenuPlugin, g.ColumnVisibilityPlugin,
				g.ResetPlugin, g.InfoPlugin, g.ActionStatusPlugin, g.RowActionsPlugin, g.RowDetailPlugin, g.SelectionPlugin,
				g.BulkActionsPlugin, g.ExportPlugin, g.InfiniteScrollPlugin],
			pluginOptions: {
				search: { zone: 'toolbar', order: 10, label: strings.search, placeholder: text.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query','filters','columns','detailView','selection'] },
				compactFilters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: strings.clearFilters,
					initialValues: { scope: 'preferred' }, fields: [
					{ key: 'scope', label: text.scope, type: 'select', visibility: 'always', defaultValue: 'all', emptyValue: 'all',
						options: [option('preferred', text.preferredInterfaces), option('all', text.allInterfaces), option('container', text.containerInterfaces)] },
					{ key: 'module', label: text.module, type: 'select', visibility: 'always', options: all('allModules', options.modules) },
					{ key: 'namespace', label: text.namespace, type: 'select', visibility: 'optional', options: all('allNamespaces', options.namespaces) },
					pair('implementations','hasImplementations','noImplementations'),
					pair('documented','hasDocumentation','noDocumentation'),
					pair('inherited','hasParents','noParents','optional'),
					pair('deprecated','deprecatedYes','deprecatedNo','optional'),
					{ key: 'methodCount', label: text.methodCount, type: 'number', visibility: 'optional', min: 0, step: 1, placeholder: text.methodCount }
				] },
				columnVisibility: { zone: '' },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				rowDetail: {
					rowIdKey: 'id', clearOnDataReload: true, clearOnAppend: false, cache: false,
					fullscreen: { label: text.fullscreen, exitLabel: text.exitFullscreen,
						unavailableLabel: text.fullscreenUnavailable, onError: () => report(text.fullscreenFailed) },
					asyncDetail: {
						load: context => request('detail', { id: context.rowId }),
						loadChildDetail: context => request('implementation', { id: context.rowId, class: context.childId }),
						render: renderDetail,
						renderError: () => el('p', text.loadFailed)
					}
				},
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }] },
					items: Object.entries(formats).filter(([key]) => key !== 'service' && key !== 'json').map(([key, config]) => ({
						key: 'copy-' + key, group: key === 'json' ? 'export' : 'copy', icon: 'copy', label: text[config.key],
						onClick: context => copy([context.row.id], key, true)
					})).concat([{ key:'copy-service', group:'copy', icon:'copy', label:text.copyService,
						isVisible: context => !!context.row.service, onClick: context => copy([context.row.id], 'service', true) }, { key:'copy-json', group:'export', icon:'copy', label:text.copyRecord, onClick: context => copy([context.row.id], 'json', true) }])
				},
				selection: { rowIdKey: 'id', showSummary: false, selectPageLabel: text.selectLoaded, rowLabel: row => strings.selected + ': ' + row.id },
				bulkActions: { zone: 'toolbar', order: 30, rowIdKey: 'id', items: [
					{ key: 'copy-selection', label: text.copySelection, successLabel: text.copied, icon: 'copy', requiresLoadedRows: false,
						onClick: context => copy(context.selectedRowIds, 'json') },
					{ key: 'copy-more', label: text.moreCopy, icon: 'three-dots', requiresLoadedRows: false,
						onClick: context => copyMore([...context.selectedRowIds]) },
					{ key: 'clear-selection', label: text.clearSelection, icon: 'x-circle-fill', command: 'clearSelection' }
				] },
				export: { ...exportOptions, zone: 'toolbar', order: 100, buttonLabel: strings.export,
					defaultScope: 'selected', scopes: [option('selected', text.scopeSelected), option('filtered', text.scopeFiltered), option('all', text.scopeAll)].map(item => ({ key: item.value, label: item.label })),
					defaultFields: ['id','module','phpDoc','methods','parents','constants','implementations'],
					labels: { formatTab: text.format, dataTab: text.data, fieldsTab: text.fields, run: strings.export,
						working: text.exportWorking, failed: text.export_failed, noFields: text.export_no_fields, noSelection: strings.noSelection },
					onExport: download },
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' }
			},
			columns: [
				{ key: 'name', label: text.name, width: 265, headerMenu: { defaultSortKey: 'name', sortOptions: [{key:'name',label:text.name},{key:'id',label:text.id}] },
					render(value,row,column,grid) {
						const label = g.createCellLabel(value, { icon: 'diagram-3' });
						label.title = row.id;
						return label;
					} },
				column('description', 320), column('module', 160, true, labelColumn),
				column('registered', 135, true, yesNo), column('service', 190, true, (value, row) => g.createCellLabel(assignedService(row))),
				column('implementationCount', 110), column('methodCount', 100),
				column('documented', 120, true, yesNo), column('id', 330, false), column('namespace', 300, false),
				column('constantCount', 100, false),
				column('deprecated', 105, false, yesNo), column('file', 260, false, labelColumn)
			]
		});
		grid.on('data:error', event => {
			if (!alive()) return;
			if (event.status === 401 || event.status === 403) {
				grid.execute('clearDetailRow');
				grid.execute('clearSelection');
				copyDialog?.close();
				report(text.denied);
			} else report(text.loadFailed);
		});
		await grid.init();
	} catch (error) {
		if (alive()) { report(text.loadFailed); grid?.destroy(); copyDialog?.destroy(); }
	}
})();
</script>
