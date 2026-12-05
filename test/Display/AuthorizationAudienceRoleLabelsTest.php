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

namespace Base3\ClientStack\Test\Display;

use PHPUnit\Framework\TestCase;

final class AuthorizationAudienceRoleLabelsTest extends TestCase {

	private function render(string $display, array $rules, array $roles, array $criteria = [], array $translations = []): string {
		$view = new AuthorizationAudienceRoleLabelsTestDouble1($display, $rules, $roles, $criteria, $translations);
		return $view->output();
	}

	public function testBothDisplaysPresentRoleNamesWhileRetainingOriginalValues(): void {
		foreach (['AuthorizationFeaturesDisplay', 'AuthorizationGroupsDisplay'] as $display) {
			$html = $this->render($display, [['kind' => 'role', 'value' => '2', 'config' => '{}']], [
				['id' => 2, 'label' => 'Administrator'],
				['id' => 4, 'label' => 'User']
			]);
			self::assertStringContainsString('data-audience-role required', $html);
			self::assertStringContainsString('value="2" selected>Administrator</option>', $html);
			self::assertStringContainsString('value="4">User</option>', $html);
			self::assertStringContainsString('data-audience-number disabled', $html);
			self::assertStringNotContainsString('<datalist', $html);
		}
	}

	public function testUnlistedSavedRoleIsNotDiscarded(): void {
		$html = $this->render('AuthorizationFeaturesDisplay', [['kind' => 'role', 'value' => '99', 'config' => '{}']], [
			['id' => 2, 'label' => 'Administrator']
		]);
		self::assertStringContainsString('value="99" selected', $html);
		self::assertStringContainsString('Role not in current catalog (ID 99)', $html);
	}

	public function testMissingHostCatalogRetainsExistingRoleIdInput(): void {
		$html = $this->render('AuthorizationGroupsDisplay', [['kind' => 'role', 'value' => '5', 'config' => '{}']], []);
		self::assertStringContainsString('data-audience-number required', $html);
		self::assertStringNotContainsString('class="base3-audience-field base3-audience-target base3-audience-role-target"', $html);
	}

	public function testBothDisplaysUseSharedGridAndDialogIntegration(): void {
		foreach (['AuthorizationGroupsDisplay.php', 'AuthorizationFeaturesDisplay.php'] as $file) {
			$template = file_get_contents(__DIR__ . '/../../tpl/Display/' . $file);
			self::assertStringContainsString("require __DIR__ . '/AuthorizationAudienceGrid.php'", $template);
			self::assertStringContainsString("require __DIR__ . '/AuthorizationAudienceSummary.php'", $template);
		}
	}

	public function testAssignmentChoicesUseNeutralLabelsInAllLocalizedCatalogs(): void {
		foreach (glob(__DIR__ . '/../../lang/Display/*.ini') as $file) {
			$sections = parse_ini_file($file, true, INI_SCANNER_RAW);
			self::assertIsArray($sections);
			self::assertNotSame('', $sections['authorization_audience_editor']['assignment_role']);
			self::assertNotSame('', $sections['authorization_audience_editor']['assignment_group']);
		}
	}

	public function testCriterionLabelsComeExclusivelyFromTheirSchemas(): void {
		$criteria = [
			['name' => 'foreignpluginaudience', 'schema' => ['title' => 'Eigentuemer-eigener Text', 'type' => 'object']],
			['name' => 'base3iliasrolecriterion', 'schema' => ['title' => 'ILIAS-Rolle', 'type' => 'object']],
			['name' => 'anothercriterion', 'schema' => ['type' => 'object']]
		];
		$html = $this->render('AuthorizationFeaturesDisplay', [
			['kind' => 'criterion', 'value' => 'base3iliasrolecriterion', 'config' => '{}']
		], [], $criteria, ['criterion_ilias_role' => 'Wrong cross-plugin translation']);
		self::assertStringContainsString('value="foreignpluginaudience">Eigentuemer-eigener Text</option>', $html);
		self::assertStringContainsString('value="base3iliasrolecriterion" selected>ILIAS-Rolle</option>', $html);
		self::assertStringContainsString('value="anothercriterion">anothercriterion</option>', $html);
		self::assertStringNotContainsString('Wrong cross-plugin translation', $html);
	}

	public function testNoCriterionSpecificTranslationKeysAreStoredInClientStack(): void {
		foreach (glob(__DIR__ . '/../../lang/Display/*.ini') as $file) {
			$sections = parse_ini_file($file, true, INI_SCANNER_RAW);
			self::assertIsArray($sections);
			$keys = array_keys($sections['authorization_audience_editor'] ?? []);
			foreach ($keys as $key) {
				self::assertFalse(str_starts_with($key, 'property_'), $file . ': ' . $key);
				self::assertFalse(str_starts_with($key, 'criterion_') && !in_array($key, ['criterion_config', 'criterion_placeholder'], true), $file . ': ' . $key);
			}
		}
		$editor = file_get_contents(__DIR__ . '/../../tpl/Display/AuthorizationAudienceEditor.php');
		$script = file_get_contents(__DIR__ . '/../../tpl/Display/AuthorizationAudienceScript.php');
		self::assertNotFalse($editor);
		self::assertNotFalse($script);
		self::assertStringNotContainsString('propertyLabels', $editor);
		self::assertStringNotContainsString('propertyLabels', $script);
		self::assertStringContainsString('definition.title', $script);
	}

