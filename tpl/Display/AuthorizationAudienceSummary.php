<?php
$summarizeAudience = fn(array $rules): array => \Base3\UiFoundation\Settings\AudienceSummary::summarize(
	$rules, (array)$this->_['roleOptions'], $criterionOptions, $t
);
