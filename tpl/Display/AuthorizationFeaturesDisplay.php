<?php
$rows = (array)$this->_['rows'];
$criterionOptions = (array)$this->_['criterionOptions'];
$availableGroups = (array)$this->_['groups'];
$translations = (array)$this->_['translations'];
$t = static fn(string $key, string $fallback = ''): string => (string)$translations[$key];
$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
$endpoint = (string)$this->_['endpoint'];
$csrf = (string)$this->_['csrf'];
$feature = $this->_['editorFeature'];
if ($feature !== null):
	// Only the chosen feature is editable. The shared audience editor owns all
	// assignment types, native user selection and schema-based configuration.
?>
<form class="base3-authorization-editor base3-audience-dialog-editor" data-feature-editor method="post" action="<?php echo $esc($endpoint); ?>">
	<p class="base3-group-summary"><code><?php echo $esc((string)$feature['name']); ?></code></p>
	<p><?php echo $esc((string)$feature['description']); ?></p>
	<div class="base3-group-summary"><?php echo $esc($t('permissions')); ?>:
		<?php foreach ($feature['permissions'] as $permission): ?><code><?php echo $esc((string)$permission); ?></code> <?php endforeach; ?>
	</div>
	<?php
	$editorPrefix = 'base3_feature_rules[' . $feature['name'] . ']';
	$editorRows = $feature['rules'];
	$allowGroups = true;
	$allowRoles = true;
	require __DIR__ . '/AuthorizationAudienceEditor.php';
	?>
	<p class="base3-audience-hint"><?php echo $esc($t('roles_hint')); ?></p>
	<input type="hidden" name="base3_feature_action" value="save">
	<input type="hidden" name="base3_feature_name" value="<?php echo $esc((string)$feature['name']); ?>">
	<input type="hidden" name="base3_feature_csrf" value="<?php echo $esc($csrf); ?>">
</form>
<?php
return;
endif;
require __DIR__ . '/AuthorizationAudienceSummary.php';
$gridKind = 'feature';
$gridRows = [];
$kinds = ['group', 'user', 'role', 'criterion', 'expression'];
foreach ($rows as $row) {
	$gridRows[] = [
		'name' => $row['name'],
		'label' => $row['label'],
		'description' => $row['description'],
		'permissions' => array_values($row['permissions'])
	] + $summarizeAudience($row['rules']);
}
$gridOptionsTemplate = __DIR__ . '/AuthorizationFeaturesGridOptions.php';
require __DIR__ . '/AuthorizationAudienceStyles.php';
require __DIR__ . '/AuthorizationAudienceScript.php';
require __DIR__ . '/AuthorizationAudienceGrid.php';
