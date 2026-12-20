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

namespace Base3\ClientStack\Service;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Usermanager\Api\IUserCriterion;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\Role;
use Base3\Core\Usermanager\UserCriterionEvaluator;
use Base3\CoreFoundation\Usermanager\Group;
use Base3\UiFoundation\Api\IAudienceEditor;
use InvalidArgumentException;

/** Translates editable BASE3 form rows into the ONE BASE3 criterion expression grammar. */
final class AudienceEditor implements IAudienceEditor {

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly UserCriterionEvaluator $evaluator,
		private readonly IUsermanager $usermanager,
		private readonly ?string $roleCriterion = null
	) {}

	/* Implementation of IAudienceEditor */

	/**
	 * Lists plugin criteria and their UI schemas; no separate registry or persistence.
	 * @return list<array{name:string,schema:array}> Sorted discoverable predicates
	 * @throws InvalidArgumentException On duplicate logical predicate names
	 */
	public function getCriteria(): array {
		$found = [];
		foreach ($this->classMap->getInstancesByInterface(IUserCriterion::class) as $criterion) {
			if (!$criterion instanceof IUserCriterion) {
				continue;
			}
			$name = $criterion::getName();
			if (isset($found[$name])) {
				throw new InvalidArgumentException('Duplicate BASE3 criterion.');
			}
			$schema = $criterion->getSchema();
			foreach ($schema['properties'] ?? [] as $field => $property) {
				if (($property['items']['x-base3-options'] ?? null) !== 'native-groups') {
					continue;
				}
				$ids = [];
				$labels = [];
				foreach ($this->usermanager->getAllGroups() as $group) {
					if (!$group instanceof Group || !is_numeric($group->id) || (int)$group->id < 1) {
						continue;
					}
					$ids[] = (int)$group->id;
					$labels[] = (string)$group->name;
				}
				$schema['properties'][$field]['items']['enum'] = $ids;
				$schema['properties'][$field]['items']['enumNames'] = $labels;
			}
			$found[$name] = ['name' => $name, 'schema' => $schema];
		}
		ksort($found);
		return array_values($found);
	}

	/**
	 * Returns host native effective role definitions as ID/label UI suggestions.
	 * Native roles remain in the existing host RBAC catalog, not a BASE3 group registry.
	 * @return list<array{id:int,label:string}>
	 */
	public function getRoleOptions(): array {
		if ($this->roleCriterion === null) {
			return [];
		}
		$options = [];
		foreach ($this->usermanager->getAllRoles() as $role) {
			if (!$role instanceof Role || !is_numeric($role->id) || (int)$role->id < 1) {
				continue;
			}
			$options[] = ['id' => (int)$role->id, 'label' => trim((string)($role->label ?: $role->name))];
		}
		usort($options, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
		return $options;
	}

	/**
	 * Parses a repeatable assignment form for groups or features. Every item is OR-connected;
	 * existing complex AND/NOT rules are represented as one advanced expression item without loss.
	 * User and native-role rows become discoverable criteria, not a parallel membership mechanism.
	 * @param array $rows Submitted assignment entries
	 * @param list<string>|null $groups Group names for features; null forbids group references
	 * @param bool $allowRoles Whether native host role rows are permitted in this view
	 * @return array<string,mixed> A valid single BASE3 audience expression
	 * @throws InvalidArgumentException On bad identifiers, unknown criteria or invalid JSON
	 */
	public function parse(array $rows, ?array $groups, bool $allowRoles): array {
		if (count($rows) > 100) {
			throw new InvalidArgumentException('Too many BASE3 audience rules.');
		}
		$items = [];
		foreach ($rows as $row) {
			if (!is_array($row) || !is_string($row['kind'] ?? null)) {
				throw new InvalidArgumentException('Invalid BASE3 audience row.');
			}
			$kind = $row['kind'];
			$value = $row['value'] ?? '';
			$config = $row['config'] ?? '{}';
			switch ($kind) {
				case 'user':
					$id = $this->positiveId($value);
					$items[] = ['criterion' => 'base3useridcriterion', 'config' => ['user_ids' => [$id]]];
					break;
				case 'role':
					if (!$allowRoles || $this->roleCriterion === null) {
						throw new InvalidArgumentException('Native roles are not available in this audience.');
					}
					$id = $this->positiveId($value);
					$items[] = ['criterion' => $this->roleCriterion, 'config' => ['role_ids' => [$id]]];
					break;
				case 'group':
					if ($groups === null || !is_string($value) || !in_array($value, $groups, true)) {
						throw new InvalidArgumentException('Unknown BASE3 group.');
					}
					$items[] = ['group' => $value];
					break;
				case 'criterion':
					if (!is_string($value) || $value === '') {
						throw new InvalidArgumentException('Invalid criterion name.');
					}
					$items[] = ['criterion' => $value, 'config' => $this->parseJson($config)];
					break;
				case 'expression':
					$items[] = $this->parseJson($config);
					break;
				default:
					throw new InvalidArgumentException('Unknown BASE3 audience row type.');
			}
		}
		$expression = $items === [] ? [] : ['any' => $items];
		$this->evaluator->validate($expression, $groups);
		return $expression;
	}

	/**
	 * Describes an expression as editable repeated rows without changing its meaning.
	 * Nested complex expressions remain one advanced JSON row and round-trip unchanged.
	 * @param array<string,mixed> $expression Existing audience expression
	 * @return list<array{kind:string,value:string,config:string}>
	 */
	public function describe(array $expression): array {
		if ($expression === []) {
			return [];
		}
		$items = array_keys($expression) === ['any'] && is_array($expression['any']) ? $expression['any'] : [$expression];
		$rows = [];
		foreach ($items as $item) {
			if (!is_array($item)) {
				throw new InvalidArgumentException('Invalid persisted audience expression.');
			}
			if (array_keys($item) === ['group'] && is_string($item['group'])) {
				$rows[] = ['kind' => 'group', 'value' => $item['group'], 'config' => '{}'];
				continue;
			}
			if (isset($item['criterion'])) {
				$name = (string)$item['criterion'];
				$config = (array)($item['config'] ?? []);
				if ($name === 'base3useridcriterion' && count($config['user_ids'] ?? []) === 1) {
					$rows[] = ['kind' => 'user', 'value' => (string)$config['user_ids'][0], 'config' => '{}'];
					continue;
				}
				if ($this->roleCriterion !== null && $name === $this->roleCriterion && count($config['role_ids'] ?? []) === 1) {
					$rows[] = ['kind' => 'role', 'value' => (string)$config['role_ids'][0], 'config' => '{}'];
					continue;
				}
				$rows[] = ['kind' => 'criterion', 'value' => $name, 'config' => json_encode($config === [] ? (object)[] : $config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
				continue;
			}
			$rows[] = ['kind' => 'expression', 'value' => '', 'config' => json_encode($item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
		}
		return $rows;
	}

	/* Private methods */

	private function parseJson(mixed $value): array {
		if (!is_string($value) || strlen($value) > 20000) {
			throw new InvalidArgumentException('Invalid audience JSON configuration.');
		}
		try {
			$data = json_decode($value, true, 20, JSON_THROW_ON_ERROR);
		} catch (\JsonException $error) {
			throw new InvalidArgumentException('Audience configuration must contain valid JSON.', 0, $error);
		}
		if (!is_array($data) || array_is_list($data) && $data !== []) {
			throw new InvalidArgumentException('Audience JSON must describe an object.');
		}
		return $data;
	}

	private function positiveId(mixed $value): int {
		if (!is_string($value) && !is_int($value)) {
			throw new InvalidArgumentException('Invalid native ID.');
		}
		$id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		if ($id === false) {
			throw new InvalidArgumentException('Expected positive native ID.');
		}
		return $id;
	}
}
