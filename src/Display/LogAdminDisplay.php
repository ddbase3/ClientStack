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

use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Logger\Api\ILogger;

final class LogAdminDisplay implements IDisplay {

	private const DEFAULT_NUM = 100;

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILogger $logger,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	public static function getName(): string {
		return 'logadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getHelp(): string {
		return 'System log viewer (scope selector + auto-refresh).';
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\ClientStack\SettingsTab\LogadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string)$out);

		if ($out === 'json') {
			if ($final && !headers_sent()) {
				header('Content-Type: application/json; charset=utf-8');
				header('Cache-Control: no-store');
			}
			return $this->handleJson();
		}

		return $this->handleHtml();
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/LogAdminDisplay.php');

		$endpoint = $this->buildEndpointBase();

		$this->view->assign('endpoint', $endpoint);
		$this->view->assign('modularGridCssUrl', $this->assetResolver->resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css'));
		$this->view->assign('modularGridJsUrl', $this->assetResolver->resolve('plugin/ClientStack/assets/modulargrid/index.js'));

		return $this->view->loadTemplate();
	}

	private function handleJson(): string {
		$action = (string)($this->request->get('action') ?? '');

		try {
			return match ($action) {
				'tail' => $this->jsonSuccess($this->loadTail()),
				default => $this->jsonError("Unknown action '$action'. Use: tail"),
			};
		} catch (\Throwable $e) {
			return $this->jsonError('Exception: ' . $e->getMessage());
		}
	}

	private function loadTail(): array {
		$scopes = $this->logger->getScopes();
		sort($scopes);

		$scope = (string)($this->request->get('scope') ?? '');

		if ($scope === '' || !in_array($scope, $scopes, true)) {
			$scope = $scopes[0] ?? '';
		}

		$num = (int)($this->request->get('num') ?? self::DEFAULT_NUM);
		$num = max(1, min(500, $num));

		$logs = [];
		if ($scope !== '') {
			$logs = $this->logger->getLogs($scope, $num, true);
		}

		$out = [];
		foreach ($logs as $row) {
			$entry = [
				'timestamp' => (string)($row['timestamp'] ?? ''),
				'scope' => (string)($row['scope'] ?? $scope),
				'level' => strtolower((string)($row['level'] ?? 'info')),
				'log' => (string)($row['log'] ?? ''),
			];
			if (isset($row['id']) && (is_string($row['id']) || is_int($row['id']))) {
				// IDs are stable within a scope; do not invent IDs for file loggers.
				$entry['id'] = json_encode([$scope, (string)$row['id']], JSON_THROW_ON_ERROR);
			}
			$out[] = $entry;
		}

		return [
			'scope' => $scope,
			'scopes' => $scopes,
			'num' => $num,
			'logs' => $out,
		];
	}

	private function buildEndpointBase(): string {
		return $this->linkTargetService->getLink(
			[
				'name' => self::getName(),
				'out' => 'json'
			],
			[
				'action' => 'tail'
			]
		);
	}

	private function jsonSuccess(array $data): string {
		return json_encode([
			'status' => 'ok',
			'timestamp' => gmdate('c'),
			'data' => $data
		], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
	}

	private function jsonError(string $message): string {
		return json_encode([
			'status' => 'error',
			'timestamp' => gmdate('c'),
			'message' => $message
		], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
	}
}
