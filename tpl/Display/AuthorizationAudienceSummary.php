<?php
$roleLabels = array_column((array)$this->_['roleOptions'], 'label', 'id');
$criterionLabels = [];
foreach ($criterionOptions as $criterion) {
	$criterionLabels[$criterion['name']] = $criterion['schema']['title'] ?? $criterion['name'];
}
$summarizeAudience = static function(array $rules) use ($t, $roleLabels, $criterionLabels): array {
	$labels = [];
	$directGroups = [];
	$assignmentTypes = [];
	foreach ($rules as $rule) {
		$kind = (string)$rule['kind'];
		$value = (string)($rule['value'] ?? '');
		$assignmentTypes[] = $kind;
		if ($kind === 'group') $directGroups[] = $value;
		$label = $t('assignment_' . $kind);
		$displayValue = match ($kind) {
			'role' => isset($roleLabels[$value]) ? $roleLabels[$value] . ' [' . $value . ']' : $value,
			'criterion' => ($criterionLabels[$value] ?? $value) === $value ? $value : $criterionLabels[$value] . ' [' . $value . ']',
			'expression' => '',
			default => $value
		};
		$labels[] = $label . ($displayValue !== '' ? ': ' . $displayValue : '');
	}
	return [
		'audiences' => $labels,
		'assignmentTypes' => array_values(array_unique($assignmentTypes)),
		'directGroups' => array_values(array_unique($directGroups)),
		'assignmentState' => $labels === [] ? 'none' : 'assigned'
	];
};
