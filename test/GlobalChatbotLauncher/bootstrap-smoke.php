<?php declare(strict_types=1);

use Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherBootstrap;
use Base3\ClientStack\Test\GlobalChatbotLauncher\GlobalChatbotLauncherTestAuthorization;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\MvcView;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;

$root = dirname(__DIR__, 4);
define('DIR_ROOT', $root . '/');
spl_autoload_register(static function(string $class) use ($root): void {
	$parts = explode('\\', $class);
	if (count($parts) < 3 || $parts[0] !== 'Base3') return;
	$file = $root . '/plugin/' . $parts[1] . '/src/' . implode('/', array_slice($parts, 2)) . '.php';
	if (is_file($file)) require $file;
});
require __DIR__ . '/GlobalChatbotLauncherTestAuthorization.php';
function verify(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}
$catalogs = glob($root . '/plugin/ClientStack/lang/GlobalChatbotLauncher/*.ini');
foreach ($catalogs as $catalog) {
	$language = basename($catalog, '.ini');
	$bootstrap = new GlobalChatbotLauncherBootstrap(new AssetResolver(), new MvcView(new SingleLang(new ArrayConfiguration(['language' => ['main' => $language]]))));
	$html = $bootstrap->renderAuthorized(new GlobalChatbotLauncherTestAuthorization(AuthorizationDecision::allow()), '/chat.html?x=1&y=2', 'chatbot', 'default');
	verify(str_contains($html, 'data-ajax-url="/chat.html?x=1&amp;y=2"'), 'Escaping: ' . $language);
	preg_match_all('/\b(data-[a-z-]+-label)="([^"]*)"/', $html, $matches, PREG_SET_ORDER);
	verify(count($matches) === 17, 'Label count: ' . $language);
	foreach ($matches as $match) verify($match[2] !== '', 'Missing label ' . $match[1] . ': ' . $language);
	verify(!str_contains($html, '-enabled=') && !str_contains($html, 'data-reopen-overlay='), 'Obsolete flags: ' . $language);
	foreach ([AuthorizationDecision::deny(), AuthorizationDecision::indeterminate()] as $decision) {
		verify($bootstrap->renderAuthorized(new GlobalChatbotLauncherTestAuthorization($decision), '/chat.html', 'chatbot', 'default') === '', 'Unauthorized output: ' . $language);
	}
}
echo 'PASS bootstrap, all ' . count($catalogs) . ' language catalogs, allow/deny/indeterminate' . PHP_EOL;
