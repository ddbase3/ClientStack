<?php declare(strict_types=1);

/**
 * Renders the real Interfaces template with deterministic test data.
 * The browser test supplies the AJAX responses; PHP inventory/authorization
 * behavior is independently covered by the service/display tests.
 */
// Render only when invoked directly by the CLI browser test, never during class discovery.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;

final class InterfacesGridBrowserFixture {

	private array $_;
	private array $bricks;

	public function __construct() {
		$this->bricks = parse_ini_file(dirname(__DIR__, 2) . '/lang/Display/en.ini', true);
		$fields = ['id','name','namespace','module','file','description','registered','service','implementationCount','methodCount','documented','deprecated','parents','constantCount','implementations','phpDoc','methods','constants','implementationDetails'];
		$this->_ = [
			'options' => ['modules' => ['CoreFoundation'], 'namespaces' => ['Base3\\CoreFoundation\\Api']],
			'exportOptions' => [
				'exporters' => [['name' => 'jsonreportexporter', 'label' => 'JSON']],
				'defaultExporter' => 'jsonreportexporter',
				'fields' => array_map(fn(string $key): array => ['key' => $key, 'label' => $this->bricks['clientstack_services_admin'][$key]], $fields)
			],
			'endpoints' => ['list' => '/api/list', 'detail' => '/api/detail', 'implementation' => '/api/implementation', 'copy' => '/api/copy'],
			'exportEndpoint' => '/api/export',
			'modularGridCssUrl' => '/modulargrid/styles/modulargrid.css',
			'modularGridJsUrl' => '/modulargrid/index.js',
			'modularDialogCssUrl' => '/modulardialog/styles/modulardialog.css',
			'modularDialogJsUrl' => '/modulardialog/index.js'
		];
	}

	public function loadBricks(string $set): void {}
	public function getBricks(string $set): array { return $this->bricks[$set]; }

	public function render(): void {
		require dirname(__DIR__, 2) . '/tpl/Display/ServicesAdminDisplay.php';
	}
}

echo '<!doctype html><meta charset="utf-8"><main data-base3-tab-panel>';
(new InterfacesGridBrowserFixture())->render();
echo '</main>';
