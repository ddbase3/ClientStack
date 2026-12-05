<?php
$this->loadBricks('Display');
$strings = $this->getBricks('clientstack_modulargrid');
$text = $this->getBricks('clientstack_services_admin');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($this->_['modularGridCssUrl'], ENT_QUOTES); ?>" />
<h3><?php echo htmlspecialchars($text['title'], ENT_QUOTES); ?></h3>
<div id="services-admin-grid"></div>
<script>
	(async function() {
		const root = document.getElementById('services-admin-grid');
		if(!root || root.dataset.initialized === '1') return;
		root.dataset.initialized = '1';

		const {
			ModularGrid,
			ArrayAdapter,
			SearchPlugin,
			ResetPlugin,
			HeaderMenuPlugin,
			ColumnVisibilityPlugin,
			RowActionsPlugin,
			InfoPlugin,
			createCellLabel
		} = await import(<?php echo json_encode($this->_['modularGridJsUrl'], $jsonFlags); ?>);
		if(!root.isConnected) return;

		const strings = <?php echo json_encode($strings, $jsonFlags); ?>;
		const text = <?php echo json_encode($text, $jsonFlags); ?>;
		const grid = new ModularGrid(root, {
			strings,
			adapter: new ArrayAdapter(<?php echo json_encode($this->_['services'], $jsonFlags); ?>),
			layout: {
				type: 'stack',
				children: [
					{ type: 'zone', key: 'toolbar' },
					{ type: 'view', key: 'main', className: 'mg-admin-table-view' },
					{ type: 'zone', key: 'footerInfo' }
				]
			},
			features: { paging: false },
			sort: { key: 'interface', direction: 'asc' },
			plugins: [SearchPlugin, ResetPlugin, HeaderMenuPlugin, ColumnVisibilityPlugin, RowActionsPlugin, InfoPlugin],
			pluginOptions: {
				search: { zone: 'toolbar', order: 10, label: strings.search, placeholder: text.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'columns'] },
				columnVisibility: { zone: '' },
				rowActions: {
					headerMenu: {
						enabled: true,
						items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }]
					}
				},
				info: { zone: 'footerInfo', order: 10 }
			},
			columns: [
				{
					key: 'interface',
					label: text.identifier,
					width: 420,
					render: value => createCellLabel(value, { icon: 'diagram-3' })
				},
				{
					key: 'service',
					label: text.implementation,
					width: 540,
					render: value => createCellLabel(value)
				}
			]
		});

		const panel = root.closest('[data-base3-tab-panel]');
		if(panel) {
			panel.addEventListener('base3:tab-control:unload', () => grid.destroy(), { once: true });
		}

		await grid.init();
	})();
</script>
