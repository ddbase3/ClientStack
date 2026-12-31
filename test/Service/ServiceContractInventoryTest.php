<?php declare(strict_types=1);

namespace Base3\ClientStack\Test\Service;

use Base3\ClientStack\Service\ServiceContractInventory;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IBase;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IOutput;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\IRequest;
use PHPUnit\Framework\TestCase;

final class ServiceContractInventoryTest extends TestCase {

	private function inventory(array $extraInterfaces = [], array $extraKeys = [], ?IContainer $container = null): ServiceContractInventory {
		if ($container === null) {
			$container = $this->createMock(IContainer::class);
			$container->method('getServiceList')->willReturn([IContainer::class, 'ordinary_parameter', ...$extraKeys]);
			$container->method('get')->willReturnCallback(static fn(string $name) => $name === IContainer::class ? new ServiceLocator() : null);
		}
		$classMap = $this->createMock(IClassMap::class);
		$classMap->method('getInterfaces')->willReturn([IContainer::class, IClassMap::class, IRequest::class, ...$extraInterfaces]);
		$classMap->expects(self::never())->method('getInstanceByInterfaceName');
		$classMap->method('getClassesByInterface')->willReturnCallback(static fn(string $name): array => match ($name) {
			IContainer::class => [ServiceLocator::class],
			InventoryChild::class => [InventoryImplementation::class],
			default => []
		});
		$modules = $this->createStub(IModuleRegistry::class);
		$modules->method('getModuleNames')->willReturn(['CoreFoundation', 'Core']);
		$modules->method('getModulePath')->willReturnCallback(static fn(string $name): string => dirname(__DIR__, 3) . '/' . $name);
		return new ServiceContractInventory($classMap, $container, $modules);
	}

	public function testListSearchAndScopeResolveActualServicesWithoutDeepReflection(): void {
		$inventory = $this->inventory();
		$page = $inventory->page([], 1);
		self::assertSame(3, $page['total']);
		foreach ($page['rows'] as $row) {
			self::assertArrayNotHasKey('methods', $row);
			self::assertArrayNotHasKey('phpDoc', $row);
			self::assertArrayNotHasKey('implementationDetails', $row);
			self::assertSame($row['id'] === IContainer::class ? ServiceLocator::class : null, $row['service']);
		}
		self::assertSame([IContainer::class], array_column($inventory->query(['filters' => ['scope' => 'container']]), 'id'));
		self::assertSame([IContainer::class], array_column($inventory->query(['search' => 'ServiceLocator getServiceList']), 'id'));
		self::assertSame([IRequest::class], array_column($inventory->query(['search' => 'getJsonBody']), 'id'));
		self::assertSame([], $inventory->query(['search' => 'getJsonBody', 'filters' => ['scope' => 'container']]));
		self::assertCount(3, $inventory->query(['search' => 'getJsonBody'], true));
		self::assertSame(['id' => IContainer::class], $inventory->project(IContainer::class, ['id']));
	}

	public function testMetadataOnlyRequestsNeverResolveServices(): void {
		$container = $this->createMock(IContainer::class);
		$container->method('getServiceList')->willReturn([IContainer::class, IRequest::class]);
		$container->expects(self::never())->method('get');
		$inventory = $this->inventory([], [], $container);
		self::assertCount(3, $inventory->query([]));
		self::assertCount(2, $inventory->query(['filters' => ['scope' => 'container']]));
		self::assertSame(['id' => IContainer::class], $inventory->project(IContainer::class, ['id']));
		self::assertSame(['registered' => true], $inventory->project(IContainer::class, ['registered']));
		self::assertContains('getServiceList', array_column($inventory->project(IContainer::class, ['methods'])['methods'], 'name'));
		self::assertSame([], $inventory->page([], 2)['rows']);
		$inventory->options();
		$inventory->selected([IContainer::class, IRequest::class]);
	}

