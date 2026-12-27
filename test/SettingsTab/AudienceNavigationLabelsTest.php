<?php declare(strict_types=1);

namespace Base3\ClientStack\Test\SettingsTab;

use PHPUnit\Framework\TestCase;

final class AudienceNavigationLabelsTest extends TestCase {

	public function testAllLanguageCatalogsUseConciseAudienceTabLabels(): void {
		$expected = [
			'ar' => ['مجموعات', 'ميزات'],
			'bg' => ['Групи', 'Функции'],
			'de' => ['Gruppen', 'Features'],
			'en' => ['Groups', 'Features'],
			'es' => ['Grupos', 'Funciones'],
			'fr' => ['Groupes', 'Fonctionnalités'],
			'hi' => ['समूह', 'सुविधाएँ'],
			'it' => ['Gruppi', 'Funzionalità'],
			'pl' => ['Grupy', 'Funkcje'],
			'pt' => ['Grupos', 'Funcionalidades'],
			'ru' => ['Группы', 'Функции'],
			'zh' => ['群组', '功能']
		];
		$dir = dirname(__DIR__, 2).'/lang/Settings';
		foreach ($expected as $language => [$groups, $features]) {
			$catalog = parse_ini_file($dir.'/'.$language.'.ini', true, INI_SCANNER_RAW);
			self::assertIsArray($catalog, $language);
			self::assertSame('BASE3', $catalog['base3settingstab']['label'], $language);
			self::assertSame($groups, $catalog['authorizationgroupssettingstab']['label'], $language);
			self::assertSame($features, $catalog['authorizationfeaturessettingstab']['label'], $language);
		}
	}
}
