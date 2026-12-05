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
use Base3\ClientStack\SettingsTab\AuthorizationgroupsSettingsTab;
use Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService;
use Base3\UiFoundation\Settings\SettingsAdministrationAccess;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Host-neutral BASE3 groups administration; authorization and storage remain host-owned. */
final class AuthorizationGroupsDisplay implements IDisplay {

	private const CSRF_KEY = 'authorization.groups.csrf';

	public function __construct(
		private readonly IAuthorizationService $authorization,
		private readonly IAuthorizationAudienceAdministrationService $administration,
		private readonly IRequest $request,
		private readonly ISession $session,
		private readonly IMvcView $view,
		private readonly ILinkTargetService $links,
		private readonly IAssetResolver $assets
	) {}

	public static function getName(): string { return 'authorizationgroupsdisplay'; }

	public function setData($data) {}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if ($out !== 'html') throw new InvalidArgumentException('Administration supports HTML only.');
		if (!headers_sent()) header('Cache-Control: private, no-store, max-age=0');
		if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationgroupsSettingsTab::getName())) {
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
				$this->view->getBricks('authorization_groups_display') ?? [],
				$this->view->getBricks('authorization_audience_editor') ?? []
			);
			$action = $this->request->post('base3_group_action', '');
			if ($action !== '' && !$this->validCsrf()) {
				http_response_code(403);
				return '';
			}
			if (!in_array($action, ['', 'edit', 'save', 'create_form', 'create', 'remove_form', 'remove', 'fallback_form', 'fallback'], true)) {
				throw new InvalidArgumentException('Invalid group action.');
			}
			$data = $this->administration->getGroupView();
			$selected = null;
			$mode = '';
			$mutation = in_array($action, ['save', 'create', 'remove', 'fallback'], true);
			if (in_array($action, ['edit', 'save', 'remove_form', 'remove'], true)) {
				$name = $this->request->post('base3_group_name', '');
				if (!is_string($name) || $name === '') throw new InvalidArgumentException('Invalid group name.');
				foreach ($data['entries'] as $entry) {
					if ($entry['name'] === $name) $selected = $entry;
				}
				if ($selected === null) throw new InvalidArgumentException('Unknown group.');
				if ($action === 'save' && !$selected['editable']) throw new InvalidArgumentException('Locked group.');
				if (in_array($action, ['remove_form', 'remove'], true) && ($selected['source'] !== 'managed' || !$selected['editable'])) {
					throw new InvalidArgumentException('Protected group.');
				}
			}
			switch ($action) {
				case 'edit':
					$mode = 'edit';
					break;
				case 'save':
					$posted = $this->request->post('base3_group_rules', []);
					if (!is_array($posted) || array_diff(array_keys($posted), [$name]) || (array_key_exists($name, $posted) && !is_array($posted[$name]))) {
						throw new InvalidArgumentException('Invalid group rules.');
					}
					// Replace only the selected group's additions, using the current host catalog.
					$rules = $this->editableRules($data['entries']);
					$rules[$name] = $posted[$name] ?? [];
					$this->administration->replaceGroupRules($rules, $data['defaultGroup']);
					break;
				case 'create_form':
					$mode = 'create';
					break;
				case 'create':
					$name = $this->request->post('base3_group_name', '');
					$description = $this->request->post('base3_group_description', '');
					if (!is_string($name) || !is_string($description)) throw new InvalidArgumentException('Invalid group definition.');
					$this->administration->createGroup($name, $description);
					break;
				case 'remove_form':
					$mode = 'remove';
					break;
				case 'remove':
					$this->administration->removeGroup($name);
					break;
				case 'fallback_form':
					$mode = 'fallback';
					break;
				case 'fallback':
					$defaultGroup = $this->request->post('base3_default_group', '');
					if (!is_string($defaultGroup)) throw new InvalidArgumentException('Invalid fallback group.');
					$this->administration->replaceGroupRules($this->editableRules($data['entries']), trim($defaultGroup));
					break;
			}
			if ($mutation) {
				// Group changes can revoke the actor's current administration rights.
				if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationgroupsSettingsTab::getName())) {
					http_response_code(403);
					return '';
				}
				$this->administration->assertCanAdminister();
				$data = $this->administration->getGroupView();
			}
			$this->view->setTemplate('Display/AuthorizationGroupsDisplay.php');
			$this->view->assign('translations', $translations);
			$this->view->assign('gridStrings', $this->view->getBricks('clientstack_modulargrid') ?? []);
			foreach ($data as $name => $value) $this->view->assign($name, $value);
			$this->view->assign('editorMode', $mode);
			$this->view->assign('editorGroup', $selected);
			$this->view->assign('csrf', $this->csrfToken());
			$this->view->assign('endpoint', $this->links->getLink(['name' => self::getName(), 'out' => 'html']));
			$this->view->assign('userSearchEndpoint', $this->links->getLink([
				'name' => AuthorizationAudienceUserSearchDisplay::getName(), 'out' => 'json'
			]));
			$this->view->assign('userSearchScope', 'groups');
			$this->view->assign('modularSelectModuleUrl', $this->assets->resolve('plugin/ClientStack/assets/modularselect/index.js'));
			$this->view->assign('modularSelectCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modularselect/styles/modularselect.css'));
			$this->view->assign('modularGridJsUrl', $this->assets->resolve('plugin/ClientStack/assets/modulargrid/index.js'));
			$this->view->assign('modularGridCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css'));
			$this->view->assign('modularDialogJsUrl', $this->assets->resolve('plugin/ClientStack/assets/modulardialog/index.js'));
			$this->view->assign('modularDialogCssUrl', $this->assets->resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css'));
			return $this->view->loadTemplate();
		} catch (InvalidArgumentException $error) {
			http_response_code(400);
			return $this->errorMessage($translations, in_array($action, ['save', 'create', 'remove', 'fallback'], true) ? 'save_failed' : 'load_failed');
		} catch (Throwable $error) {
			if (!SettingsAdministrationAccess::isAllowed($this->authorization, AuthorizationgroupsSettingsTab::getName())) {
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
			return $this->errorMessage($translations, in_array($action, ['save', 'create', 'remove', 'fallback'], true) ? 'save_failed' : 'load_failed');
		}
	}

	/** Collect only editable host additions, never the fixed or effective criteria. */
	private function editableRules(array $entries): array {
		$rules = [];
		foreach ($entries as $entry) {
			if ($entry['editable']) $rules[$entry['name']] = $entry['rows'];
		}
		return $rules;
	}

	private function errorMessage(array $translations, string $key): string {
		return isset($translations[$key]) ? '<p role="alert">' . htmlspecialchars((string)$translations[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>' : '';
	}

	private function validCsrf(): bool {
		$expected = $this->session->get(self::CSRF_KEY);
		$provided = $this->request->post('base3_group_csrf', '');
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