	public function testActualContainerAssignmentsAndRequestLocalResolution(): void {
		$calls = 0;
		$container = new ServiceLocator();
		$container->set('actual-binding', static function() use (&$calls): InventoryBoundImplementation {
			$calls++;
			return new InventoryBoundImplementation();
		});
		$container->set(InventoryChild::class, 'actual-binding', IContainer::ALIAS);
		$container->set(InventoryOther::class, new InventoryImplementation(), IContainer::SHARED);
		$container->set(InventoryParent::class, 'parameter-value', IContainer::PARAMETER);
		$container->set(strtolower(InventoryParentExtension::class), new InventoryExtensionBound(), IContainer::SHARED);
		$container->set(IOutput::class, new \stdClass(), IContainer::PARAMETER);
		$inventory = $this->inventory([InventoryChild::class, InventoryOther::class, InventoryParent::class, InventoryParentExtension::class, IOutput::class], [], $container);
		$scope = ['filters' => ['scope' => 'container']];
		self::assertSame([], $inventory->page($scope, 2)['rows']);
		self::assertCount(5, $inventory->query($scope));
		self::assertSame(0, $calls);
		$rows = array_column($inventory->page($scope, 1)['rows'], null, 'id');
		self::assertSame(1, $calls);
		self::assertSame(InventoryBoundImplementation::class, $rows[InventoryChild::class]['service']);
		self::assertSame(InventoryImplementation::class, $rows[InventoryOther::class]['service']);
		self::assertSame(InventoryExtensionBound::class, $rows[InventoryParentExtension::class]['service']);
		self::assertNull($rows[InventoryParent::class]['service']);
		self::assertTrue($rows[InventoryParent::class]['registered']);
		self::assertNull($rows[IOutput::class]['service']);
		// The assigned class need not appear among the discoverable implementations.
		self::assertSame(['service' => InventoryBoundImplementation::class, 'implementations' => [InventoryImplementation::class]],
			$inventory->project(InventoryChild::class, ['service','implementations']));
		self::assertSame([InventoryChild::class], array_column($inventory->query($scope + ['search' => 'InventoryBoundImplementation read']), 'id'));
		self::assertSame([InventoryChild::class, InventoryParentExtension::class, InventoryOther::class],
			array_column(array_filter($inventory->query($scope + ['sort' => 'service']), static fn(array $row): bool => $row['service'] !== null), 'id'));
		self::assertSame(1, $calls);
		// A fresh AJAX inventory resolves again, including search before pagination.
		$fresh = $this->inventory([InventoryChild::class, InventoryOther::class, InventoryParent::class, InventoryParentExtension::class, IOutput::class], [], $container);
		$result = $fresh->query($scope + ['search' => 'InventoryBoundImplementation read']);
		self::assertSame([InventoryChild::class], array_column($result, 'id'));
		self::assertSame([InventoryBoundImplementation::class], array_column($result, 'service'));
		self::assertSame(2, $calls);
		self::assertSame(['service' => InventoryBoundImplementation::class], $fresh->project(InventoryChild::class, ['service']));
		self::assertSame(2, $calls);
	}

	public function testAnonymousAssignmentDoesNotExposeSourcePath(): void {
		$container = new ServiceLocator();
		$container->set(InventoryParent::class, new class implements InventoryParent {
			public function read(string $name): string { return $name; }
		}, IContainer::SHARED);
		$inventory = $this->inventory([InventoryParent::class], [], $container);
		self::assertSame(['registered' => true, 'service' => null], $inventory->project(InventoryParent::class, ['registered','service']));
	}

	public function testFactoryFailureIsNotAnUnknownAssignment(): void {
		$container = new ServiceLocator();
		$container->set(InventoryParent::class, static function() {
			throw new \InvalidArgumentException('Internal factory failure');
		});
		$inventory = $this->inventory([InventoryParent::class], [], $container);
		self::assertSame(['id' => InventoryParent::class], $inventory->project(InventoryParent::class, ['id']));
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Service resolution failed for ' . InventoryParent::class);
		$inventory->project(InventoryParent::class, ['service']);
	}

	public function testPreferredScopeIsInitialAndCanBeRemoved(): void {
		$inventory = $this->inventory([IOutput::class, IBase::class], [InventoryParent::class]);
		self::assertSame(['scope' => 'preferred'], $inventory->validateRequest([])['filters']);
		self::assertCount(3, $inventory->query([]));
		self::assertCount(3, $inventory->query(['filters' => ['scope' => 'preferred']]));
		self::assertCount(6, $inventory->query(['filters' => ['scope' => 'all']]));
		self::assertCount(6, $inventory->query(['filters' => ['scope' => '']]));
		self::assertContains(InventoryParent::class, array_column($inventory->query(['filters' => ['scope' => 'all']]), 'id'));
		self::assertSame([], $inventory->query(['search' => IOutput::class]));
		self::assertSame([IOutput::class], array_column($inventory->query(['search' => IOutput::class, 'filters' => ['scope' => 'all']]), 'id'));
		$this->expectException(\InvalidArgumentException::class);
		$inventory->query(['filters' => ['registered' => '1']]);
	}

