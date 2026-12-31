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
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\ISystemService;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Api\IComponentResolver;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Hook\Api\IHookManager;
use Base3\CoreFoundation\ServiceSelector\Api\IServiceSelector;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\Language\Api\ILanguage;
use Base3\CoreFoundation\Accesscontrol\Api\IAccesscontrol;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IAssetResolver;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use InvalidArgumentException;

/**
 * Read-only metadata projection of the existing classmap and container key inventory.
 * Resolves registered interfaces through the existing container only when the
 * assigned class is needed. It never invokes methods on the resolved service.
 */
final class ServiceContractInventory {

	public const FIELDS = [
		'id', 'name', 'namespace', 'module', 'file', 'description', 'registered', 'service',
		'implementationCount', 'methodCount', 'documented', 'deprecated', 'parents',
		'constantCount', 'implementations', 'phpDoc', 'methods', 'constants', 'implementationDetails'
	];

	// Original curated list from ServicesAdminDisplay, without service resolution.
	private const PREFERRED = [
		IContainer::class,
		ISystemService::class,
		IRequest::class,
		IClassMap::class,
		IComponentResolver::class,
		IConfiguration::class,
		ISettingsStore::class,
		IHookManager::class,
		IServiceSelector::class,
		ILinkTargetService::class,
		ILogger::class,
		IDatabase::class,
		ISession::class,
		ILanguage::class,
		IAccesscontrol::class,
		IUsermanager::class,
		IEventManager::class,
		IStateStore::class,
		IMvcView::class,
		IAssetResolver::class,
	];

	private const SUMMARY = ['module','file','description','documented','deprecated','constantCount','implementationCount','methodCount','service'];

