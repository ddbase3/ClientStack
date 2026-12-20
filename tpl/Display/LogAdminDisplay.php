<?php
$this->loadBricks('Display');
$strings = $this->getBricks('clientstack_modulargrid');
$text = $this->getBricks('clientstack_log_admin');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
$logAdminId = 'clientstack-log-' . bin2hex(random_bytes(6));
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($this->_['modularGridCssUrl'], ENT_QUOTES); ?>" />
<h3><?php echo htmlspecialchars($text['title'], ENT_QUOTES); ?></h3>
<div id="<?php echo $logAdminId; ?>"></div>
<script>
	(async function() {
		const root = document.getElementById(<?php echo json_encode($logAdminId, $jsonFlags); ?>);
		if(!root || root.dataset.initialized === '1') return;
		root.dataset.initialized = '1';

		const {
			ModularGrid, AjaxAdapter, SearchPlugin, ResetPlugin, HeaderMenuPlugin,
			ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin, AutoRefreshPlugin,
			createIconControl, createStatusPill
		} = await import(<?php echo json_encode($this->_['modularGridJsUrl'], $jsonFlags); ?>);
		if(!root.isConnected) return;

		const strings = <?php echo json_encode($strings, $jsonFlags); ?>;
		const text = <?php echo json_encode($text, $jsonFlags); ?>;
		const scope = document.createElement('select');
		scope.className = 'mg-select';
		scope.setAttribute('aria-label', text.scope);
		scope.dataset.mgFocusKey = 'log-scope';
		scope.appendChild(new Option(text.scope, ''));
		const scopeControl = createIconControl(scope, 'folder');

		const adapter = new AjaxAdapter({
			url: <?php echo json_encode($this->_['endpoint'], $jsonFlags); ?>,
			fetchOptions: { cache: 'no-store', credentials: 'same-origin' },
			// The link target service owns the fixed action; query data must not replace it.
			mapRequest: () => ({ scope: scope.value, num: 100 }),
			mapResponse(payload) {
				if(payload?.status !== 'ok' || !Array.isArray(payload.data?.logs) || !Array.isArray(payload.data?.scopes)) {
					throw new Error(text.loadFailed);
				}
				return { rows: payload.data.logs, total: payload.data.logs.length };
			}
		});

		// Scope is a domain control, not a second grid query or filter state.
		const scopeContribution = {
			name: 'logScope',
			layoutContributions: [{ zone: 'toolbar', order: 1, render: () => scopeControl }]
		};
		const grid = new ModularGrid(root, {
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
			// Search and sorting cover the complete bounded tail in memory. Search text
			// does not leave the browser; the logger remains the owner of the tail.
			features: { paging: false },
			sort: { key: 'timestamp', direction: 'desc' },
			plugins: [scopeContribution, AutoRefreshPlugin, SearchPlugin, ResetPlugin,
				HeaderMenuPlugin, ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin],
			pluginOptions: {
				autoRefresh: { zone: 'toolbar', order: 5, statusZone: 'footerInfo', interval: 3000, autoStart: true },
				search: { zone: 'toolbar', order: 10, label: strings.search, placeholder: text.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'columns'] },
				columnVisibility: { zone: '' },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }] }
				},
				info: { zone: 'footerInfo', order: 10 }
			},
			columns: [
				{ key: 'timestamp', label: text.timestamp, width: 180 },
				{ key: 'scope', label: text.scope, width: 180 },
				{
					key: 'level', label: text.level, width: 130,
					render: value => createStatusPill(String(value).toUpperCase(), value)
				},
				{ key: 'log', label: text.message, width: 660 }
			]
		});

		grid.on('data:loaded', ({ result }) => {
			const data = result.payload.data;
			const choices = data.scopes.length ? data.scopes : [''];
			const currentChoices = Array.from(scope.options, option => option.value);
			if(JSON.stringify(choices) !== JSON.stringify(currentChoices)) {
				scope.replaceChildren(...choices.map(value => new Option(value || text.scope, value)));
			}
			scope.value = data.scope || '';
		});
		scope.addEventListener('change', () => grid.reload());
		const panel = root.closest('[data-base3-tab-panel]');
		if(panel) panel.addEventListener('base3:tab-control:unload', () => grid.destroy(), { once: true });
		await grid.init();
	})();
</script>