	public function testNewGroupAndCriterionSelectionsShowExplicitPlaceholders(): void {
		$html = $this->render('AuthorizationFeaturesDisplay', [], [
			['id' => 2, 'label' => 'Administrator']
		], [
			['name' => 'qualitusemaildomaincriterion', 'schema' => ['title' => 'Qualitus email domain', 'type' => 'object', 'properties' => []]]
		]);
		self::assertStringContainsString('value="" disabled selected>Select a group</option>', $html);
		self::assertStringContainsString('value="" disabled selected>Select a criterion</option>', $html);
		self::assertStringContainsString('value="" disabled selected>Select a role</option>', $html);
	}

	public function testExistingGroupSelectionIsPreserved(): void {
		$html = $this->render('AuthorizationFeaturesDisplay', [
			['kind' => 'group', 'value' => 'development', 'config' => '{}']
		], []);
		$active = explode('<template data-audience-template>', $html, 2)[0];
		self::assertStringContainsString('data-audience-group required', $active);
		self::assertStringContainsString('value="development" selected>Development</option>', $active);
		self::assertStringContainsString('value="" disabled>Select a group</option>', $active);
	}

	public function testUnlistedFeatureDefaultGroupRetainsItsValueOnSubmission(): void {
		$html = $this->render('AuthorizationFeaturesDisplay', [
			['kind' => 'group', 'value' => 'administration', 'config' => '{}']
		], []);
		$active = explode('<template data-audience-template>', $html, 2)[0];
		self::assertStringContainsString('data-audience-group required', $active);
		self::assertStringContainsString('value="administration" selected', $active);
		self::assertStringContainsString('Group not available here (administration)', $active);
		self::assertStringContainsString('value="" disabled>Select a group</option>', $active);
	}

	public function testExistingCriterionRetainsNameAndUsesPluginSchemaTitle(): void {
		$criteria = [
			['name' => 'qualitusemaildomaincriterion', 'schema' => ['title' => 'Qualitus email domain', 'type' => 'object', 'properties' => []]],
			['name' => 'base3anonymouscriterion', 'schema' => ['type' => 'object']]
		];
		$html = $this->render('AuthorizationGroupsDisplay', [
			['kind' => 'criterion', 'value' => 'qualitusemaildomaincriterion', 'config' => '{}']
		], [], $criteria);
		$active = explode('<template data-audience-template>', $html, 2)[0];
		self::assertStringContainsString('data-audience-criterion required', $active);
		self::assertStringContainsString('value="qualitusemaildomaincriterion" selected>Qualitus email domain</option>', $active);
		self::assertStringContainsString('value="" disabled>Select a criterion</option>', $active);
	}

	public function testGroupAndCriterionPlaceholdersTranslateInGerman(): void {
		$translations = parse_ini_file(__DIR__ . '/../../lang/Display/de.ini', true, INI_SCANNER_RAW);
		self::assertIsArray($translations);
		$html = $this->render('AuthorizationFeaturesDisplay', [], [], [], $translations['authorization_audience_editor']);
		self::assertStringContainsString('Gruppe auswählen', $html);
		self::assertStringContainsString('Kriterium auswählen', $html);
	}

	public function testExpressionConfigRetainsExactSavedJson(): void {
		$expression = '{"any":[{"group":"development"}]}';
		$html = $this->render('AuthorizationGroupsDisplay', [
			['kind' => 'expression', 'value' => '', 'config' => $expression]
		], []);
		self::assertStringContainsString('data-kind="expression"', $html);
		self::assertStringContainsString(htmlspecialchars($expression, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $html);
		self::assertStringContainsString('data-audience-number disabled', $html);
	}

	public function testFeatureEditorCatalogsAreComplete(): void {
		$directory = __DIR__ . '/../../lang/Display/';
		$reference = parse_ini_file($directory . 'en.ini', true, INI_SCANNER_RAW);
		foreach (glob($directory . '*.ini') as $file) {
			$catalog = parse_ini_file($file, true, INI_SCANNER_RAW);
			foreach (['authorization_features_display', 'authorization_groups_display', 'authorization_audience_editor'] as $section) {
				self::assertSame([], array_diff_key($reference[$section], $catalog[$section]), $file . ': ' . $section);
			}
		}
	}

}

require_once __DIR__ . '/AuthorizationAudienceRoleLabelsTestDouble1.php';