	private array $registered = [];
	private array $serviceClasses = [];
	private array $interfaces = [];
	private array $roots = [];

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly IContainer $container,
		private readonly IModuleRegistry $modules
	) {
		foreach ($this->modules->getModuleNames() as $module) {
			$path = $this->modules->getModulePath($module);
			if ($path !== null) $this->roots[$module] = rtrim(str_replace('\\', '/', realpath($path) ?: $path), '/') . '/';
		}
		uasort($this->roots, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
		// Native PHP and extension interfaces are already declared; checking only
		// loaded names avoids autoloading the complete classmap for the overview.
		$native = [];
		foreach (get_declared_interfaces() as $name) {
			if ((new ReflectionClass($name))->isInternal()) $native[strtolower($name)] = true;
		}
		foreach ($this->classMap->getInterfaces() as $name) {
			if (is_string($name) && $name !== '' && !isset($native[strtolower(ltrim($name, '\\'))])) {
				$this->interfaces[$name] = true;
			}
		}
		foreach ($this->container->getServiceList() as $name) {
			if (!is_string($name) || isset($native[strtolower(ltrim($name, '\\'))])) continue;
			if (isset($this->interfaces[$name])) $this->registered[$name] = $name;
			elseif (interface_exists($name)) {
				$type = new ReflectionClass($name);
				if (!$type->isInternal()) $this->registered[$type->getName()] ??= $name;
			}
		}
	}

	public function options(): array {
		$namespaces = [];
		foreach ($this->interfaces + $this->registered as $name => $_) {
			$pos = strrpos($name, '\\');
			$namespace = $pos === false ? '' : substr($name, 0, $pos);
			if ($namespace !== '') $namespaces[$namespace] = true;
		}
		$namespaces = array_keys($namespaces);
		$modules = array_keys($this->roots);
		sort($namespaces, SORT_NATURAL | SORT_FLAG_CASE);
		sort($modules, SORT_NATURAL | SORT_FLAG_CASE);
		return ['modules' => $modules, 'namespaces' => $namespaces];
	}

	private function source(ReflectionClass $type): array {
		$file = $type->getFileName();
		if ($file === false) return ['module' => null, 'file' => null];
		$file = str_replace('\\', '/', realpath($file) ?: $file);
		foreach ($this->roots as $module => $root) {
			if (str_starts_with($file, $root)) return ['module' => $module, 'file' => substr($file, strlen($root))];
		}
		return ['module' => null, 'file' => null];
	}

	/**
	 * Normalize a PHPDoc block to its textual contents. Preserve paragraphs,
	 * tags, list markers and indentation inside the comment, not PHP syntax.
	 */
	private function doc(string|false $doc): string {
		if ($doc === false) return '';
		$doc = trim(str_replace(["\r\n", "\r"], "\n", $doc));
		$doc = preg_replace('~\*/$~', '', $doc) ?? '';
		$doc = preg_replace('~^/\*\*+~', '', $doc) ?? '';
		$doc = preg_replace('~^[ \t]*\*[ \t]?~m', '', $doc) ?? '';
		$doc = trim($doc);
		// Redact deployment-specific paths, retain the original documentation otherwise.
		foreach ($this->roots as $module => $root) {
			$doc = str_replace([$root, str_replace('/', '\\', $root)], $module . '/', $doc);
		}
		return $doc;
	}

	private function description(string $doc): string {
		$lines = preg_split('/\R/', $doc) ?: [];
		$summary = [];
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line === '' && $summary !== []) break;
			if ($line === '') continue;
			if (str_starts_with($line, '@')) break;
			$summary[] = $line;
		}
		$description = implode(' ', $summary);
		return strlen($description) > 1024 ? (function_exists('mb_strcut') ? mb_strcut($description, 0, 1024, 'UTF-8') : substr($description, 0, 1024)) : $description;
	}

	private function base(string $name): array {
		$pos = strrpos($name, '\\');
		return [
			'id' => $name, 'name' => $pos === false ? $name : substr($name, $pos + 1),
			'namespace' => $pos === false ? '' : substr($name, 0, $pos),
			'registered' => isset($this->registered[$name])
		];
	}

	/**
	 * Resolve the real container assignment, not a classmap candidate.
	 * The container may execute the existing factory/constructor. Keep only the
	 * named class for this request, also for non-shared services used by sort/search.
	 * A non-service value is not a valid assignment; a failed factory is an error.
	 *
	 * @param string $name Inventory interface identity.
	 * @return ?string Concrete named class implementing the interface, or null if unavailable.
	 * @throws \RuntimeException If the registered entry cannot be resolved successfully.
	 */
	private function serviceClass(string $name): ?string {
		if (!isset($this->registered[$name])) return null;
		if (!array_key_exists($name, $this->serviceClasses)) {
			try {
				$instance = $this->container->get($this->registered[$name]);
			} catch (\Throwable $error) {
				// A factory failure is a server error, not an invalid user query.
				throw new \RuntimeException('Service resolution failed for ' . $name, 0, $error);
			}
			$class = is_object($instance) && is_a($instance, $name) ? get_class($instance) : null;
			// Anonymous class names include implementation-specific absolute paths.
			$this->serviceClasses[$name] = $class !== null && !str_contains($class, "\0") ? $class : null;
		}
		return $this->serviceClasses[$name];
	}

	private function implementations(string $name): array {
		$classes = array_values(array_unique($this->classMap->getClassesByInterface($name)));
		sort($classes, SORT_STRING);
		return $classes;
	}

	/**
	 * Lightweight fields only: no parameter/default values, method PHPDoc or class details.
	 */
	private function summary(string $name, array $fields = self::SUMMARY): array {
		$row = $this->base($name);
		$type = null;
		$reflect = static function() use (&$type, $name): ReflectionClass {
			return $type ??= new ReflectionClass($name);
		};
		if (array_intersect($fields, ['module','file']) !== []) $row += $this->source($reflect());
		if (array_intersect($fields, ['description','documented','deprecated']) !== []) {
			$doc = $this->doc($reflect()->getDocComment());
			$row += ['description' => $this->description($doc), 'documented' => $doc !== '',
				'deprecated' => preg_match('/@deprecated\b/i', $doc) === 1];
		}
		if (in_array('inherited', $fields, true)) $row['inherited'] = $reflect()->getInterfaceNames() !== [];
		if (in_array('parents', $fields, true)) $row['parents'] = $reflect()->getInterfaceNames();
		if (in_array('constantCount', $fields, true)) $row['constantCount'] = count($reflect()->getReflectionConstants());
		if (in_array('implementationCount', $fields, true)) $row['implementationCount'] = count($this->implementations($name));
		if (in_array('methodCount', $fields, true)) $row['methodCount'] = count($reflect()->getMethods());
		if (in_array('service', $fields, true)) $row['service'] = $this->serviceClass($name);
		return $row;
	}

	private function matches(string $haystack, array $terms): bool {
		foreach ($terms as $term) {
			if ((function_exists('mb_stripos') ? mb_stripos($haystack, $term, 0, 'UTF-8') : stripos($haystack, $term)) === false) return false;
		}
		return true;
	}

	private function names(string $scope): array {
		return array_keys(match ($scope) {
			'preferred' => array_intersect_key($this->interfaces + $this->registered, array_fill_keys(self::PREFERRED, true)),
			'container' => $this->registered,
			'all' => $this->interfaces + $this->registered,
			default => throw new InvalidArgumentException('scope')
		});
	}

	public function validateRequest(array $request): array {
		$filters = $request['filters'] ?? [];
		if (!is_array($filters)) throw new InvalidArgumentException('filters');
		$allowed = ['scope', 'module', 'namespace', 'implementations', 'documented', 'inherited', 'deprecated', 'methodCount'];
		foreach ($filters as $key => $value) {
			if (!in_array($key, $allowed, true) || (!is_string($value) && !is_int($value))) throw new InvalidArgumentException('filters');
			$filters[$key] = (string)$value;
		}
		$filters['scope'] = $filters['scope'] ?? 'preferred';
		if ($filters['scope'] === '') $filters['scope'] = 'all';
		$this->names($filters['scope']);
		foreach (['implementations','documented','inherited','deprecated'] as $key) {
			if (!in_array($filters[$key] ?? '', ['', '0', '1'], true)) throw new InvalidArgumentException('filters');
		}
		if (($filters['module'] ?? '') !== '' && !isset($this->roots[$filters['module']])) throw new InvalidArgumentException('module');
		if (($filters['namespace'] ?? '') !== '' && !in_array($filters['namespace'], $this->options()['namespaces'], true)) throw new InvalidArgumentException('namespace');
		if (($filters['methodCount'] ?? '') !== '' && !ctype_digit($filters['methodCount'])) throw new InvalidArgumentException('methods');
		$search = $request['search'] ?? '';
		$sort = $request['sort'] ?? 'name';
		$direction = $request['direction'] ?? 'asc';
		if (!is_string($search) || strlen($search) > 1024 || !in_array($sort, ['id','name','namespace','module','file','description','registered','service','implementationCount','methodCount','documented','deprecated','constantCount'], true) || !in_array($direction, ['asc','desc'], true)) throw new InvalidArgumentException('query');
		return ['filters' => $filters, 'search' => trim($search), 'sort' => $sort, 'direction' => $direction];
	}

	/**
	 * Query the finite runtime classmap inventory. Reflect only the minimal fields necessary
	 * for active predicates/sort; hydrate remaining summary fields after pagination.
	 * Resolve assignments only for matching service sorts, searches needing the
	 * assignment, and requested page/projection fields.
	 */
	public function query(array $request, bool $unfiltered = false): array {
		$query = $this->validateRequest($request);
		$filters = $query['filters'];
		if ($unfiltered) $filters = ['scope' => $filters['scope']];
		$search = $unfiltered ? '' : $query['search'];
		$sort = $query['sort'];
		$rows = [];
		$required = [];
		if ($sort !== 'service' && in_array($sort, self::SUMMARY, true)) $required[] = $sort;
		$filterFields = ['module'=>'module','implementations'=>'implementationCount','documented'=>'documented','inherited'=>'inherited','deprecated'=>'deprecated','methodCount'=>'methodCount'];
		foreach ($filterFields as $key => $field) if (($filters[$key] ?? '') !== '') $required[] = $field;
		$names = $this->names($filters['scope']);
		// Exact short names and FQCNs identify contracts, not implementations
		// or comments that happen to mention those names. No reflection needed.
		$exact = [];
		if ($search !== '') {
			$needle = ltrim($search, '\\');
			$qualified = str_contains($needle, '\\');
			foreach ($this->interfaces + $this->registered as $name => $_) {
				$pos = strrpos($name, '\\');
				$candidate = $qualified || $pos === false ? $name : substr($name, $pos + 1);
				if (strcasecmp($candidate, $needle) === 0) $exact[$name] = true;
			}
		}
		$terms = $search === '' || $exact !== [] ? [] : (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search]);
		if ($exact !== []) $names = array_values(array_filter($names, static fn(string $name): bool => isset($exact[$name])));
		foreach ($names as $name) {
			$row = $this->base($name);
			if (($filters['namespace'] ?? '') !== '' && $row['namespace'] !== $filters['namespace']) continue;
			if ($required !== []) $row += $this->summary($name, $required);
			if (($filters['module'] ?? '') !== '' && $row['module'] !== $filters['module']) continue;
			foreach (['documented'=>'documented','deprecated'=>'deprecated','inherited'=>'inherited','implementations'=>'implementationCount'] as $filter => $field) {
				if (($filters[$filter] ?? '') !== '' && (string)(int)(bool)$row[$field] !== $filters[$filter]) continue 2;
			}
			if (($filters['methodCount'] ?? '') !== '' && $row['methodCount'] !== (int)$filters['methodCount']) continue;
			if ($terms !== []) {
				// Search across all matching metadata, not just the loaded page. Only
				// obtain method names if name/module/doc/implementation names do not suffice.
				$haystack = $name;
				if (!$this->matches($haystack, $terms)) {
					$row += $this->summary($name, array_diff(['module','description'], array_keys($row)));
					$haystack .= "\n" . ($row['module'] ?? '') . "\n" . $row['description'];
					if (!$this->matches($haystack, $terms)) {
						$classes = $this->implementations($name);
						$row['implementationCount'] = count($classes);
						$haystack .= "\n" . implode("\n", $classes);
						if (!$this->matches($haystack, $terms)) {
							$methods = (new ReflectionClass($name))->getMethods();
							$row['methodCount'] = count($methods);
							$haystack .= "\n" . implode("\n", array_map(static fn(ReflectionMethod $method): string => $method->getName(), $methods));
							if (!$this->matches($haystack, $terms)) {
								if (!$row['registered']) continue;
								$row['service'] = $this->serviceClass($name);
								$haystack .= "\n" . ($row['service'] ?? '');
								if (!$this->matches($haystack, $terms)) continue;
							}
						}
					}
				}
			}
			if ($sort === 'service' && !array_key_exists('service', $row)) $row['service'] = $this->serviceClass($name);
			$rows[] = $row;
		}
		usort($rows, static function(array $a, array $b) use ($sort, $query): int {
			$left = $a[$sort] ?? '';
			$right = $b[$sort] ?? '';
			if (is_array($left)) $left = implode(', ', $left);
			if (is_array($right)) $right = implode(', ', $right);
			$order = is_int($left) || is_bool($left) ? $left <=> $right : strnatcasecmp((string)$left, (string)$right);
			return ($query['direction'] === 'desc' ? -$order : $order) ?: strcmp($a['id'], $b['id']);
		});
		return $rows;
	}

	public function page(array $request, int $page): array {
		if ($page < 1 || $page > 100000) throw new InvalidArgumentException('page');
		$rows = $this->query($request);
		return ['total' => count($rows), 'rows' => array_map(
			fn(array $row): array => $row + $this->summary($row['id'], array_diff(self::SUMMARY, array_keys($row))),
			array_slice($rows, ($page - 1) * 50, 50)
		)];
	}

	public function selected(array $ids): array {
		$allowed = $this->interfaces + $this->registered;
		if ($ids === []) throw new InvalidArgumentException('selection');
		if (count($ids) > 2000) throw new \LengthException('selection');
		$result = [];
		foreach ($ids as $name) {
			if (!is_string($name) || !isset($allowed[$name])) throw new InvalidArgumentException('interface');
			$result[$name] = $this->base($name);
		}
		return array_values($result);
	}

	/**
	 * Obtain declared defaults as source expressions without evaluating default values.
	 * Attribute arguments and nested constructor/array arguments are never executed.
	 */
	private function defaultExpressions(ReflectionMethod $method): array {
		$file = $method->getFileName();
		if ($file === false || $this->source($method->getDeclaringClass())['file'] === null) return [];
		$reader = new \SplFileObject($file);
		$reader->seek(max(0, $method->getStartLine() - 1));
		$source = '';
		// Bound declaration parsing; defaults from unavailable declarations are marked unknown.
		for ($line = 0; !$reader->eof() && $line < 256; $line++, $reader->next()) {
			$source .= $reader->current();
			if (strlen($source) > 65536) return [];
			if ($reader->key() + 1 >= $method->getEndLine()) break;
		}
		$tokens = token_get_all('<?php ' . $source);
		$function = false; $started = false; $depth = 0; $name = null; $default = null; $result = [];
		foreach ($tokens as $token) {
			$text = is_array($token) ? $token[1] : $token;
			if (!$function) { if (is_array($token) && $token[0] === T_FUNCTION) $function = true; continue; }
			if (!$started) { if ($text === '(') $started = true; continue; }
			if ($depth === 0 && ($text === ',' || $text === ')')) {
				if ($name !== null && $default !== null) $result[$name] = trim($default);
				$name = $default = null;
				if ($text === ')') break;
				continue;
			}
			if ($depth === 0 && is_array($token) && $token[0] === T_VARIABLE && $default === null) $name = substr($text, 1);
			if ($depth === 0 && $text === '=' && $name !== null && $default === null) { $default = ''; continue; }
			if ($default !== null) $default .= $text;
			if (in_array($text, ['(', '[', '{', '#['], true)) $depth++;
			if (in_array($text, [')', ']', '}'], true)) $depth--;
		}
		return $result;
	}

	private function safeExpression(string $name, ?string $value): ?string {
		if ($value === null || preg_match('/password|secret|token|credential|api.?key|private.?key/i', $name)) return null;
		if (strlen($value) > 2048 || preg_match('~(?:-----BEGIN|https?://|["\x27]/(?:home|etc|srv|var|tmp|root|opt)/|[\x00-\x1f]|[a-zA-Z0-9_=-]{32,})~', $value)) return null;
		return $value;
	}

	private function safeDefault(ReflectionParameter $parameter, array $expressions): ?string {
		if (!$parameter->isDefaultValueAvailable()) return null;
		return $this->safeExpression($parameter->getName(), $expressions[$parameter->getName()] ?? null) ?? '/* unavailable */';
	}

	private function method(ReflectionMethod $method): array {
		$reflectedParameters = $method->getParameters();
		$defaults = array_filter($reflectedParameters, static fn(ReflectionParameter $parameter): bool => $parameter->isDefaultValueAvailable()) !== [] ? $this->defaultExpressions($method) : [];
		$parameters = []; $parts = [];
		foreach ($reflectedParameters as $parameter) {
			$type = $parameter->hasType() ? (string)$parameter->getType() : null;
			$default = $this->safeDefault($parameter, $defaults);
			$parts[] = ($type !== null ? $type . ' ' : '') . ($parameter->isPassedByReference() ? '&' : '') . ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName() . ($default !== null ? ' = ' . $default : '');
			$parameters[] = ['name' => $parameter->getName(), 'type' => $type, 'default' => $default, 'byReference' => $parameter->isPassedByReference(), 'variadic' => $parameter->isVariadic()];
		}
		$visibility = $method->isPublic() ? 'public' : ($method->isProtected() ? 'protected' : 'private');
		$return = $method->hasReturnType() ? (string)$method->getReturnType() : null;
		$doc = $this->doc($method->getDocComment());
		$signature = ($method->isFinal() ? 'final ' : '') . ($method->isAbstract() && !$method->getDeclaringClass()->isInterface() ? 'abstract ' : '') . $visibility . ($method->isStatic() ? ' static' : '') . ' function ' . ($method->returnsReference() ? '&' : '') . $method->getName() . '(' . implode(', ', $parts) . ')' . ($return !== null ? ': ' . $return : '') . ';';
		return ['name' => $method->getName(), 'signature' => $signature, 'declaringType' => $method->getDeclaringClass()->getName(), 'visibility' => $visibility, 'static' => $method->isStatic(), 'abstract' => $method->isAbstract(), 'final' => $method->isFinal(), 'returnsReference' => $method->returnsReference(), 'returnType' => $return, 'parameters' => $parameters, 'phpDoc' => $doc, 'deprecated' => $method->isDeprecated() || preg_match('/@deprecated\b/i', $doc) === 1];
	}

	private function methods(ReflectionClass $type): array {
		return array_map(fn(ReflectionMethod $method): array => $this->method($method), $type->getMethods(ReflectionMethod::IS_PUBLIC));
	}

	/**
	 * Extract literal/declared constant expressions from the owning source type.
	 * Deliberately never call ReflectionClassConstant::getValue().
	 */
	private function constantExpressions(ReflectionClass $type): array {
		$file = $type->getFileName();
		if ($file === false || $this->source($type)['file'] === null) return [];
		$reader = new \SplFileObject($file);
		$reader->seek(max(0, $type->getStartLine() - 1));
		$source = '';
		while (!$reader->eof() && $reader->key() < $type->getEndLine()) {
			$source .= $reader->current();
			if (strlen($source) > 1024 * 1024) return [];
			$reader->next();
		}
		$result = []; $depth = 0; $reading = false; $nested = 0; $name = null; $value = null;
		foreach (token_get_all('<?php ' . $source) as $token) {
			$text = is_array($token) ? $token[1] : $token;
			if (!$reading && $depth === 1 && is_array($token) && $token[0] === T_CONST) {
				$reading = true; $nested = 0; $name = $value = null;
				continue;
			}
			if ($reading) {
				if ($nested === 0 && ($text === ',' || $text === ';')) {
					if ($name !== null && $value !== null) $result[$name] = trim($value);
					$name = $value = null;
					if ($text === ';') $reading = false;
					continue;
				}
				if ($nested === 0 && $value === null && is_array($token) && $token[0] === T_STRING) $name = $text;
				if ($nested === 0 && $text === '=' && $value === null) { $value = ''; continue; }
				if ($value !== null) $value .= $text;
				if (in_array($text, ['(', '[', '{'], true)) $nested++;
				if (in_array($text, [')', ']', '}'], true)) $nested--;
				continue;
			}
			if (!is_array($token) && $text === '{') $depth++;
			if (!is_array($token) && $text === '}') $depth--;
		}
		return $result;
	}

	private function constants(ReflectionClass $type): array {
		$result = []; $declarations = [];
		foreach ($type->getReflectionConstants() as $constant) {
			$owner = $constant->getDeclaringClass();
			$name = $constant->getName();
			$expressions = $declarations[$owner->getName()] ??= $this->constantExpressions($owner);
			$result[] = ['name' => $name, 'declaringType' => $owner->getName(),
				'type' => method_exists($constant, 'getType') && $constant->getType() !== null ? (string)$constant->getType() : null,
				'value' => $this->safeExpression($name, $expressions[$name] ?? null),
				'visibility' => $constant->isPublic() ? 'public' : ($constant->isProtected() ? 'protected' : 'private'),
				'phpDoc' => $this->doc($constant->getDocComment()), 'final' => $constant->isFinal()];
		}
		return $result;
	}

	/**
	 * Project an actual concrete implementation of an inventory interface.
	 * Public methods identify their declaring interface contracts separately from
	 * their implementation type. Own PHPDoc is preserved; contract documentation
	 * is provided with attribution if absent or explicitly inherited.
	 *
	 * @param string $interface Inventory interface identity.
	 * @param string $class Concrete implementation discovered by the classmap.
	 * @return array Read-only implementation metadata, including method contracts.
	 * @throws InvalidArgumentException If the identities do not identify an eligible implementation.
	 */
	public function implementation(string $interface, string $class): array {
		$this->selected([$interface]);
		if (!in_array($class, $this->implementations($interface), true)) throw new InvalidArgumentException('implementation');
		$type = new ReflectionClass($class);
		if (!$type->implementsInterface($interface) || $type->isAbstract() || $type->isInterface()) throw new InvalidArgumentException('implementation');
		$parents = [];
		for ($parent = $type->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) $parents[] = $parent->getName();
		$contractMethods = [];
		$declarations = [];
		$selectedInterface = ltrim($interface, '\\');
		foreach ($type->getInterfaces() as $contract) {
			$selected = strcasecmp($contract->getName(), $selectedInterface) === 0;
			foreach ($contract->getMethods(ReflectionMethod::IS_PUBLIC) as $declaration) {
				$key = strtolower($declaration->getName());
				if ($selected) $contractMethods[$key] = true;
				$owner = $declaration->getDeclaringClass()->getName();
				// Every ancestor is already included by getInterfaces(). Keep only
				// actual declarations, not copies inherited by descendant interfaces.
				if ($owner === $contract->getName()) $declarations[$key][$owner] = $declaration;
			}
		}
		$methods = $this->methods($type);
		$constructor = null;
		foreach ($methods as &$method) {
			$key = strtolower($method['name']);
			$method['inContract'] = isset($contractMethods[$key]);
			$method['contracts'] = [];
			$inherit = $method['phpDoc'] === '' || preg_match('/(?:^|\s|\{)@inheritdoc\b/i', $method['phpDoc']) === 1;
			$origins = $declarations[$key] ?? [];
			ksort($origins, SORT_STRING);
			foreach ($origins as $owner => $declaration) {
				$method['contracts'][] = ['id' => $owner, 'phpDoc' => $inherit ? $this->doc($declaration->getDocComment()) : ''];
			}
			if ($key === '__construct') $constructor = $method;
		}
		unset($method);
		return $this->source($type) + [
			'id' => $type->getName(), 'name' => $type->getShortName(), 'namespace' => $type->getNamespaceName(),
			'phpDoc' => $this->doc($type->getDocComment()), 'parents' => $parents, 'interfaces' => $type->getInterfaceNames(),
			'constructor' => $constructor ?? ($type->getConstructor() !== null ? $this->method($type->getConstructor()) : null),
			'methods' => $methods
		];
	}

	/**
	 * Add link targets for explicit interface references in a projected detail record.
	 * Native and other interfaces absent from the inventory remain plain text.
	 * No additional reflection or service resolution is performed.
	 *
	 * @param array $record Authorized interface or implementation detail projection.
	 * @return array The unchanged projection with an interfaceLinks list for the UI.
	 */
	public function withInterfaceLinks(array $record): array {
		$references = array_merge($record['parents'] ?? [], $record['interfaces'] ?? []);
		$members = array_merge($record['methods'] ?? [], $record['constants'] ?? []);
		if (isset($record['constructor'])) $members[] = $record['constructor'];
		foreach ($members as $member) {
			$references[] = $member['declaringType'];
			foreach ($member['contracts'] ?? [] as $contract) $references[] = $contract['id'];
		}
		$record['interfaceLinks'] = array_values(array_unique(array_filter(
			$references,
			fn(string $name): bool => isset($this->interfaces[$name]) || isset($this->registered[$name])
		)));
		return $record;
	}

	/**
	 * Project only requested fields, so copying identifiers or imports never triggers deep reflection.
	 */
	public function project(string $name, array $fields): array {
		$this->selected([$name]);
		$record = $this->base($name);
		$summaryFields = ['module','file','description','documented','deprecated','parents','constantCount','methodCount','implementationCount','service'];
		if (array_intersect($fields, $summaryFields) !== []) $record += $this->summary($name, array_intersect($fields, $summaryFields));
		if (in_array('implementations', $fields, true) || in_array('implementationDetails', $fields, true)) $record['implementations'] = $this->implementations($name);
		if (array_intersect($fields, ['phpDoc','methods','constants']) !== []) {
			$type = new ReflectionClass($name);
			if (in_array('phpDoc', $fields, true)) $record['phpDoc'] = $this->doc($type->getDocComment());
			if (in_array('methods', $fields, true)) $record['methods'] = $this->methods($type);
			if (in_array('constants', $fields, true)) $record['constants'] = $this->constants($type);
		}
		if (in_array('implementationDetails', $fields, true)) {
			$record['implementationDetails'] = array_map(fn(string $class): array => $this->implementation($name, $class), $record['implementations']);
		}
		return array_intersect_key($record, array_fill_keys($fields, true));
	}
}
