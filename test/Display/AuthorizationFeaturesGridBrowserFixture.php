<?php declare(strict_types=1);
namespace Base3\ClientStack\Test\Display;

use LogicException;
use RuntimeException;
use InvalidArgumentException;

// CLI-only browser fixture. It runs the real display with an in-memory host.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
$plugins = dirname(__DIR__, 3);
spl_autoload_register(static function(string $class) use ($plugins): void {
	if (!str_starts_with($class, 'Base3\\')) return;
	[, $module, $rest] = explode('\\', $class, 3);
	$file = $plugins . '/' . $module . '/src/' . str_replace('\\', '/', $rest) . '.php';
	if (is_file($file)) require $file;
});
use Base3\CoreFoundation\Api\{IAssetResolver, IMvcView};
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\{AuthorizationRequest, AuthorizationDecision};
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService;
use Base3\ClientStack\Display\AuthorizationFeaturesDisplay;
use Base3\ClientStack\Display\AuthorizationGroupsDisplay;
class FeatureRequest extends \Base3\Core\Request {
	public function __construct(array $post) { $this->post = $post; }
}
class FeatureAuthority implements IAuthorizationService {
	public function __construct(private array $input) {}
	public function getDefaultAuthority(): string { return 'base3'; }
	public function decide(AuthorizationRequest $request): AuthorizationDecision {
		$deny = ($this->input['deny'] ?? '') === $request->permission->scope;
		return $deny ? AuthorizationDecision::deny() : AuthorizationDecision::allow();
	}
	public function decideMany(array $requests): array { throw new LogicException(); }
}
class FeatureAssets implements IAssetResolver {
	public function __construct(private string $copy) {}
	public function resolve(string $path): string { return 'https://grid.test/' . str_replace('modulargrid/', $this->copy . '/', str_replace('plugin/ClientStack/assets/', '', $path)); }
}
class FeatureLinks implements ILinkTargetService {
	public function getLink(array $target, array $parameters = []): string { return 'https://grid.test/' . $target['name']; }
}
class FeatureSession implements ISession {
	private bool $active = true;
	public function started(): bool { return $this->active; }
	public function getId(): string { return 'test'; }
	public function start(): bool { $this->active = true; return true; }

