<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of ClientStack for BASE3 Framework.
 *
 * ClientStack manages browser assets for modular BASE3 applications.
 * It provides reusable JavaScript and CSS library registrations.
 * Logical asset identifiers are resolved to deployment-specific URLs.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de
 * https://github.com/ddbase3/ClientStack
 **********************************************************************/

namespace Base3\ClientStack\Display;

use Base3\ClientStack\Service\RecordExport;
use Base3\ClientStack\Service\ServiceContractInventory;
use Base3\ClientStack\SettingsTab\ServicesadminSettingsTab;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Usermanager\Permission;
use InvalidArgumentException;
use LengthException;

final class ServicesAdminDisplay implements IDisplay {

	public function __construct(
		private readonly IContainer $container,
		private readonly IMvcView $view,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly IAssetResolver $assetResolver,
		private readonly IClassMap $classMap,
		private readonly IModuleRegistry $moduleRegistry,
		private readonly IRequest $request,
		private readonly ILinkTargetService $linkTargetService
	) {}

	public static function getName(): string {
		return 'servicesadmindisplay';
	}

	public function getHelp(): string {
		return 'Help of ServicesAdminDisplay';
	}

	public function setData($data) {
		// Read-only display.
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', ServicesadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$text = $this->view->getBricks('clientstack_services_admin');
		$out = strtolower($out);
		if ($final && !headers_sent()) {
			header('Cache-Control: private, no-store');
			header('X-Content-Type-Options: nosniff');
			if ($out === 'json') header('Content-Type: application/json; charset=utf-8');
		}

		try {
			$action = $this->request->request('action', 'list');
			if (($out === 'export' || ($out === 'json' && $action === 'copy')) && !RecordExport::isSameOriginPost($this->request)) {
				http_response_code(403);
				return $out === 'json' ? $this->json(['ok' => false, 'error' => $text['denied']]) : $text['denied'];
			}
			$inventory = new ServiceContractInventory($this->classMap, $this->container, $this->moduleRegistry);
			$export = new RecordExport($this->classMap, static fn(string $key): string => $text[$key],
				static fn(string $id): bool => $id !== '' && strlen($id) <= 1024);
			$fields = array_combine(ServiceContractInventory::FIELDS, ServiceContractInventory::FIELDS);

			if ($out === 'export') {
				$payload = $this->request->getJsonBody();
				$bytes = 0;
				return $export->render($payload, $fields, 'id', 'interfaces',
					function(string $scope, array $request) use ($inventory, $payload): array {
						$rows = $scope === 'selected'
							? $inventory->selected($payload['selectedRowIds'])
							: $inventory->query($request, $scope === 'all');
						if (count($rows) > 2000) throw new LengthException('rows');
						return $rows;
					},
					function(array $row, array $fields) use ($inventory, &$bytes): array {
						$record = $inventory->project($row['id'], $fields);
						$bytes += strlen($this->json($record));
						if ($bytes > 8 * 1024 * 1024) throw new LengthException('bytes');
						return $record;
					},
					$final, 16 * 1024 * 1024
				);
			}

			if ($out === 'json') {
				$data = match ($action) {
					'list' => $this->listPage($inventory),
					'detail' => $inventory->withInterfaceLinks($inventory->project($this->identity('id'), array_values(array_diff(ServiceContractInventory::FIELDS, ['implementationDetails'])))),
					'implementation' => $inventory->withInterfaceLinks($inventory->implementation($this->identity('id'), $this->identity('class'))),
					'copy' => $this->copy($inventory),
					default => throw new InvalidArgumentException('action')
				};
				return $this->json(['ok' => true, 'data' => $data]);
			}

			if ($out !== 'html') throw new InvalidArgumentException('format');
			$this->view->setTemplate('Display/ServicesAdminDisplay.php');
			$endpoints = [];
			foreach (['list','detail','implementation','copy'] as $operation) {
				$endpoints[$operation] = $this->linkTargetService->getLink(['name' => self::getName(), 'out' => 'json'], ['action' => $operation]);
			}
			$this->view->assign('endpoints', $endpoints);
			$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => self::getName(), 'out' => 'export']));
			$this->view->assign('options', $inventory->options());
			$this->view->assign('exportOptions', $export->getOptions($fields));
			foreach (['modularGrid' => 'modulargrid', 'modularDialog' => 'modulardialog'] as $name => $asset) {
				$this->view->assign($name . 'CssUrl', $this->assetResolver->resolve('plugin/ClientStack/assets/' . $asset . '/styles/' . $asset . '.css'));
				$this->view->assign($name . 'JsUrl', $this->assetResolver->resolve('plugin/ClientStack/assets/' . $asset . '/index.js'));
			}
			return $this->view->loadTemplate();
		} catch (\Throwable $error) {
			http_response_code($error instanceof LengthException ? 413 : ($error instanceof InvalidArgumentException ? 400 : 500));
			$message = $text[$error instanceof LengthException ? 'export_too_large' : ($error instanceof InvalidArgumentException ? 'invalidRequest' : 'loadFailed')];
			return $out === 'json' ? $this->json(['ok' => false, 'error' => $message]) : htmlspecialchars($message, ENT_QUOTES);
		}
	}

	private function identity(string $key): string {
		$value = $this->request->request($key);
		if (!is_string($value) || $value === '' || strlen($value) > 1024) throw new InvalidArgumentException('identity');
		return $value;
	}

	private function listPage(ServiceContractInventory $inventory): array {
		$page = $this->request->request('page', 1);
		$size = $this->request->request('pageSize', 50);
		if ((!is_string($page) && !is_int($page)) || !ctype_digit((string)$page) || !in_array($size, [50, '50'], true)) throw new InvalidArgumentException('page');
		return $inventory->page([
			'filters' => $this->request->request('filters', []),
			'search' => $this->request->request('search', ''),
			'sort' => $this->request->request('sort', 'name'),
			'direction' => $this->request->request('direction', 'asc')
		], (int)$page);
	}

	private function copy(ServiceContractInventory $inventory): array {
		$payload = $this->request->getJsonBody();
		$ids = $payload['selectedRowIds'] ?? null;
		$fields = $payload['fields'] ?? null;
		if (!is_array($ids) || !is_array($fields) || $fields === []) throw new InvalidArgumentException('copy');
		foreach ($fields as $field) if (!is_string($field) || !in_array($field, ServiceContractInventory::FIELDS, true)) throw new InvalidArgumentException('field');
		$result = [];
		$bytes = 0;
		foreach ($inventory->selected($ids) as $row) {
			$record = $inventory->project($row['id'], $fields);
			$bytes += strlen($this->json($record));
			if ($bytes > 8 * 1024 * 1024) throw new LengthException('bytes');
			$result[] = $record;
		}
		return $result;
	}

	private function json(array $data): string {
		return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}
}