	public function testDetailsAndNestedClassMetadataAreScoped(): void {
		$inventory = $this->inventory();
		$record = $inventory->project(IContainer::class, ['id','module','methods','constants','implementations']);
		self::assertSame('CoreFoundation', $record['module']);
		self::assertContains('getServiceList', array_column($record['methods'], 'name'));
		self::assertContains('SHARED', array_column($record['constants'], 'name'));
		self::assertSame('1', array_column($record['constants'], 'value', 'name')['SHARED']);
		self::assertSame([ServiceLocator::class], $record['implementations']);
		$class = $inventory->implementation(IContainer::class, ServiceLocator::class);
		self::assertSame('Core', $class['module']);
		self::assertContains(IContainer::class, $class['interfaces']);
		self::assertTrue(array_column($class['methods'], 'inContract', 'name')['getServiceList']);
		$this->expectException(\InvalidArgumentException::class);
		$inventory->implementation(IContainer::class, \stdClass::class);
	}

	public function testNativeInterfacesAreExcludedFromAllScopesAndSelection(): void {
		$native = [\ArrayAccess::class, \Countable::class, \Stringable::class, \BackedEnum::class, \UnitEnum::class, \DateTimeInterface::class, \JsonSerializable::class];
		$inventory = $this->inventory($native, $native);
		self::assertCount(3, $inventory->page([], 1)['rows']);
		self::assertSame([IContainer::class], array_column($inventory->query(['filters' => ['scope' => 'container']]), 'id'));
		self::assertSame([], array_intersect($native, array_column($inventory->query(['filters' => ['scope' => 'all']]), 'id')));
		$this->expectException(\InvalidArgumentException::class);
		$inventory->project(\ArrayAccess::class, ['id','methods']);
	}

	public function testInheritanceOnlyInDetailsAndExactNameNavigation(): void {
		$inventory = $this->inventory([IBase::class, IOutput::class, IDisplay::class, InventoryParent::class, InventoryParentExtension::class, InventoryChild::class]);
		foreach ($inventory->page(['filters' => ['scope' => 'all']], 1)['rows'] as $row) {
			self::assertArrayNotHasKey('parents', $row);
			self::assertArrayNotHasKey('interfaceLinks', $row);
		}
		foreach ($inventory->page(['filters' => ['scope' => 'all', 'inherited' => '1']], 1)['rows'] as $row) {
			self::assertArrayNotHasKey('parents', $row);
			self::assertArrayNotHasKey('interfaceLinks', $row);
		}
		self::assertSame([InventoryParent::class], array_column($inventory->query(['search' => InventoryParent::class, 'filters' => ['scope' => 'all']]), 'id'));
		self::assertSame([InventoryParent::class], array_column($inventory->query(['search' => 'inventoryparent', 'filters' => ['scope' => 'all']]), 'id'));
		self::assertSame([IOutput::class], array_column($inventory->query(['search' => 'ioutput', 'filters' => ['scope' => 'all']]), 'id'));
		$partial = array_column($inventory->query(['search' => 'InventoryPar', 'filters' => ['scope' => 'all']]), 'id');
		self::assertContains(InventoryParentExtension::class, $partial);
		self::assertNotContains(InventoryChild::class, $partial);
		self::assertSame([IBase::class], array_column($inventory->query(['search' => strtolower(IBase::class), 'filters' => ['scope' => 'all']]), 'id'));
		self::assertSame([], $inventory->query(['search' => IBase::class, 'filters' => ['scope' => 'container']]));
		$detail = $inventory->withInterfaceLinks($inventory->project(IOutput::class, ['parents','methods']));
		self::assertContains(IBase::class, $detail['parents']);
		self::assertContains(IBase::class, $detail['interfaceLinks']);
		self::assertContains(IOutput::class, $detail['interfaceLinks']);
		self::assertArrayNotHasKey('interfaceLinks', $inventory->project(IOutput::class, ['parents']));
	}

