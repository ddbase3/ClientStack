<?php
$entries = (array)$this->_['entries'];
$criterionOptions = (array)$this->_['criterionOptions'];
$availableGroups = [];
$translations = (array)$this->_['translations'];
$t = static fn(string $key, string $fallback = ''): string => (string)$translations[$key];
$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
$endpoint = (string)$this->_['endpoint'];
$csrf = (string)$this->_['csrf'];
$defaultGroup = (string)$this->_['defaultGroup'];
$mode = (string)$this->_['editorMode'];
$group = $this->_['editorGroup'];
if ($mode !== ''):
	$submitAction = $mode === 'edit' ? 'save' : $mode;
?>
<form class="base3-authorization-editor base3-audience-dialog-editor" data-group-editor<?php echo $mode === 'edit' && !$group['editable'] ? ' data-readonly' : ''; ?> method="post" action="<?php echo $esc($endpoint); ?>">
	<?php if ($group !== null): ?>
		<p class="base3-group-summary"><code><?php echo $esc((string)$group['name']); ?></code></p>
		<p><?php echo $esc((string)$group['description']); ?></p>
		<input type="hidden" name="base3_group_name" value="<?php echo $esc((string)$group['name']); ?>">
	<?php endif; ?>
	<?php if ($mode === 'edit'): ?>
		<?php if ($group['codeCriteria'] !== []): ?>
			<p class="base3-audience-hint"><?php echo $esc($t('code_membership_hint')); ?>:</p>
			<p class="base3-group-summary"><code><?php echo $esc(json_encode($group['codeCriteria'], $jsonFlags)); ?></code></p>
		<?php endif; ?>
		<?php if ($group['editable']): ?>
			<?php
			$editorPrefix = 'base3_group_rules[' . $group['name'] . ']';
			$editorRows = $group['rows'];
			$allowGroups = false;
			$allowRoles = true;
			require __DIR__ . '/AuthorizationAudienceEditor.php';
			?>
			<p class="base3-audience-hint"><?php echo $esc($t('roles_hint')); ?></p>
		<?php else: ?>
			<p class="base3-group-summary"><?php echo $esc($t('locked_hint')); ?></p>
			<p class="base3-group-summary"><code><?php echo $esc(json_encode($group['expression'], $jsonFlags)); ?></code></p>
		<?php endif; ?>
	<?php elseif ($mode === 'create'): ?>
		<div class="base3-audience-properties">
			<label class="base3-audience-field"><?php echo $esc($t('group_name')); ?>
				<input type="text" name="base3_group_name" pattern="[a-z][a-z0-9_\-]{1,63}" maxlength="64" placeholder="my_project_group" required>
			</label>
			<label class="base3-audience-field"><?php echo $esc($t('description')); ?>
				<input type="text" name="base3_group_description" maxlength="250" required>
			</label>
		</div>
	<?php elseif ($mode === 'remove'): ?>
		<p><?php echo $esc(sprintf($t('remove_confirm'), (string)$group['name'])); ?></p>
		<p class="base3-audience-hint"><?php echo $esc($t('remove_hint')); ?></p>
	<?php elseif ($mode === 'fallback'): ?>
		<label class="base3-audience-field"><?php echo $esc($t('default_group')); ?>
			<select name="base3_default_group">
				<option value=""><?php echo $esc($t('default_none')); ?></option>
				<?php foreach ($entries as $entry): ?>
					<?php if (!$entry['editable'] || in_array($entry['name'], ['development', 'administration'], true)) continue; ?>
					<option value="<?php echo $esc($entry['name']); ?>"<?php echo $defaultGroup === $entry['name'] ? ' selected' : ''; ?>><?php echo $esc($entry['name']); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<p class="base3-audience-hint"><?php echo $esc($t('default_hint')); ?></p>
	<?php endif; ?>
	<input type="hidden" name="base3_group_action" value="<?php echo $esc($submitAction); ?>">
	<input type="hidden" name="base3_group_csrf" value="<?php echo $esc($csrf); ?>">
</form>
<?php
return;
endif;
require __DIR__ . '/AuthorizationAudienceSummary.php';
$gridKind = 'group';
$kinds = ['user', 'role', 'criterion', 'expression'];
$gridRows = [];
foreach ($entries as $entry) {
	$gridRows[] = [
		'name' => $entry['name'],
		'description' => $entry['description'],
		'source' => $entry['source'],
		'editability' => $entry['editable'] ? 'editable' : 'locked',
		'codeMembership' => $entry['codeCriteria'] !== [] ? 'fixed' : 'none',
		'fallbackState' => $defaultGroup === $entry['name'] ? 'yes' : 'no'
	] + $summarizeAudience($entry['rows']);
}
$gridOptionsTemplate = __DIR__ . '/AuthorizationGroupsGridOptions.php';
require __DIR__ . '/AuthorizationAudienceStyles.php';
require __DIR__ . '/AuthorizationAudienceScript.php';
require __DIR__ . '/AuthorizationAudienceGrid.php';
