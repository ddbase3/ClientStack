<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of ClientStack for BASE3 Framework.
 *
 * ClientStack provides shared browser components and record transfer integration.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de
 * https://github.com/ddbase3/ClientStack
 **********************************************************************/


namespace Base3\ClientStack\Service;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IRequest;
use Base3\ResourceFoundation\Api\IReportExporter;
use Base3\ResourceFoundation\Dto\QueryResult;
use InvalidArgumentException;
use Throwable;

/**
 * Serializes authorized record collections (optionally bounded) through the installed report exporters.
 * The calling display has already authorized the request and owns the rows, predicates
 * and safe projection. This class does not read settings, resolve secrets or authorize.
 */
final class RecordExport {

	private const FORMATS = ['jsonreportexporter' => 'JSON', 'csvreportexporter' => 'CSV'];

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly \Closure $translate,
		private readonly \Closure $validateId
	) {}

	/**
	 * Export POSTs use the same request-origin boundary as the existing provider operations.
	 * @param IRequest $request Current HTTP request.
	 * @return bool Whether the POST is an allowed same-origin AJAX request.
	 */
	public static function isSameOriginPost(IRequest $request): bool {
		return strtoupper((string)$request->server('REQUEST_METHOD', '')) === 'POST'
			&& $request->server('HTTP_X_REQUESTED_WITH', '') === 'XMLHttpRequest'
			&& !in_array($request->server('HTTP_SEC_FETCH_SITE', ''), ['cross-site', 'same-site'], true);
	}

	private function text(string $key): string {
		return ($this->translate)($key);
	}

	private function resolveExporter(string $name): ?IReportExporter {
		if(!isset(self::FORMATS[$name])) return null;
		$exporter = $this->classMap->getInstanceByInterfaceName(IReportExporter::class, $name);
		return $exporter instanceof IReportExporter ? $exporter : null;
	}

	/**
	 * @param array<string,string> $fields Technical field names and owning translation keys.
	 */
	public function getOptions(array $fields): array {
		$exporters = [];
		foreach(self::FORMATS as $name => $label) {
			if($this->classMap->getClassByInterfaceName(IReportExporter::class, $name) !== null) $exporters[] = ['name' => $name, 'label' => $label];
		}
		$labels = [];
		foreach($fields as $key => $label) $labels[] = ['key' => $key, 'label' => $this->text($label)];
		return [
			'exporters' => $exporters,
			'defaultExporter' => 'jsonreportexporter',
			'fields' => $labels,
			'defaultFields' => array_keys($fields)
		];
	}

	/**
	 * @param array<string,mixed> $payload Export request with scope, fields, format and optional selection.
	 * @param array<string,string> $allowedFields Exportable record fields and translation keys.
	 * @param string $idKey Authoritative row identifier.
	 * @param string $filename Technical basename controlled by the domain display.
	 * @param callable(string,array):array $loadRows Returns ordered authorized rows, filtered only for filtered scope.
	 * @param callable(array,array):array $project Returns the safe record projection for the requested fields.
	 * @param bool $final Whether to emit HTTP attachment headers.
	 * @param int|null $maxOutputBytes Optional maximum size of the serialized file.
	 * @return string Complete file or non-success response; never a partial file.
	 */
	public function render(array $payload, array $allowedFields, string $idKey, string $filename, callable $loadRows, callable $project, bool $final, ?int $maxOutputBytes = null): string {
		try {
			$format = $payload['exporter'] ?? null;
			if(!is_string($format) || !isset(self::FORMATS[$format])) throw new InvalidArgumentException($this->text('export_invalid_exporter'));
			$scope = $payload['scope'] ?? null;
			if(!in_array($scope, ['selected', 'filtered', 'all'], true)) throw new InvalidArgumentException($this->text('export_invalid_scope'));
			$fields = $payload['fields'] ?? null;
			if(!is_array($fields) || $fields === []) throw new InvalidArgumentException($this->text('export_no_fields'));
			foreach($fields as $field) {
				if(!is_string($field) || !isset($allowedFields[$field])) throw new InvalidArgumentException($this->text('preset_export_invalid_request'));
			}
			$fields = array_values(array_unique($fields));
			$request = $payload['request'] ?? [];
			if(!is_array($request)) throw new InvalidArgumentException($this->text('preset_export_invalid_request'));
			$ids = [];
			if($scope === 'selected') {
				$selection = $payload['selectedRowIds'] ?? null;
				if(!is_array($selection) || $selection === []) throw new InvalidArgumentException($this->text('export_no_selection'));
				foreach($selection as $id) {
					if(!is_string($id) || !($this->validateId)($id)) throw new InvalidArgumentException($this->text('export_invalid_selection'));
					$ids[$id] = true;
				}
			}
			$rows = $loadRows($scope, $request);
			if($scope === 'selected') {
				$rows = array_values(array_filter($rows, static fn(array $row): bool => isset($ids[$row[$idKey]])));
				$found = array_fill_keys(array_column($rows, $idKey), true);
				if(count($rows) !== count($ids) || count($found) !== count($ids) || array_diff_key($ids, $found) !== []) throw new InvalidArgumentException($this->text('export_invalid_selection'));
			}
			$columns = array_map(static fn(string $field): array => ['name' => $field, 'label' => $field], $fields);
			$result = [];
			foreach($rows as $row) {
				$record = $project($row, $fields);
				$projected = [];
				foreach($fields as $field) $projected[$field] = $record[$field];
				$result[] = $projected;
			}
			$exporter = $this->resolveExporter($format);
			if($exporter === null) throw new InvalidArgumentException($this->text('export_invalid_exporter'));
			$exporter->setResult(new QueryResult($columns, $result));
			$content = $exporter->toString();
			if ($maxOutputBytes !== null && strlen($content) > $maxOutputBytes) throw new \LengthException('bytes');
			if($final && !headers_sent()) {
				header('Content-Type: ' . $exporter->getMimeType());
				header('Content-Disposition: attachment; filename="' . $filename . '.' . $exporter->getFileExtension() . '"');
				header('X-Content-Type-Options: nosniff');
				header('Cache-Control: private, no-store');
			}
			return $content;
		} catch(Throwable $e) {
			http_response_code($e instanceof \LengthException ? 413 : ($e instanceof InvalidArgumentException ? 400 : 500));
			if($final && !headers_sent()) {
				header('Content-Type: text/plain; charset=utf-8');
				header('Cache-Control: private, no-store');
			}
			return $this->text($e instanceof \LengthException ? 'export_too_large' : 'export_failed');
		}
	}

}
