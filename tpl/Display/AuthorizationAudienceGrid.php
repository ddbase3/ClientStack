<?php
$strings = (array)$this->_['gridStrings'];
$rootId = 'clientstack-' . $gridKind . 's-' . bin2hex(random_bytes(6));
?>
<link rel="stylesheet" href="<?php echo $esc((string)$this->_['modularGridCssUrl']); ?>">
<link rel="stylesheet" href="<?php echo $esc((string)$this->_['modularDialogCssUrl']); ?>">
<link rel="stylesheet" href="<?php echo $esc((string)$this->_['modularSelectCssUrl']); ?>">
<section id="<?php echo $rootId; ?>" data-base3-display="authorization<?php echo $gridKind; ?>sdisplay">
	<h3><?php echo $esc($t('page_title')); ?></h3>
	<p><?php echo $esc($t('page_description')); ?></p>
	<div data-<?php echo $gridKind; ?>-grid></div>
	<span data-<?php echo $gridKind; ?>-status></span>
	<div data-<?php echo $gridKind; ?>-rows hidden><?php echo $esc(json_encode($gridRows, $jsonFlags)); ?></div>
</section>
<script>
	(async function() {
		const root = document.getElementById(<?php echo json_encode($rootId, $jsonFlags); ?>);
		if (!root || root.dataset.initialized === '1') return;
		root.dataset.initialized = '1';
		const [{ ModularGrid, ArrayAdapter, SearchPlugin, FiltersPlugin, ResetPlugin,
			HeaderMenuPlugin, ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin, ActionStatusPlugin,
			addControlIcon, createCellLabel, createCellPills, createStatusPill }, { createStandardDialog }] = await Promise.all([
			import(<?php echo json_encode($this->_['modularGridJsUrl'], $jsonFlags); ?>),
			import(<?php echo json_encode($this->_['modularDialogJsUrl'], $jsonFlags); ?>)
		]);
		if (!root.isConnected) return;
		const kind = <?php echo json_encode($gridKind, $jsonFlags); ?>;
		const text = <?php echo json_encode($translations, $jsonFlags); ?>;
		const strings = <?php echo json_encode($strings, $jsonFlags); ?>;
		const endpoint = <?php echo json_encode($endpoint, $jsonFlags); ?>;
		const csrf = <?php echo json_encode($csrf, $jsonFlags); ?>;
		const assignmentTypes = <?php echo json_encode($kinds, $jsonFlags); ?>;
		const field = suffix => 'base3_' + kind + '_' + suffix;
		const selector = suffix => '[data-' + kind + '-' + suffix + ']';
		const status = root.querySelector(selector('status'));
		const initialData = root.querySelector(selector('rows'));
		const adapter = new ArrayAdapter(JSON.parse(initialData.textContent));
		initialData.remove();
		const controls = [];
		let request = null;
		let dialog = null;
		let disposed = false;
		let denied = false;

		function showStatus(message, tone) {
			status.replaceChildren(createStatusPill(message, tone));
		}

		function updateControls() {
			for (const control of controls) control.disabled = Boolean(request || dialog || disposed || denied);
		}

		function toolbarButton(label, icon, onClick, primary = false) {
			const button = document.createElement('button');
			button.type = 'button';
			button.className = primary ? 'mg-button base3-audience-primary' : 'mg-button';
			button.textContent = label;
			addControlIcon(button, icon);
			button.addEventListener('click', onClick);
			controls.push(button);
			return button;
		}

		async function loadHtml(body = null, saving = false) {
			if (disposed || denied || request) throw new Error(text.load_failed);
			const controller = new AbortController();
			request = controller;
			updateControls();
			try {
				const response = await fetch(endpoint, {
					method: body ? 'POST' : 'GET', body,
					credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
					headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }
				});
				if (disposed || controller.signal.aborted) throw new DOMException('Aborted', 'AbortError');
				if (response.status === 401 || response.status === 403) {
					denied = true;
					adapter.setRows([]);
					grid.setState({ data: { rows: [], total: 0, error: text.access_denied } });
					showStatus(text.access_denied, 'denied');
					if (dialog) dialog.close({ force: true, source: 'denied' });
					throw new Error(text.access_denied);
				}
				if (!response.ok) throw new Error(saving ? text.save_failed : text.load_failed);
				const html = await response.text();
				if (disposed || controller.signal.aborted) throw new DOMException('Aborted', 'AbortError');
				return new DOMParser().parseFromString(html, 'text/html');
			} finally {
				request = null;
				updateControls();
			}
		}

		async function applyList(response) {
			const data = response.querySelector(selector('rows'));
			if (!data) throw new Error(text.load_failed);
			const rows = JSON.parse(data.textContent);
			if (!Array.isArray(rows)) throw new Error(text.load_failed);
			adapter.setRows(rows);
			await grid.reload();
		}

		async function reloadList() {
			if (request || dialog || disposed || denied) return;
			status.replaceChildren();
			try {
				await applyList(await loadHtml());
			} catch (error) {
				if (!disposed && !denied) showStatus(text.load_failed, 'error');
			}
		}

		async function openEditor({ row = null, title, action = 'edit', submitAction = 'save', submitLabel = text.save, successMessage = text.saved, readOnly = false }) {
			if (request || dialog || disposed || denied) return;
			try {
				const body = new URLSearchParams({ [field('action')]: action, [field('csrf')]: csrf });
				if (row) body.set(field('name'), row.name);
				const response = await loadHtml(body);
				const form = response.querySelector(selector('editor'));
				if (!form || (row && form.elements.namedItem(field('name'))?.value !== row.name) ||
					(!readOnly && form.elements.namedItem(field('action'))?.value !== submitAction)) throw new Error(text.load_failed);
				readOnly = readOnly || form.hasAttribute('data-readonly');
				const editor = document.importNode(form, true);
				const buttons = [{ key: 'cancel', label: readOnly ? text.close : text.cancel, action: 'close' }];
				if (!readOnly) buttons.push({ key: 'save', label: submitLabel, busyLabel: text.saving, primary: true, async: true,
					async action(instance) {
						if (!editor.reportValidity()) return;
						// ModularSelect stores the canonical user ID in a hidden field.
						for (const assignment of editor.querySelectorAll('[data-audience-list] > [data-audience-row]')) {
							if (assignment.dataset.kind === 'user' && !assignment.querySelector('[data-audience-number]').value.trim()) {
								throw new Error(text.user_select_required);
							}
						}
						instance.execute('clearStatus');
						const result = await loadHtml(new FormData(editor), true);
						if (disposed || denied) return;
						await applyList(result);
						showStatus(successMessage, 'success');
						instance.close({ source: 'save' });
					}
				});
				const current = createStandardDialog({
					size: 'wide', title,
					strings: { close: text.close, closeDialog: text.close_dialog },
					content: editor, closeOnBackdrop: false,
					statusPlugin: { renderEmpty: false }, buttons
				});
				dialog = current;
				current.on('beforeClose', event => {
					if (request && !event.detail.force) event.preventDefault();
				});
				current.on('afterClose', () => {
					window.BASE3AudienceEditor.unbindAll(editor);
					dialog = null;
					updateControls();
					queueMicrotask(() => current.destroy());
				});
				editor.addEventListener('submit', event => {
					event.preventDefault();
					if (!readOnly) current.execute('clickButton', 'save');
				});
				current.init().open();
				window.BASE3AudienceEditor.bindAll(editor);
				updateControls();
			} catch (error) {
				if (!disposed && !denied) showStatus(text.load_failed, 'error');
			}
		}

		const assignmentFields = [
			{ key: 'assignmentState', label: text.assignment_state, type: 'select', match: 'equals', options: [
				{ value: '', label: text.all_assignment_states },
				{ value: 'assigned', label: text.has_assignments },
				{ value: 'none', label: text.no_assignments }
			] },
			{ key: 'assignmentTypes', label: text.assignment_type, type: 'select', match: 'includes', options: [
				{ value: '', label: text.all_assignment_types },
				...assignmentTypes.map(value => ({ value, label: text['assignment_' + value] }))
			] }
		];
		const reload = toolbarButton(text.reload, 'arrow-clockwise', reloadList);
		<?php require $gridOptionsTemplate; ?>
		const actions = { name: kind + 'AdminActions', layoutContributions: [{
			zone: 'toolbar', order: 5, render() {
				const wrapper = document.createElement('div');
				wrapper.className = 'mg-inline-buttons';
				wrapper.append(...toolbar);
				return wrapper;
			}
		}] };
		const grid = new ModularGrid(root.querySelector(selector('grid')), {
			strings, adapter,
			layout: { type: 'stack', children: [
				{ type: 'zone', key: 'toolbar' },
				{ type: 'zone', key: 'filters' },
				{ type: 'view', key: 'main', className: 'mg-admin-table-view' },
				{ type: 'zone', key: 'footerInfo' }
			] },
			features: { paging: false },
			sort: { key: sortKey, direction: 'asc' },
			plugins: [actions, SearchPlugin, FiltersPlugin, ResetPlugin, HeaderMenuPlugin,
				ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin, ActionStatusPlugin],
			pluginOptions: {
				search: { zone: 'toolbar', order: 10, label: strings.search, placeholder: text.search_placeholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'filters', 'columns'] },
				filters: { zone: 'filters', showClearButton: false, fields },
				columnVisibility: { zone: '' },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }] },
					items: rowActions
				},
				info: { zone: 'footerInfo', order: 10 },
				actionStatus: { zone: 'footerInfo', order: 20, element: status }
			},
			columns
		});
		const panel = root.closest('[data-base3-tab-panel]');
		if (panel) panel.addEventListener('base3:tab-control:unload', () => {
			disposed = true;
			request?.abort();
			if (dialog) dialog.close({ force: true, source: 'unload' });
			grid.destroy();
		}, { once: true });
		await grid.init();
	})();
</script>
