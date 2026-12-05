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

use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\ClientStack\SettingsTab\AuthorizationfeaturesSettingsTab;
use Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService;
use Base3\UiFoundation\Settings\SettingsAdministrationAccess;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Host-neutral BASE3 features administration; authorization and storage remain host-owned. */
final class AuthorizationFeaturesDisplay implements IDisplay {

	private const CSRF_KEY = 'authorization.features.csrf';

	public function __construct(
		private readonly IAuthorizationService $authorization,
		private readonly IAuthorizationAudienceAdministrationService $administration,
		private readonly IRequest $request,
		private readonly ISession $session,
		private readonly IMvcView $view,
		private readonly ILinkTargetService $links,
		private readonly IAssetResolver $assets
	) {}

	public static function getName(): string { return 'authorizationfeaturesdisplay'; }

	public function setData($data) {}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if ($out !== 'html') throw new InvalidArgumentException('Administration supports HTML only.');
		if (!headers_sent()) header('Cache-Control: private, no-store, max-age=0');
		if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationfeaturesSettingsTab::getName())) {
			http_response_code(403);
			return '';
		}
		$translations = [];
		$action = '';
		try {
			$this->administration->assertCanAdminister();
		} catch (Throwable $error) {
			http_response_code(403);
			return '';
		}
		try {
			$this->view->setPath(dirname(__DIR__, 2));
			$this->view->loadBricks('Display');
			$translations = array_merge(
				$this->view->getBricks('authorization_features_display') ?? [],
				$this->view->getBricks('authorization_audience_editor') ?? []
			);
			$action = $this->request->post('base3_feature_action', '');
			if ($action !== '' && !$this->validCsrf()) {
				http_response_code(403);
				return '';
			}
			if (!in_array($action, ['', 'edit', 'save'], true)) throw new InvalidArgumentException('Invalid feature action.');
			$data = $this->administration->getFeatureView();
			$selected = null;
			if ($action !== '') {
				$name = $this->request->post('base3_feature_name', '');
				if (!is_string($name) || $name === '') throw new InvalidArgumentException('Invalid feature name.');
				foreach ($data['rows'] as $feature) {
					if ($feature['name'] === $name) $selected = $feature;
				}
				if ($selected === null) throw new InvalidArgumentException('Unknown feature.');
				if ($action === 'save') {
					$posted = $this->request->post('base3_feature_rules', []);
					if (!is_array($posted) || array_diff(array_keys($posted), [$name]) || (array_key_exists($name, $posted) && !is_array($posted[$name]))) {
						throw new InvalidArgumentException('Invalid feature rules.');
					}
					// The existing host contract replaces the whole catalog. Use the current
					// authoritative rows, not a stale client snapshot of other features.
					$rules = array_column($data['rows'], 'rules', 'name');
					$rules[$name] = $posted[$name] ?? [];
					$this->administration->replaceFeatureRules($rules);
					// Editing this very feature may withdraw the actor's access.
					if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationfeaturesSettingsTab::getName())) {
						http_response_code(403);
						return '';
					}
					$this->administration->assertCanAdminister();
					$data = $this->administration->getFeatureView();
				}
			}
			$this->view->setTemplate('Display/AuthorizationFeaturesDisplay.php');
			$this->view->assign('translations', $translations);
			$this->view->assign('gridStrings', $this->view->getBricks('clientstack_modulargrid') ?? []);
			foreach ($data as $name => $value) $this->view->assign($name, $value);
			$this->view->assign('editorFeature', $action === 'edit' ? $selected : null);
			$this->view->assign('csrf', $this->csrfToken());
			$this->view->assign('endpoint', $this->links->getLink(['name' => self::getName(), 'out' => 'html']));
			$this->view->assign('userSearchEndpoint', $this->links->getLink([
				'name' => AuthorizationAudienceUserSearchDisplay::getName(), 'out' => 'json'
			]));
			$this->view->assign('userSearchScope', 'features');
			$this->view->assign('modularSelectModuleUrl', $this->assets->resolve('plugin/ClientStack/assets/modularselect/index.js'));
			$this->view->assign('modularSelectCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modularselect/styles/modularselect.css'));
			$this->view->assign('modularGridJsUrl', $this->assets->resolve('plugin/ClientStack/assets/modulargrid/index.js'));
			$this->view->assign('modularGridCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css'));
			$this->view->assign('modularDialogJsUrl', $this->assets->resolve('plugin/ClientStack/assets/modulardialog/index.js'));
			$this->view->assign('modularDialogCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css'));
			return $this->view->loadTemplate();
		} catch (InvalidArgumentException $error) {
			http_response_code(400);
			return $this->errorMessage($translations, $action === 'save' ? 'save_failed' : 'load_failed');
		} catch (Throwable $error) {
			// Never disclose host authorization details or persisted audiences on failure.
			if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationfeaturesSettingsTab::getName())) {
				http_response_code(403);
				return $this->errorMessage($translations, 'access_denied');
			}
			try {
				$this->administration->assertCanAdminister();
			} catch (Throwable $denial) {
				http_response_code(403);
				return $this->errorMessage($translations, 'access_denied');
			}
			http_response_code(500);
			return $this->errorMessage($translations, $action === 'save' ? 'save_failed' : 'load_failed');
		}
	}

	private function errorMessage(array $translations, string $key): string {
		return isset($translations[$key]) ? '<p role="alert">' . htmlspecialchars((string)$translations[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>' : '';
	}

	private function validCsrf(): bool {
		$expected = $this->session->get(self::CSRF_KEY);
		$provided = $this->request->post('base3_feature_csrf', '');
		return is_string($expected) && strlen($expected) === 64 && is_string($provided) && hash_equals($expected, $provided);
	}

	private function csrfToken(): string {
		if (!$this->session->started()) throw new RuntimeException('An active session is required.');
		$token = $this->session->get(self::CSRF_KEY);
		if (!is_string($token) || strlen($token) !== 64) {
			$token = bin2hex(random_bytes(32));
			$this->session->set(self::CSRF_KEY, $token);
		}
		return $token;
	}
}
