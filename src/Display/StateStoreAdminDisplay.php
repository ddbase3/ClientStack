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
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class StateStoreAdminDisplay implements IDisplay {

		public function __construct(
				private readonly IRequest $request,
				private readonly IMvcView $view,
				private readonly IAssetResolver $assetResolver,
				private readonly IDatabase $database,
				private readonly ILinkTargetService $linkTargetService,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

		public static function getName(): string {
				return 'statestoreadmindisplay';
		}

		public function setData($data) {
				// no-op
		}

		public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\ClientStack\SettingsTab\StatestoreadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

				$out = strtolower((string) $out);

				if($out === 'json') {
						return $this->handleJson($final);
				}

				return $this->handleHtml();
		}

		public function getHelp(): string {
				return 'Help of StateStoreAdminDisplay';
		}

		private function handleHtml(): string {
				$this->view->setPath(dirname(__DIR__, 2));
				$this->view->setTemplate('Display/StateStoreAdminDisplay.php');

				$this->view->assign(
						'service',
						$this->linkTargetService->getLink(
								[
										'name' => self::getName(),
										'out' => 'json'
								]
						)
				);

				$this->view->assign(
						'modularGridCssUrl',
						$this->assetResolver->resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css')
				);

				$this->view->assign(
						'modularGridJsUrl',
						$this->assetResolver->resolve('plugin/ClientStack/assets/modulargrid/index.js')
				);

				$this->view->assign(
						'modularDialogCssUrl',
						$this->assetResolver->resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css')
				);

				$this->view->assign(
						'modularDialogJsUrl',
						$this->assetResolver->resolve('plugin/ClientStack/assets/modulardialog/index.js')
				);

				$this->view->assign('typeOptions', $this->getTypeOptions());
				$this->view->assign('expiresStateOptions', $this->getExpiresStateOptions());

				return $this->view->loadTemplate();
		}

		private function handleJson(bool $final = false): string {
				$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR;

				try {
						$json = json_encode($this->buildJsonResponse(), $flags);
				}
				catch(Throwable $e) {
						$json = json_encode([
								'ok' => false,
								'error' => 'State store request failed.',
								'details' => $e->getMessage(),
						], $flags | JSON_INVALID_UTF8_SUBSTITUTE);
				}

				if($final && !headers_sent()) {
						header('Content-Type: application/json; charset=utf-8');
				}

				return $json;
		}

		/**
		 * @return array<string, mixed>
		 */
		private function buildJsonResponse(): array {
				$payload = $this->request->getJsonBody();

				if(!is_array($payload)) {
						$payload = [];
				}

				$request = $this->normalizeRequest($payload);

				if($request['mode'] === 'record') {
						return $this->buildRecordResponse($request['id']);
				}

				if($request['mode'] === 'save') {
						return $this->buildSaveResponse($payload);
				}

				if($request['mode'] === 'delete') {
						return $this->buildDeleteResponse($request['id']);
				}

				return $this->buildPageResponse($request);
		}

		/**
		 * @param array<string, mixed> $payload
		 * @return array<string, mixed>
		 */
		private function normalizeRequest(array $payload): array {
				$mode = 'page';
				$allowedModes = ['page', 'record', 'save', 'delete'];

				if(isset($payload['mode']) && is_string($payload['mode']) && in_array($payload['mode'], $allowedModes, true)) {
						$mode = $payload['mode'];
				}

				$page = isset($payload['page']) ? (int) $payload['page'] : 1;
				$page = max(1, $page);

				$pageSize = isset($payload['pageSize']) ? (int) $payload['pageSize'] : 50;
				$pageSize = max(1, min(250, $pageSize));

				$search = '';
				if(isset($payload['search']) && is_scalar($payload['search'])) {
						$search = trim((string) $payload['search']);
				}

				$id = '';
				if(isset($payload['id']) && is_scalar($payload['id'])) {
						$id = trim((string) $payload['id']);
				}

				return [
						'mode' => $mode,
						'page' => $page,
						'pageSize' => $pageSize,
						'search' => $search,
						'id' => $id,
						'sort' => $this->normalizeSort($payload['sort'] ?? null),
						'filters' => $this->normalizeFilters($payload['filters'] ?? null),
				];
		}

		/**
		 * @param mixed $sortPayload
		 * @return array<string, string>
		 */
		private function normalizeSort(mixed $sortPayload): array {
				$allowedKeys = ['key', 'type', 'value_preview', 'stored_value_preview', 'updated_at', 'expires_at', 'expires_state'];

				$sort = [
						'key' => 'key',
						'dir' => 'asc',
						'type' => 'string',
				];

				if(!is_array($sortPayload) || count($sortPayload) === 0) {
						return $sort;
				}

				$first = reset($sortPayload);

				if(!is_array($first)) {
						return $sort;
				}

				$key = isset($first['key']) && is_scalar($first['key']) ? (string) $first['key'] : 'key';
				if(!in_array($key, $allowedKeys, true)) {
						$key = 'key';
				}

				$dir = isset($first['dir']) && is_scalar($first['dir']) ? strtolower((string) $first['dir']) : 'asc';
				$dir = $dir === 'desc' ? 'desc' : 'asc';

				return [
						'key' => $key,
						'dir' => $dir,
						'type' => 'string',
				];
		}

		/**
		 * @param mixed $filtersPayload
		 * @return array<string, string>
		 */
		private function normalizeFilters(mixed $filtersPayload): array {
				$result = [
						'key' => '',
						'type' => '',
						'expires_state' => '',
				];

				if(!is_array($filtersPayload)) {
						return $result;
				}

				foreach(array_keys($result) as $key) {
						if(isset($filtersPayload[$key]) && is_scalar($filtersPayload[$key])) {
								$result[$key] = trim((string) $filtersPayload[$key]);
						}
				}

				if($result['type'] !== '' && !in_array($result['type'], $this->getAllowedTypes(), true)) {
						$result['type'] = '';
				}

				if($result['expires_state'] !== '' && !in_array($result['expires_state'], $this->getAllowedExpiresStates(), true)) {
						$result['expires_state'] = '';
				}

				return $result;
		}

		/**
		 * @param array<string, mixed> $request
		 * @return array<string, mixed>
		 */
		private function buildPageResponse(array $request): array {
				$this->requireDatabaseConnection();

				// Keep the large stored values inside the database. Only the requested page
				// of bounded previews crosses the connection; record() loads one full value.
				$source = $this->buildListSource();
				$where = $this->buildListWhere($request);
				$total = (int) $this->database->scalarQuery("SELECT COUNT(*) FROM ($source) AS entries $where");
				$this->requireSuccessfulQuery();

				$page = (int) $request['page'];
				$pageSize = (int) $request['pageSize'];
				$totalPages = (int) ceil($total / $pageSize);
				$data = [];
				if($page <= $totalPages) {
						$offset = ($page - 1) * $pageSize;
						$preview = $this->listPreviewExpression('`value_text`');
						$rawPreview = $this->listPreviewExpression('`raw_value`');
						$sort = $request['sort'];
						// normalizeSort() allowlists the identifier and direction.
						$order = '`' . $sort['key'] . '` ' . strtoupper($sort['dir']);
						if($sort['key'] !== 'key') {
								$order .= ', `key` ' . strtoupper($sort['dir']);
						}
						$sql = "SELECT `key`, `type`, `updated_at`, `expires_at`, `expires_state`,
								$preview AS `value_preview`, $rawPreview AS `stored_value_preview`
								FROM ($source) AS entries $where ORDER BY $order LIMIT $pageSize OFFSET $offset";
						$rows = $this->database->multiQuery($sql);
						$this->requireSuccessfulQuery();
						foreach($rows as $row) {
								$data[] = $this->normalizeListRow($row);
						}
				}

				return [
						'ok' => true,
						'mode' => 'page',
						'data' => array_values($data),
						'groups' => [],
						'page' => $page,
						'pageSize' => $pageSize,
						'total' => $total,
						'totalPages' => $totalPages,
						'hasMore' => $page < $totalPages,
						'nextCursor' => null,
						'appliedSearch' => $request['search'],
						'appliedSort' => [$request['sort']],
						'appliedFilters' => $request['filters'],
						'appliedGroup' => [],
				];
		}

		/**
		 * @return array<string, mixed>
		 */
		private function buildRecordResponse(string $id): array {
				$key = $this->decodeId($id);

				if($key === null) {
						return [
								'ok' => false,
								'mode' => 'record',
								'found' => false,
								'error' => 'Invalid state store id.',
								'record' => null,
						];
				}

				$row = $this->loadRow($key);

				if($row === null) {
						return [
								'ok' => false,
								'mode' => 'record',
								'found' => false,
								'error' => 'State store entry not found.',
								'record' => null,
						];
				}

				return [
						'ok' => true,
						'mode' => 'record',
						'found' => true,
						'record' => $row,
				];
		}

		/**
		 * @param array<string, mixed> $payload
		 * @return array<string, mixed>
		 */
		private function buildSaveResponse(array $payload): array {
				$key = $this->decodeId($this->readString($payload, 'id'));
				$type = $this->normalizeValueType($this->readString($payload, 'type'));
				$rawValue = $payload['value'] ?? '';

				if($key === null) {
						return $this->buildErrorResponse('Invalid state store id.', 'save');
				}

				if(!$this->recordExists($key)) {
						return $this->buildErrorResponse('State store entry not found.', 'save');
				}

				try {
						$value = $this->decodeEditorValue($type, $rawValue);
						$storedValue = $this->encodeStoredValue($type, $value);
				}
				catch(Throwable $e) {
						return $this->buildErrorResponse($e->getMessage(), 'save');
				}

				try {
						$this->updateValue($key, $storedValue);
				}
				catch(Throwable $e) {
						return $this->buildErrorResponse('Failed to save state store value: ' . $e->getMessage(), 'save');
				}

				$row = $this->loadRow($key);

				return [
						'ok' => true,
						'mode' => 'save',
						'action' => 'saved',
						'record' => $row,
				];
		}

		/**
		 * @return array<string, mixed>
		 */
		private function buildDeleteResponse(string $id): array {
				$key = $this->decodeId($id);

				if($key === null) {
						return $this->buildErrorResponse('Invalid state store id.', 'delete');
				}

				if(!$this->recordExists($key)) {
						return $this->buildErrorResponse('State store entry not found.', 'delete');
				}

				try {
						$this->deleteValue($key);
				}
				catch(Throwable $e) {
						return $this->buildErrorResponse('Failed to delete state store entry: ' . $e->getMessage(), 'delete');
				}

				return [
						'ok' => true,
						'mode' => 'delete',
						'action' => 'deleted',
						'key' => $key,
				];
		}

		private function requireDatabaseConnection(): void {
				$this->database->connect();
				if(!$this->database->connected()) {
						throw new RuntimeException('Database connection could not be established.');
				}
		}

		private function requireSuccessfulQuery(): void {
				if($this->database->isError()) {
						throw new RuntimeException('State store database query failed.');
				}
		}

		/**
		 * SQL projection shared by counting and fetching a filtered list page.
		 * JSON functions are evaluated on valid JSON only (MySQL/MariaDB).
		 */
		private function buildListSource(): string {
				$jsonType = "CASE WHEN JSON_VALID(`value`) = 1 THEN JSON_TYPE(`value`) ELSE 'RAW' END";
				$expires = $this->quote(date('Y-m-d H:i:s'));
				return "SELECT `key`, `updated_at`, `expires_at`, `value` AS `raw_value`,
						CASE ($jsonType)
								WHEN 'STRING' THEN 'string'
								WHEN 'INTEGER' THEN 'int'
								WHEN 'DOUBLE' THEN 'float'
								WHEN 'DECIMAL' THEN 'float'
								WHEN 'BOOLEAN' THEN 'bool'
								WHEN 'ARRAY' THEN 'array'
								WHEN 'OBJECT' THEN 'array'
								WHEN 'NULL' THEN 'null'
								ELSE 'raw'
						END AS `type`,
						CASE WHEN ($jsonType) = 'STRING' THEN JSON_UNQUOTE(`value`) ELSE `value` END AS `value_text`,
						CASE WHEN `expires_at` IS NULL THEN 'persistent'
								WHEN `expires_at` < $expires THEN 'expired' ELSE 'active' END AS `expires_state`
						FROM `base3_statestore`";
		}

		private function listPreviewExpression(string $expression): string {
				return "CASE WHEN CHAR_LENGTH($expression) > 220 THEN CONCAT(LEFT($expression, 219), '…') ELSE $expression END";
		}

		/** @param array<string, mixed> $request Normalized list request. */
		private function buildListWhere(array $request): string {
				$clauses = [];
				if($request['search'] !== '') {
						$needle = $this->quote($request['search']);
						$fields = ['key', 'type', 'value_text', 'raw_value', 'updated_at', 'expires_at', 'expires_state'];
						$clauses[] = '(' . implode(' OR ', array_map(
								static fn(string $field): string => "LOCATE(LOWER($needle), LOWER(COALESCE(`$field`, ''))) > 0",
								$fields
						)) . ')';
				}
				$filters = $request['filters'];
				if($filters['key'] !== '') {
						$needle = $this->quote($filters['key']);
						$clauses[] = "LOCATE(LOWER($needle), LOWER(`key`)) > 0";
				}
				foreach(['type', 'expires_state'] as $field) {
						if($filters[$field] !== '') {
								$clauses[] = "`$field` = " . $this->quote($filters[$field]);
						}
				}
				return $clauses ? 'WHERE ' . implode(' AND ', $clauses) : '';
		}

		/** @param array<string, mixed> $row Bounded SQL list projection. */
		private function normalizeListRow(array $row): array {
				$key = $this->readRowString($row, 'key');
				$type = $this->readRowString($row, 'type');
				$expiresAt = $this->readRowString($row, 'expires_at');
				$expiresState = $this->readRowString($row, 'expires_state');
				return [
						'id' => $this->encodeId($key),
						'key' => $key,
						'type' => $type,
						'value_preview' => $this->readRowString($row, 'value_preview'),
						'stored_value_preview' => $this->readRowString($row, 'stored_value_preview'),
						'updated_at' => $this->readRowString($row, 'updated_at'),
						'expires_at' => $expiresAt,
						'expires_state' => $expiresState,
						'expires_label' => $this->formatExpiresLabel($expiresAt, $expiresState),
				];
		}

		private function recordExists(string $key): bool {
				$this->requireDatabaseConnection();
				$found = $this->database->scalarQuery("SELECT 1 FROM `base3_statestore` WHERE `key` = " . $this->quote($key) . " LIMIT 1");
				$this->requireSuccessfulQuery();
				return $found !== null;
		}

		/**
		 * @return array<string, mixed>|null
		 */
		private function loadRow(string $key): ?array {
				$this->requireDatabaseConnection();

				$sql = "
						SELECT
								`key`,
								`value`,
								`updated_at`,
								`expires_at`
						FROM
								`base3_statestore`
						WHERE
								`key` = " . $this->quote($key) . "
						LIMIT 1
				";

				$row = $this->database->singleQuery($sql);
				$this->requireSuccessfulQuery();

				if(!is_array($row)) {
						return null;
				}

				return $this->normalizeRow($row);
		}

		/**
		 * @param array<string, mixed> $row
		 * @return array<string, mixed>
		 */
		private function normalizeRow(array $row): array {
				$key = $this->readRowString($row, 'key');
				$rawValue = $this->readRowString($row, 'value');
				$updatedAt = $this->readRowString($row, 'updated_at');
				$expiresAt = $this->readRowString($row, 'expires_at');
				$decoded = $this->decodeStoredValue($rawValue);

				$type = $decoded['is_json'] ? $this->detectValueType($decoded['value']) : 'raw';
				$valueText = $decoded['is_json']
						? $this->formatValueText($decoded['value'], $type)
						: $rawValue;

				$valuePreview = $this->shorten($valueText, 220);
				$expiresState = $this->detectExpiresState($expiresAt);

				return [
						'id' => $this->encodeId($key),
						'key' => $key,
						'type' => $type,
						'value_preview' => $valuePreview,
						'value_text' => $valueText,
						'value_edit' => $decoded['is_json']
								? $this->formatEditorValue($decoded['value'], $type)
								: $rawValue,
						'stored_value_raw' => $rawValue,
						'is_json' => $decoded['is_json'],
						'is_array' => $type === 'array',
						'is_scalar' => in_array($type, ['string', 'int', 'float', 'bool', 'null'], true),
						'updated_at' => $updatedAt,
						'expires_at' => $expiresAt,
						'expires_state' => $expiresState,
						'expires_label' => $this->formatExpiresLabel($expiresAt, $expiresState),
				];
		}

		/**
		 * @return array{is_json: bool, value: mixed}
		 */
		private function decodeStoredValue(string $rawValue): array {
				$value = json_decode($rawValue, true);

				if(json_last_error() === JSON_ERROR_NONE) {
						return [
								'is_json' => true,
								'value' => $value,
						];
				}

				return [
						'is_json' => false,
						'value' => $rawValue,
				];
		}

		private function updateValue(string $key, string $storedValue): void {
				$sql = "
						UPDATE
								`base3_statestore`
						SET
								`value` = " . $this->quote($storedValue) . ",
								`updated_at` = NOW()
						WHERE
								`key` = " . $this->quote($key) . "
						LIMIT 1
				";

				$this->database->nonQuery($sql);
				$this->requireSuccessfulQuery();
		}

		private function deleteValue(string $key): void {
				$sql = "
						DELETE FROM
								`base3_statestore`
						WHERE
								`key` = " . $this->quote($key) . "
						LIMIT 1
				";

				$this->database->nonQuery($sql);
				$this->requireSuccessfulQuery();
		}

		private function detectValueType(mixed $value): string {
				if($value === null) {
						return 'null';
				}

				if(is_bool($value)) {
						return 'bool';
				}

				if(is_int($value)) {
						return 'int';
				}

				if(is_float($value)) {
						return 'float';
				}

				if(is_array($value) || is_object($value)) {
						return 'array';
				}

				return 'string';
		}

		private function normalizeValueType(string $type): string {
				$type = strtolower(trim($type));

				if(!in_array($type, $this->getAllowedTypes(), true)) {
						return 'string';
				}

				return $type;
		}

		/**
		 * @return array<int, string>
		 */
		private function getAllowedTypes(): array {
				return ['string', 'int', 'float', 'bool', 'array', 'null', 'raw'];
		}

		/**
		 * @return array<int, string>
		 */
		private function getAllowedExpiresStates(): array {
				return ['persistent', 'active', 'expired'];
		}

		private function decodeEditorValue(string $type, mixed $value): mixed {
				if($type === 'null') {
						return null;
				}

				if($type === 'array') {
						return $this->decodeArrayEditorValue($value);
				}

				if(is_array($value) || is_object($value)) {
						$value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				}

				if($type === 'raw') {
						return (string) $value;
				}

				$text = trim((string) $value);

				if($type === 'bool') {
						return $this->decodeBoolEditorValue($text);
				}

				if($type === 'int') {
						if($text === '' || preg_match('/^-?\d+$/', $text) !== 1) {
								throw new InvalidArgumentException('Integer values must contain a valid integer.');
						}

						return (int) $text;
				}

				if($type === 'float') {
						if($text === '' || !is_numeric($text)) {
								throw new InvalidArgumentException('Float values must contain a valid number.');
						}

						return (float) $text;
				}

				return (string) $value;
		}

		private function encodeStoredValue(string $type, mixed $value): string {
				if($type === 'raw') {
						return (string) $value;
				}

				$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

				if(!is_string($json)) {
						throw new RuntimeException('Failed to encode state store value as JSON.');
				}

				return $json;
		}

		private function decodeBoolEditorValue(string $value): bool {
				$value = strtolower(trim($value));

				if(in_array($value, ['1', 'true', 'yes', 'on'], true)) {
						return true;
				}

				if(in_array($value, ['0', 'false', 'no', 'off', ''], true)) {
						return false;
				}

				throw new InvalidArgumentException('Boolean values must be true/false, yes/no, on/off or 1/0.');
		}

		private function decodeArrayEditorValue(mixed $value): array {
				if(is_array($value)) {
						return $value;
				}

				$text = trim((string) $value);

				if($text === '') {
						return [];
				}

				$decoded = json_decode($text, true);

				if(json_last_error() !== JSON_ERROR_NONE) {
						throw new InvalidArgumentException('Array values must contain valid JSON: ' . json_last_error_msg());
				}

				if(!is_array($decoded)) {
						throw new InvalidArgumentException('Array JSON must decode to a PHP array.');
				}

				return $decoded;
		}

		private function formatValueText(mixed $value, string $type): string {
				if($type === 'array') {
						return $this->formatJson($value);
				}

				if($type === 'bool') {
						return $value ? 'true' : 'false';
				}

				if($type === 'null') {
						return 'null';
				}

				return (string) $value;
		}

		private function formatEditorValue(mixed $value, string $type): string {
				if($type === 'array') {
						return $this->formatJson($value);
				}

				if($type === 'bool') {
						return $value ? 'true' : 'false';
				}

				if($type === 'null') {
						return '';
				}

				return (string) $value;
		}

		private function formatJson(mixed $value): string {
				$json = json_encode(
						$value,
						JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
				);

				if(!is_string($json)) {
						throw new RuntimeException('Failed to encode JSON value.');
				}

				return $json;
		}

		private function detectExpiresState(string $expiresAt): string {
				if($expiresAt === '') {
						return 'persistent';
				}

				$timestamp = strtotime($expiresAt);

				if($timestamp !== false && $timestamp < time()) {
						return 'expired';
				}

				return 'active';
		}

		private function formatExpiresLabel(string $expiresAt, string $expiresState): string {
				if($expiresState === 'persistent') {
						return 'Never';
				}

				if($expiresState === 'expired') {
						return $expiresAt . ' (expired)';
				}

				return $expiresAt;
		}

		private function shorten(string $value, int $maxLength): string {
				if(preg_match('/\A(.{' . ($maxLength - 1) . '}).{2}/us', $value, $matches) === 1) {
						return $matches[1] . '…';
				}

				return $value;
		}

		private function encodeId(string $key): string {
				$json = json_encode(
						[
								'key' => $key,
						],
						JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
				);

				if(!is_string($json)) {
						return '';
				}

				return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
		}

		private function decodeId(string $id): ?string {
				$id = trim($id);

				if($id === '') {
						return null;
				}

				$padding = strlen($id) % 4;
				if($padding > 0) {
						$id .= str_repeat('=', 4 - $padding);
				}

				$json = base64_decode(strtr($id, '-_', '+/'), true);

				if(!is_string($json)) {
						return null;
				}

				$decoded = json_decode($json, true);

				if(!is_array($decoded)) {
						return null;
				}

				$key = isset($decoded['key']) && is_scalar($decoded['key']) ? trim((string) $decoded['key']) : '';

				if($key === '') {
						return null;
				}

				return $key;
		}

		/**
		 * @param array<string, mixed> $payload
		 */
		private function readString(array $payload, string $key): string {
				if(!isset($payload[$key]) || !is_scalar($payload[$key])) {
						return '';
				}

				return trim((string) $payload[$key]);
		}

		/**
		 * @param array<string, mixed> $row
		 */
		private function readRowString(array $row, string $key): string {
				if(!isset($row[$key]) || $row[$key] === null) {
						return '';
				}

				if(is_scalar($row[$key])) {
						return (string) $row[$key];
				}

				return '';
		}

		private function quote(string $value): string {
				return "'" . $this->database->escape($value) . "'";
		}

		/**
		 * @return array<int, array<string, string>>
		 */
		private function getTypeOptions(): array {
				return [
						[
								'value' => '',
								'label' => 'All types',
						],
						[
								'value' => 'string',
								'label' => 'String',
						],
						[
								'value' => 'int',
								'label' => 'Integer',
						],
						[
								'value' => 'float',
								'label' => 'Float',
						],
						[
								'value' => 'bool',
								'label' => 'Boolean',
						],
						[
								'value' => 'array',
								'label' => 'Array / JSON',
						],
						[
								'value' => 'null',
								'label' => 'Null',
						],
						[
								'value' => 'raw',
								'label' => 'Raw text',
						],
				];
		}

		/**
		 * @return array<int, array<string, string>>
		 */
		private function getExpiresStateOptions(): array {
				return [
						[
								'value' => '',
								'label' => 'All expiration states',
						],
						[
								'value' => 'persistent',
								'label' => 'Persistent',
						],
						[
								'value' => 'active',
								'label' => 'Active expiration',
						],
						[
								'value' => 'expired',
								'label' => 'Expired',
						],
				];
		}

		/**
		 * @return array<string, mixed>
		 */
		private function buildErrorResponse(string $message, string $mode): array {
				return [
						'ok' => false,
						'mode' => $mode,
						'error' => $message,
				];
		}

}
