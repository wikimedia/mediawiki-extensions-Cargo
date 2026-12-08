<?php

/**
 * @covers CargoStore
 */
class CargoStoreTest extends MediaWikiIntegrationTestCase {

	private function getTableSchema(): CargoTableSchema {
		$tableSchema = new CargoTableSchema();
		$tableSchema->addField( 'should', CargoFieldDescription::newFromDBArray(
			[ 'type' => 'Boolean', 'mandatory' => true ]
		) );
		$tableSchema->addField( 'note', CargoFieldDescription::newFromDBArray( [ 'type' => 'String' ] ) );
		return $tableSchema;
	}

	public static function provideRejectedValues(): array {
		return [
			'mandatory field not passed' => [ [ 'note' => 'hello' ] ],
			'mandatory field blank' => [ [ 'should' => '', 'note' => 'hello' ] ],
			'mandatory field null' => [ [ 'should' => null ] ],
			'nothing passed' => [ [] ],
		];
	}

	/**
	 * @dataProvider provideRejectedValues
	 */
	public function testBlankOrRejectBadDataRejectsMissingMandatoryField( array $values ): void {
		$error = CargoStore::blankOrRejectBadData( null, null, 'test', $values, $this->getTableSchema() );

		$this->assertSame( 'Mandatory field, "should", cannot have a blank value.', $error );
	}

	public function testBlankOrRejectBadDataAcceptsMissingOptionalField(): void {
		$values = [ 'should' => '1' ];
		$error = CargoStore::blankOrRejectBadData( null, null, 'test', $values, $this->getTableSchema() );

		$this->assertNull( $error );
		$this->assertSame( [ 'should' => '1' ], $values );
	}
}