	public function testImplementationMethodsIdentifyContractsAndInheritDocumentation(): void {
		$inventory = $this->inventory([InventoryParent::class, InventoryChild::class, InventoryOther::class]);
		$record = $inventory->implementation(InventoryChild::class, InventoryImplementation::class);
		$methods = array_column($record['methods'], null, 'name');
		$read = array_column($methods['read']['contracts'], 'phpDoc', 'id');
		self::assertCount(2, $read);
		self::assertSame("Reads a value.\n\n@param string \$name Key.\n@return string Value.", $read[InventoryParent::class]);
		self::assertSame('Second contract.', $read[InventoryOther::class]);
		self::assertArrayNotHasKey(InventoryChild::class, $read);
		self::assertSame('', $methods['read']['phpDoc']);
		self::assertTrue($methods['read']['inContract']);
		self::assertSame('Own implementation documentation.', $methods['own']['phpDoc']);
		self::assertSame([['id' => InventoryOther::class, 'phpDoc' => '']], $methods['own']['contracts']);
		self::assertFalse($methods['own']['inContract']);
		self::assertSame('{@inheritDoc}', $methods['explicit']['phpDoc']);
		self::assertSame([['id' => InventoryOther::class, 'phpDoc' => 'Explicit interface documentation.']], $methods['explicit']['contracts']);
		self::assertSame([], $methods['additional']['contracts']);
		self::assertSame([['id' => \Countable::class, 'phpDoc' => '']], $methods['count']['contracts']);
		self::assertArrayNotHasKey('interfaceLinks', $record);
		$detail = $inventory->withInterfaceLinks($record);
		self::assertContains(InventoryParent::class, $detail['interfaceLinks']);
		self::assertContains(InventoryOther::class, $detail['interfaceLinks']);
		self::assertNotContains(InventoryImplementation::class, $detail['interfaceLinks']);
		self::assertNotContains(\Countable::class, $detail['interfaceLinks']);
		$export = $inventory->project(InventoryChild::class, ['implementationDetails']);
		self::assertSame($record, $export['implementationDetails'][0]);
	}

	public function testPhpDocIsNormalizedBeforeEveryProjection(): void {
		$inventory = $this->inventory([InventoryParent::class, InventoryParentExtension::class]);
		$record = $inventory->project(InventoryParent::class, ['description','phpDoc','methods','constants']);
		self::assertSame('Example contract.', $record['description']);
		self::assertSame("Example contract.\n\n- Item\n* Bullet\n\n@see InventoryParentExtension", $record['phpDoc']);
		self::assertSame("Reads a value.\n\n@param string \$name Key.\n@return string Value.", $record['methods'][0]['phpDoc']);
		self::assertSame('Example constant.', $record['constants'][0]['phpDoc']);
	}

	public function testSelectionRejectsNonInventoryIdentity(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->inventory()->selected([IContainer::class, \Stringable::class]);
	}
}


/**
 * Example contract.
 *
 * - Item
 * * Bullet
 *
 * @see InventoryParentExtension
 */
interface InventoryParent {

	/** Example constant. */
	public const SAMPLE = 1;

	/**
	 * Reads a value.
	 *
	 * @param string $name Key.
	 * @return string Value.
	 */
	public function read(string $name): string;
}

interface InventoryParentExtension extends InventoryParent {}
interface InventoryChild extends InventoryParent {}

interface InventoryOther {

	/** Second contract. */
	public function read(string $name): string;

	/** Other interface documentation. */
	public function own(): void;

	/** Explicit interface documentation. */
	public function explicit(): void;
}

final class InventoryImplementation implements InventoryChild, InventoryOther, \Countable {

	public function read(string $name): string { return $name; }

	/** Own implementation documentation. */
	public function own(): void {}

	/** {@inheritDoc} */
	public function explicit(): void {}

	public function additional(): void {}

	/** Own count documentation. */
	public function count(): int { return 0; }
}

final class InventoryBoundImplementation implements InventoryChild {

	public function read(string $name): string { return $name; }
}

final class InventoryExtensionBound implements InventoryParentExtension {

	public function read(string $name): string { return $name; }
}
