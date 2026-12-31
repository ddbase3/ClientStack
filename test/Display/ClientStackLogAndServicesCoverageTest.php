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

namespace Base3\ClientStack\Test\Display;

use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\ResourceFoundation\Api\IReportExporter;
use Base3\ResourceFoundation\Dto\QueryResult;
use Base3\ClientStack\Display\LogAdminDisplay;
use Base3\ClientStack\Display\ServicesAdminDisplay;
use PHPUnit\Framework\TestCase;

final class ClientStackLogAndServicesCoverageTest extends TestCase {

	protected function setUp(): void { http_response_code(200); }
	protected function tearDown(): void { http_response_code(200); }

	private function authorization(bool $allow): IAuthorizationService {
		$auth = $this->createStub(IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('base3');
		$auth->method('decide')->willReturn($allow ? AuthorizationDecision::allow() : AuthorizationDecision::deny());
		return $auth;
	}

	private function view(array &$values): IMvcView {
		$view = $this->createStub(IMvcView::class);
		$view->method('assign')->willReturnCallback(static function(string $key, mixed $value) use (&$values): void {
			$values[$key] = $value;
		});
		$bricks = parse_ini_file(dirname(__DIR__, 2) . '/lang/Display/en.ini', true, INI_SCANNER_RAW);
		$view->method('getBricks')->willReturnCallback(static fn(string $set): ?array => $bricks[$set] ?? null);
		$view->method('loadTemplate')->willReturn('view-ok');
		return $view;
	}

	private function logDisplay(bool $allowed, IRequest $request, ILogger $logger, array &$values): LogAdminDisplay {
		$link = $this->createStub(ILinkTargetService::class);
		$link->method('getLink')->willReturnCallback(static fn(array $target, array $params): string => '/base3/logs?' . http_build_query(array_merge($target, $params)));
		$assets = $this->createStub(IAssetResolver::class);
		$assets->method('resolve')->willReturnCallback(static fn(string $path): string => '/asset/' . $path);
		return new LogAdminDisplay($request, $this->view($values),
			$assets, $logger, $link, $this->authorization($allowed));
	}

	private function servicesDisplay(bool $allowed, IContainer $container, IClassMap $classMap, IRequest $request, array &$values): ServicesAdminDisplay {
		$assets = $this->createStub(IAssetResolver::class);
		$assets->method('resolve')->willReturnCallback(static fn(string $path): string => '/asset/' . $path);
		$link = $this->createStub(ILinkTargetService::class);
		$link->method('getLink')->willReturnCallback(static fn(array $target, array $params = []): string => '/base3?' . http_build_query(array_merge($target, $params)));
		return new ServicesAdminDisplay($container, $this->view($values), $this->authorization($allowed), $assets,
			$classMap, $this->createStub(IModuleRegistry::class), $request, $link);
	}

	public function testServicesDisplayDeniesEveryOutputBeforeReadingInventory(): void {
		$values = [];
		$container = $this->createMock(IContainer::class);
		$container->expects(self::never())->method('getServiceList');
		$container->expects(self::never())->method('get');
		$classMap = $this->createMock(IClassMap::class);
		$classMap->expects(self::never())->method('getInterfaces');
		$display = $this->servicesDisplay(false, $container, $classMap, $this->createStub(IRequest::class), $values);
		foreach (['html','json','export'] as $out) {
			self::assertSame('', $display->getOutput($out));
			self::assertSame(403, http_response_code());
		}
		self::assertSame([], $values);
	}

	public function testServicesDisplayRendersCanonicalEndpointsWithoutResolvingServices(): void {
		$values = [];
		$container = $this->createMock(IContainer::class);
		$container->expects(self::never())->method('get');
		$container->method('getServiceList')->willReturn([IContainer::class, 'parameter']);
		$classMap = $this->createMock(IClassMap::class);
		$classMap->method('getInterfaces')->willReturn([IContainer::class, IClassMap::class]);
		$classMap->expects(self::never())->method('getInstanceByInterfaceName');
		$request = $this->createStub(IRequest::class);
		$request->method('request')->willReturnCallback(static fn(string $key, $default = null) => $default);
		$display = $this->servicesDisplay(true, $container, $classMap, $request, $values);
		self::assertSame('servicesadmindisplay', $display::getName());
		self::assertSame('view-ok', $display->getOutput());
		self::assertSame('/base3?name=servicesadmindisplay&out=json&action=list', $values['endpoints']['list']);
		self::assertSame('/asset/plugin/ClientStack/assets/modulargrid/index.js', $values['modularGridJsUrl']);
		self::assertArrayNotHasKey('services', $values);
	}

	public function testServicesAjaxListReturnsActualAssignment(): void {
		$values = [];
		$container = $this->createMock(IContainer::class);
		$container->method('getServiceList')->willReturn([IContainer::class, 'parameter']);
		$container->expects(self::once())->method('get')->with(IContainer::class)->willReturn(new ServiceLocator());
		$classMap = $this->createMock(IClassMap::class);
		$classMap->method('getInterfaces')->willReturn([IContainer::class, IClassMap::class]);
		$classMap->expects(self::never())->method('getInstanceByInterfaceName');
		$request = $this->createStub(IRequest::class);
		$request->method('request')->willReturnCallback(static fn(string $key, $default = null) => $default);
		$display = $this->servicesDisplay(true, $container, $classMap, $request, $values);
		$response = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertTrue($response['ok']);
		$rows = array_column($response['data']['rows'], null, 'id');
		self::assertSame(ServiceLocator::class, $rows[IContainer::class]['service']);
		self::assertTrue($rows[IContainer::class]['registered']);
		self::assertFalse($rows[IClassMap::class]['registered']);
		self::assertNull($rows[IClassMap::class]['service']);
	}

	public function testServicesAjaxFactoryFailureIsServerErrorWithoutInternalDetails(): void {
		$values = [];
		$container = $this->createMock(IContainer::class);
		$container->method('getServiceList')->willReturn([IContainer::class]);
		$container->expects(self::once())->method('get')->with(IContainer::class)->willThrowException(new \InvalidArgumentException('Internal factory detail'));
		$classMap = $this->createStub(IClassMap::class);
		$classMap->method('getInterfaces')->willReturn([IContainer::class]);
		$request = $this->createStub(IRequest::class);
		$request->method('request')->willReturnCallback(static fn(string $key, $default = null) => $default);
		$display = $this->servicesDisplay(true, $container, $classMap, $request, $values);
		$result = $display->getOutput('json');
		self::assertFalse(json_decode($result, true, 512, JSON_THROW_ON_ERROR)['ok']);
		self::assertSame(500, http_response_code());
		self::assertStringNotContainsString('Internal factory detail', $result);
	}

	public function testServicesCopyAndExportProjectActualAssignmentsOnlyWhenRequested(): void {
		$values = [];
		$container = $this->createMock(IContainer::class);
		$container->method('getServiceList')->willReturn([IContainer::class]);
		$container->expects(self::exactly(2))->method('get')->with(IContainer::class)->willReturn(new ServiceLocator());
		$classMap = $this->createMock(IClassMap::class);
		$classMap->method('getInterfaces')->willReturn([IContainer::class, IClassMap::class]);
		$exporter = $this->createMock(IReportExporter::class);
		$expected = [['id' => IContainer::class, 'service' => ServiceLocator::class]];
		$exporter->expects(self::once())->method('setResult')->with(self::callback(static fn(QueryResult $result): bool => $result->rows === $expected))->willReturnSelf();
		$exporter->method('toString')->willReturn(json_encode($expected, JSON_THROW_ON_ERROR));
		$classMap->expects(self::once())->method('getInstanceByInterfaceName')->with(IReportExporter::class, 'jsonreportexporter')->willReturn($exporter);
		$post = function(array $payload): IRequest {
			$request = $this->createStub(IRequest::class);
			$request->method('request')->willReturnCallback(static fn(string $key, $default = null) => $key === 'action' ? 'copy' : $default);
			$request->method('server')->willReturnCallback(static fn(string $key, $default = null) => match ($key) {
				'REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', default => $default
			});
			$request->method('getJsonBody')->willReturn($payload);
			return $request;
		};
		$selection = ['selectedRowIds' => [IContainer::class]];
		$display = $this->servicesDisplay(true, $container, $classMap, $post($selection + ['fields' => ['id']]), $values);
		self::assertSame([['id' => IContainer::class]], json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR)['data']);
		$display = $this->servicesDisplay(true, $container, $classMap, $post($selection + ['fields' => ['id','service']]), $values);
		self::assertSame($expected, json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR)['data']);
		$display = $this->servicesDisplay(true, $container, $classMap, $post($selection + ['fields' => ['id','service'], 'scope' => 'selected', 'exporter' => 'jsonreportexporter']), $values);
		self::assertSame($expected, json_decode($display->getOutput('export'), true, 512, JSON_THROW_ON_ERROR));
	}

	public function testServicesDisplayRejectsCopyWithoutSameOriginPost(): void {
		$values = [];
		$classMap = $this->createMock(IClassMap::class);
		$classMap->expects(self::never())->method('getInterfaces');
		$request = $this->createStub(IRequest::class);
		$request->method('request')->willReturn('copy');
		$request->method('server')->willReturn('GET');
		$display = $this->servicesDisplay(true, $this->createStub(IContainer::class), $classMap, $request, $values);
		self::assertFalse(json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR)['ok']);
		self::assertSame(403, http_response_code());
	}

	public function testLogDisplayDeniesAccessBeforeReadingLogs(): void {
		$logger = $this->createMock(ILogger::class);
		$logger->expects(self::never())->method('getScopes');
		$values = [];
		$display = $this->logDisplay(false, $this->createStub(IRequest::class), $logger, $values);
		self::assertSame('logadmindisplay', $display::getName());
		self::assertSame('', $display->getOutput('json'));
		self::assertSame(403, http_response_code());
	}

	public function testLogDisplayHtmlUsesCanonicalLinkAndTemplate(): void {
		$values = [];
		$display = $this->logDisplay(true, $this->createStub(IRequest::class), $this->createStub(ILogger::class), $values);
		self::assertSame('view-ok', $display->getOutput());
		self::assertSame('/base3/logs?name=logadmindisplay&out=json&action=tail', $values['endpoint']);
		self::assertSame('/asset/plugin/ClientStack/assets/modulargrid/index.js', $values['modularGridJsUrl']);
		self::assertStringContainsString('log viewer', $display->getHelp());
		$display->setData(['ignored' => true]);
	}

	public function testLogDisplayRejectsUnknownJsonAction(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('get')->willReturnCallback(static fn(string $key): mixed => $key === 'action' ? 'delete' : null);
		$values = [];
		$display = $this->logDisplay(true, $request, $this->createStub(ILogger::class), $values);
		$response = json_decode($display->getOutput('JSON'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('error', $response['status']);
		self::assertStringContainsString('Unknown action', $response['message']);
	}

	public function testLogTailSortsScopesAndFallsBackToFirst(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('get')->willReturnCallback(static fn(string $key): mixed => match ($key) {
			'action' => 'tail', 'scope' => 'not-known', 'num' => 0, default => null
		});
		$logger = $this->createMock(ILogger::class);
		$logger->method('getScopes')->willReturn(['zeta', 'alpha']);
		$logger->expects(self::once())->method('getLogs')->with('alpha', 1, true)
			->willReturn([['id' => '9007199254740993', 'level' => 'ERROR', 'log' => 'oops']]);
		$values = [];
		$display = $this->logDisplay(true, $request, $logger, $values);
		$response = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('ok', $response['status']);
		self::assertSame('alpha', $response['data']['scope']);
		self::assertSame(['alpha', 'zeta'], $response['data']['scopes']);
		self::assertSame(1, $response['data']['num']);
		self::assertSame('error', $response['data']['logs'][0]['level']);
		self::assertSame('oops', $response['data']['logs'][0]['log']);
		self::assertSame(['alpha', '9007199254740993'], json_decode($response['data']['logs'][0]['id'], true, 512, JSON_THROW_ON_ERROR));
	}

	public function testLogTailClampsMaximumAndPreservesValidScope(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('get')->willReturnCallback(static fn(string $key): mixed => match ($key) {
			'action' => 'tail', 'scope' => 'application', 'num' => 10000, default => null
		});
		$logger = $this->createMock(ILogger::class);
		$logger->method('getScopes')->willReturn(['application']);
		$logger->expects(self::once())->method('getLogs')->with('application', 500, true)->willReturn([]);
		$values = [];
		$response = json_decode($this->logDisplay(true, $request, $logger, $values)->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame(500, $response['data']['num']);
		self::assertSame('application', $response['data']['scope']);
	}

	public function testLogTailDoesNotReadLogsWithoutAvailableScopes(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('get')->willReturn('tail');
		$logger = $this->createMock(ILogger::class);
		$logger->method('getScopes')->willReturn([]);
		$logger->expects(self::never())->method('getLogs');
		$values = [];
		$response = json_decode($this->logDisplay(true, $request, $logger, $values)->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('', $response['data']['scope']);
		self::assertSame([], $response['data']['logs']);
	}

	public function testLogTailSuppressesProviderExceptionDetailsFromTopLevel(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('get')->willReturn('tail');
		$logger = $this->createStub(ILogger::class);
		$logger->method('getScopes')->willReturnCallback(static fn(): array => throw new \RuntimeException('provider failed'));
		$values = [];
		$response = json_decode($this->logDisplay(true, $request, $logger, $values)->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('error', $response['status']);
		self::assertStringContainsString('provider failed', $response['message']);
	}
}
