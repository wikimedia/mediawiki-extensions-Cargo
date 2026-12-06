<?php

use Wikimedia\AtEase\AtEase;
use Wikimedia\TestingAccessWrapper;

/**
 * @covers CargoExport
 */
class CargoExportTest extends MediaWikiIntegrationTestCase {

	public function testDisplayCSVData() {
		$query = $this->createMock( CargoSQLQuery::class );
		$query->method( 'run' )->willReturn( [
			[ 'Name' => 'Zoë Müller', 'City' => 'Kraków' ],
		] );
		$export = TestingAccessWrapper::newFromObject( new CargoExport() );

		$deprecations = [];
		set_error_handler( static function ( $errno, $errstr ) use ( &$deprecations ) {
			$deprecations[] = $errstr;
			return true;
		}, E_DEPRECATED );
		ob_start();
		// header() warns because PHPUnit has already sent output
		AtEase::suppressWarnings();
		$export->displayCSVData( [ $query ], ',', 'results.csv', false );
		AtEase::restoreWarnings();
		$csv = ob_get_clean();
		restore_error_handler();

		// fputcsv() without $escape is deprecated since PHP 8.4
		$this->assertSame( [], $deprecations );

		// UTF-8 with a byte order mark, so that Excel and browsers both read it (T388621)
		$this->assertSame( "\u{FEFF}Name,City\n\"Zoë Müller\",Kraków\n", $csv );
	}
}
