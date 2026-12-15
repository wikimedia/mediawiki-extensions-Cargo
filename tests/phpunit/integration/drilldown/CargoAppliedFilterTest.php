<?php

use MediaWiki\Title\Title;

/**
 * @group Database
 *
 * @covers CargoAppliedFilter
 * @covers CargoFilter
 */
class CargoAppliedFilterTest extends MediaWikiIntegrationTestCase {

	private const TABLE = 'DrilldownBlanks';

	protected function setUp(): void {
		parent::setUp();

		$template = $this->getExistingTestPage( Title::makeTitle( NS_TEMPLATE, self::TABLE ) );
		$this->editPage(
			$template,
			CargoIntegrationTestUtils::getCargoTableDeclaration(
				self::TABLE,
				[ 'Data' => 'String', 'Number' => 'Integer' ]
			)
		);
		CargoUtils::recreateDBTablesForTemplate(
			$template->getId(),
			false,
			$this->getTestUser()->getUser(),
			self::TABLE
		);

		// Store the rows the same way mw.ext.cargo.store() does: unlike
		// #cargo_store, it keeps an empty value as an empty string.
		$rows = [
			'Blank nil' => [],
			'Blank empty' => [ 'Data' => '', 'Number' => '0' ],
			'Blank data' => [ 'Data' => 'has data', 'Number' => '5' ],
		];
		$tableSchema = $this->getTableSchema();
		foreach ( $rows as $pageName => $values ) {
			$title = $this->getExistingTestPage( $pageName )->getTitle();
			CargoStore::storeAllData( $title, self::TABLE, $values, $tableSchema );
		}
	}

	private function getTableSchema(): CargoTableSchema {
		return CargoUtils::getTableSchemas( [ self::TABLE ] )[self::TABLE];
	}

	private function getFilter( string $fieldName ): CargoFilter {
		return new CargoFilter(
			$fieldName,
			self::TABLE,
			self::TABLE,
			$this->getTableSchema()->mFieldDescriptions[$fieldName],
			[],
			[],
			$this->getServiceContainer()->getContentLanguage()
		);
	}

	private function getPagesForNone( string $fieldName ): array {
		$appliedFilter = CargoAppliedFilter::create(
			$this->getFilter( $fieldName ),
			'_none',
			$this->getServiceContainer()->getContentLanguage()
		);
		$cdb = CargoUtils::getDB();
		$pageNameField = CargoUtils::escapedFieldName( $cdb, [ self::TABLE => self::TABLE ], '_pageName' );
		$res = $cdb->select(
			[ self::TABLE => self::TABLE ],
			[ 'page_name' => $pageNameField ],
			$appliedFilter->checkSQL(),
			__METHOD__,
			[ 'ORDER BY' => $pageNameField ]
		);
		$pageNames = [];
		foreach ( $res as $row ) {
			$pageNames[] = $row->page_name;
		}
		return $pageNames;
	}

	public function testNoneMatchesNullAndEmptyString(): void {
		$this->assertSame( [ 'Blank empty', 'Blank nil' ], $this->getPagesForNone( 'Data' ) );
	}

	public function testNoneDoesNotMatchZero(): void {
		$this->assertSame( [ 'Blank nil' ], $this->getPagesForNone( 'Number' ) );
	}

	public function testNoneCountIncludesNullAndEmptyString(): void {
		$values = $this->getFilter( 'Data' )->getAllValues( null, [], false, self::TABLE );
		$this->assertSame( 2, (int)$values['_none'] );
		$this->assertSame( 1, (int)$values['has data'] );
	}
}
