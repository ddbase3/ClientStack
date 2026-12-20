<?php
$this->loadBricks('Display');
$strings = $this->getBricks('clientstack_modulargrid');
$this->loadBricks('JobsAdminDisplay');
$text = $this->getBricks('jobsadmindisplay');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
$jobsAdminId = 'clientstack-jobs-' . bin2hex(random_bytes(6));
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($this->_['modularGridCssUrl'], ENT_QUOTES); ?>" />
<h3><?php echo htmlspecialchars($text['headline'], ENT_QUOTES); ?></h3>
<div id="<?php echo $jobsAdminId; ?>">
	<div data-jobs-grid></div>
	<span data-jobs-status></span>
</div>
<script>
	(async function() {
		const root = document.getElementById(<?php echo json_encode($jobsAdminId, $jsonFlags); ?>);
		if(!root || root.dataset.initialized === '1') return;
		root.dataset.initialized = '1';

		const {
			ModularGrid, AjaxAdapter, SearchPlugin, ResetPlugin, HeaderMenuPlugin,
			ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin, ActionStatusPlugin,
			addControlIcon, createCellLabel, createCellPill, createStatusPill,
			createCellStepper, createCellSwitch
		} = await import(<?php echo json_encode($this->_['modularGridJsUrl'], $jsonFlags); ?>);
		if(!root.isConnected) return;

		const strings = <?php echo json_encode($strings, $jsonFlags); ?>;
		const text = <?php echo json_encode($text, $jsonFlags); ?>;
		const endpoint = <?php echo json_encode($this->_['endpoint'], $jsonFlags); ?>;
		const csrf = <?php echo json_encode($this->_['csrf'], $jsonFlags); ?>;
		const min = <?php echo (int)$this->_['prioMin']; ?>;
		const max = <?php echo (int)$this->_['prioMax']; ?>;
		const configGroup = <?php echo json_encode($this->_['configGroup'], $jsonFlags); ?>;
		const status = root.querySelector('[data-jobs-status]');
		const reload = document.createElement('button');
		reload.type = 'button';
		reload.className = 'mg-button';
		reload.textContent = text.reload;
		addControlIcon(reload, 'arrow-clockwise');
		const meta = document.createElement('span');
		meta.className = 'mg-info';
		meta.textContent = text.config_group + ': ' + configGroup;
		let mutation = null;
		let disposed = false;

		function showStatus(message, tone) {
			status.replaceChildren(createStatusPill(message, tone));
		}

		function showTimestamp(timestamp) {
			const date = new Date(timestamp);
			if(!Number.isNaN(date.getTime())) {
				meta.textContent = text.config_group + ': ' + configGroup + ' | ' + text.updated + ': ' + date.toLocaleString();
			}
		}

		// Only the existing job endpoint changes domain configuration. The grid
		// keeps the last confirmed row until the server has accepted the write.
		async function save(row, action, field, value) {
			if(disposed || mutation || grid.getState().data.loading) return;
			const controller = new AbortController();
			mutation = controller;
			reload.disabled = true;
			showStatus(text.saving, 'running');
			let denied = false;
			try {
				const body = new URLSearchParams({ action, job: row.jobKey, value: String(value), csrf });
				const response = await fetch(endpoint, {
					method: 'POST',
					headers: { Accept: 'application/json' },
					credentials: 'same-origin',
					body,
					signal: controller.signal
				});
				denied = response.status === 401 || response.status === 403;
				if(!response.ok) throw new Error(text.save_failed);
				const payload = await response.json();
				if(disposed || controller.signal.aborted) return;
				const changed = payload?.data?.job;
				const valid = field === 'active' ? typeof changed?.active === 'boolean'
					: Number.isInteger(changed?.priority) && changed.priority >= min && changed.priority <= max;
				if(payload?.status !== 'ok' || changed?.jobKey !== row.jobKey || !valid) {
					throw new Error(text.save_failed);
				}
				const flag = field === 'active' ? 'hasActiveConfig' : 'hasPriorityConfig';
				const rows = grid.getState().data.rows.map(item => item.jobKey === row.jobKey
					? { ...item, [field]: changed[field], [flag]: true } : item);
				mutation = null;
				grid.setState({ data: { rows } });
				showTimestamp(payload.timestamp);
				showStatus(text.saved, 'success');
			} catch(error) {
				if(!disposed && !controller.signal.aborted) {
					showStatus(text.save_failed, 'error');
				}
			} finally {
				mutation = null;
				if(!disposed) {
					reload.disabled = false;
					// Recheck read permission through the same list operation on denial.
					if(denied) await grid.reload();
				}
			}
		}

		const adapter = new AjaxAdapter({
			url: endpoint,
			headers: { Accept: 'application/json' },
			fetchOptions: { cache: 'no-store', credentials: 'same-origin' },
			// The fixed list action is already part of the resolved endpoint.
			mapRequest: () => ({}),
			mapResponse(payload) {
				if(payload?.status !== 'ok' || !Array.isArray(payload.data?.jobs)) {
					throw new Error(text.load_failed);
				}
				return { rows: payload.data.jobs, total: payload.data.jobs.length };
			}
		});
		const actions = {
			name: 'jobAdminActions',
			layoutContributions: [
				{ zone: 'toolbar', order: 5, render: () => reload },
				{ zone: 'footerInfo', order: 30, render: () => meta }
			]
		};
		const grid = new ModularGrid(root.querySelector('[data-jobs-grid]'), {
			strings,
			adapter,
			layout: {
				type: 'stack',
				children: [
					{ type: 'zone', key: 'toolbar' },
					{ type: 'view', key: 'main', className: 'mg-admin-table-view' },
					{ type: 'zone', key: 'footerInfo' }
				]
			},
			// The authorized list already contains the complete job inventory.
			features: { paging: false },
			plugins: [actions, SearchPlugin, ResetPlugin, HeaderMenuPlugin,
				ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin, ActionStatusPlugin],
			pluginOptions: {
				search: { zone: 'toolbar', order: 10, label: strings.search, placeholder: text.search_placeholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'columns'] },
				columnVisibility: { zone: '' },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }] }
				},
				info: { zone: 'footerInfo', order: 10 },
				actionStatus: { zone: 'footerInfo', order: 20, element: status }
			},
			columns: [
				{
					key: 'short', label: text.job, width: 430,
					headerMenu: {
						defaultSortKey: 'short',
						sortOptions: [{ key: 'short', label: text.job }, { key: 'jobKey', label: text.job_key }]
					},
					render(value, row) {
						const cell = document.createElement('div');
						cell.title = row.class;
						const key = document.createElement('small');
						key.textContent = row.jobKey;
						cell.append(createCellLabel(value, { icon: 'clock' }), document.createElement('br'), key);
						return cell;
					}
				},
				{
					key: 'priority', label: text.priority, width: 155,
					render: (value, row) => createCellStepper(value, {
						min, max,
						label: text.priority + ': ' + row.short,
						decrementLabel: text.decrease + ': ' + row.short,
						incrementLabel: text.increase + ': ' + row.short,
						focusKey: 'job-priority-' + row.jobKey,
						onChange: next => save(row, 'prio', 'priority', next)
					})
				},
				{
					key: 'active', label: text.active, width: 125,
					render: (value, row) => createCellSwitch(value, {
						label: text.active + ': ' + row.short,
						focusKey: 'job-active-' + row.jobKey,
						onChange: next => save(row, 'set_active', 'active', next ? 1 : 0)
					})
				},
				{
					key: 'hasActiveConfig', label: text.config, width: 350,
					headerMenu: {
						defaultSortKey: 'hasActiveConfig',
						sortOptions: [{ key: 'hasActiveConfig', label: text.active }, { key: 'hasPriorityConfig', label: text.priority }]
					},
					render(value, row) {
						const pills = document.createElement('span');
						pills.className = 'mg-cell-pills';
						for(const [label, configured] of [[text.active, value], [text.priority, row.hasPriorityConfig]]) {
							pills.appendChild(createCellPill(label + ': ' + (configured ? text.configured : text.default_value), {
								tone: configured ? 'success' : 'neutral'
							}));
						}
						return pills;
					}
				}
			]
		});
		reload.addEventListener('click', () => {
			if(!mutation && !disposed) {
				status.replaceChildren();
				grid.reload();
			}
		});
		grid.on('data:loading', () => { reload.disabled = true; });
		grid.on('data:loaded', ({ result }) => {
			reload.disabled = Boolean(mutation);
			showTimestamp(result.payload.timestamp);
		});
		grid.on('data:error', () => { reload.disabled = Boolean(mutation); });
		const panel = root.closest('[data-base3-tab-panel]');
		if(panel) panel.addEventListener('base3:tab-control:unload', () => {
			disposed = true;
			mutation?.abort();
			grid.destroy();
		}, { once: true });
		await grid.init();
	})();
</script>