	public function release(): bool { $this->active = false; return true; }
	public function withSession(callable $work): mixed {
		$active = $this->started();
		if (!$this->start()) throw new \RuntimeException('Test session unavailable.');
		try { return $work(); } finally { if (!$active) $this->release(); }
	}
	public function destroy(): bool { return true; }
	public function get(string $key, mixed $default = null): mixed { return str_repeat('a', 64); }
	public function set(string $key, mixed $value): void {}
	public function has(string $key): bool { return true; }
	public function remove(string $key): void {}
}
class FeatureView implements IMvcView {
	public array $_ = [];
	private string $path;
	private string $template;
	private array $bricks;
	public function __construct(private string $lang) {}
	public function setPath(string $path = '.'): void { $this->path = $path; }
	public function setTemplate(string $template = 'default'): void { $this->template = $template; }
	public function assign(string $key, $value): void { $this->_[$key] = $value; }
	public function loadTemplate(): string { ob_start(); require $this->path . '/tpl/' . $this->template; return (string)ob_get_clean(); }
	public function loadBricks(string $set, string $language = ''): void { $this->bricks = parse_ini_file($this->path . '/lang/' . $set . '/' . $this->lang . '.ini', true, INI_SCANNER_RAW); }
	public function getBricks(string $set): ?array { return $this->bricks[$set] ?? null; }
}
class FeatureHost implements IAuthorizationAudienceAdministrationService {
	public int $writes = 0;
	public int $reads = 0;
	public array $rows;
	public function __construct(protected array $input) {
		$this->rows = $input['rows'] ?? [
			['name'=>'demo','label'=>'Demo feature','description'=>'Demo description','permissions'=>['feature/demo', 'system/demo'],'rules'=>[
				['kind'=>'group','value'=>'development','config'=>'{}'],
				['kind'=>'user','value'=>'12','config'=>'{}'],
				['kind'=>'role','value'=>'4','config'=>'{}'],
				['kind'=>'criterion','value'=>'examplecriterion','config'=>'{"value":"first", "extra":"keep"}'],
				['kind'=>'expression','value'=>'','config'=>'{"not":{"group":"development"}}']
			]],
			['name'=>'other','label'=>'Other feature','description'=>'Other description','permissions'=>['feature/other'],'rules'=>[['kind'=>'group','value'=>'authors','config'=>'{}']]],
			['name'=>'none','label'=>'Empty feature','description'=>'No rules','permissions'=>['feature/none'],'rules'=>[]]
		];
	}
	public function assertCanAdminister(): void { if (($this->input['deny'] ?? '') === 'host') throw new RuntimeException('private host details'); }
	public function getGroupView(): array { throw new LogicException(); }
	public function replaceGroupRules(array $rows, string $defaultGroup): void { throw new LogicException(); }
	public function createGroup(string $name, string $description): void { throw new LogicException(); }
	public function removeGroup(string $name): void { throw new LogicException(); }
	public function getFeatureView(): array {
		$this->assertCanAdminister();
		$this->reads++;
		return ['rows'=>$this->rows,'groups'=>['development','authors'],'criterionOptions'=>[['name'=>'examplecriterion','schema'=>['title'=>'Example criterion','type'=>'object','properties'=>['value'=>['type'=>'string','title'=>'Value']]]]],'roleOptions'=>[['id'=>'4','label'=>'Role four']],'roleHint'=>''];
	}
	public function replaceFeatureRules(array $rows): void {
		$this->assertCanAdminister();
		if ($this->input['fail'] ?? false) throw new InvalidArgumentException('private validation details');
		if ($this->input['serverFail'] ?? false) throw new RuntimeException('private persistence details');
		// Deliberately follow the actual full-replacement contract, including
		// the empty expression for an omitted feature.
		$this->writes++;
		foreach ($this->rows as &$feature) $feature['rules'] = array_values($rows[$feature['name']] ?? []);
	}
}
class GroupHost extends FeatureHost {
	public array $entries;
	public string $defaultGroup;
	public function __construct(array $input) {
		parent::__construct($input);
		$this->defaultGroup = $input['defaultGroup'] ?? 'authors';
		$this->entries = $input['entries'] ?? [
			['name'=>'authors','description'=>'Author group','source'=>'managed','editable'=>true,'codeCriteria'=>[],'expression'=>[],'rows'=>[
				['kind'=>'user','value'=>'12','config'=>'{}'],
				['kind'=>'role','value'=>'4','config'=>'{}'],
				['kind'=>'criterion','value'=>'examplecriterion','config'=>'{"value":"first", "extra":"keep"}'],
				['kind'=>'expression','value'=>'','config'=>'{"not":{"criterion":"examplecriterion","config":{"value":"blocked"}}}']
			]],
			['name'=>'development','description'=>'Code-owned developers','source'=>'code','editable'=>true,'codeCriteria'=>['criterion'=>'examplecriterion','config'=>['value'=>'fixed']], 'expression'=>[],'rows'=>[]],
			['name'=>'locked','description'=>'Locked group','source'=>'code','editable'=>false,'codeCriteria'=>['criterion'=>'examplecriterion','config'=>['value'=>'locked']], 'expression'=>['criterion'=>'examplecriterion','config'=>['value'=>'locked']],'rows'=>[]],
			['name'=>'other','description'=>'Other group','source'=>'managed','editable'=>true,'codeCriteria'=>[],'expression'=>[],'rows'=>[['kind'=>'role','value'=>'4','config'=>'{}']]],
			['name'=>'referenced','description'=>'Referenced group','source'=>'managed','editable'=>true,'codeCriteria'=>[],'expression'=>[],'rows'=>[]]
		];
	}
	public function assertCanAdminister(): void {
		parent::assertCanAdminister();
		if (($this->input['denyAfterWrite'] ?? false) && $this->writes > 0) throw new RuntimeException('private host denial');
	}
	public function getGroupView(): array {
		$this->assertCanAdminister();
		$this->reads++;
		return ['entries'=>$this->entries,'defaultGroup'=>$this->defaultGroup,'criterionOptions'=>[['name'=>'examplecriterion','schema'=>['title'=>'Example criterion','type'=>'object','properties'=>['value'=>['type'=>'string','title'=>'Value']]]]],'roleOptions'=>[['id'=>'4','label'=>'Role four']],'roleHint'=>''];
	}
	private function beforeWrite(): void {
		$this->assertCanAdminister();
		if ($this->input['fail'] ?? false) throw new InvalidArgumentException('private validation details');
		if ($this->input['serverFail'] ?? false) throw new RuntimeException('private persistence details');
	}
	public function replaceGroupRules(array $rows, string $defaultGroup): void {
		$this->beforeWrite();
		$editable = array_column(array_filter($this->entries, static fn(array $entry): bool => $entry['editable']), null, 'name');
		if ($defaultGroup !== '' && ($editable[$defaultGroup]['source'] ?? '') !== 'managed') throw new InvalidArgumentException('invalid fallback');
		foreach ($rows as $name => $rules) {
			if (!isset($editable[$name]) || !is_array($rules)) throw new InvalidArgumentException('invalid rules');
			foreach ($rules as $rule) if (($rule['kind'] ?? '') === 'group') throw new InvalidArgumentException('recursive group');
		}
		foreach ($this->entries as &$entry) if ($entry['editable']) $entry['rows'] = array_values($rows[$entry['name']] ?? []);
		$this->defaultGroup = $defaultGroup;
		$this->writes++;
	}
	public function createGroup(string $name, string $description): void {
		$this->beforeWrite();
		if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/D', $name) || trim($description) === '' || in_array($name, array_column($this->entries, 'name'), true)) throw new InvalidArgumentException('invalid definition');
		$this->entries[] = ['name'=>$name,'description'=>$description,'source'=>'managed','editable'=>true,'codeCriteria'=>[],'expression'=>[],'rows'=>[]];
		$this->writes++;
	}
	public function removeGroup(string $name): void {
		$this->beforeWrite();
		$entry = array_column($this->entries, null, 'name')[$name] ?? null;
		if (!$entry || $entry['source'] !== 'managed' || $name === $this->defaultGroup || $name === 'referenced') throw new InvalidArgumentException('protected group');
		$this->entries = array_values(array_filter($this->entries, static fn(array $entry): bool => $entry['name'] !== $name));
		$this->writes++;
	}
}
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$groups = ($input['kind'] ?? '') === 'groups';
$host = $groups ? new GroupHost($input) : new FeatureHost($input);
$post = [];
parse_str($input['body'] ?? '', $post);
$view = new FeatureView($input['lang'] ?? 'de');
$displayClass = $groups ? AuthorizationGroupsDisplay::class : AuthorizationFeaturesDisplay::class;
$display = new $displayClass(new FeatureAuthority($input), $host, new FeatureRequest($post), new FeatureSession(), $view, new FeatureLinks(), new FeatureAssets($input['copy'] ?? 'modulargrid'));
http_response_code(200);
$html = $display->getOutput();
echo json_encode(['status'=>http_response_code(),'html'=>$html,'rows'=>$host->rows,'writes'=>$host->writes,'reads'=>$host->reads] + ($groups ? ['entries'=>$host->entries,'defaultGroup'=>$host->defaultGroup] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
