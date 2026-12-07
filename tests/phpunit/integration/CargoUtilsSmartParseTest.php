<?php

use MediaWiki\Parser\Parser;
use MediaWiki\Title\Title;

/**
 * @group Database
 * @covers CargoUtils::smartParse
 */
class CargoUtilsSmartParseTest extends MediaWikiIntegrationTestCase {

	/**
	 * Parsoid calls parser functions while the legacy parser is only
	 * preprocessing; links must come out as real links then (T447214).
	 */
	public function testLinkWhilePreprocessing() {
		$parser = $this->getServiceContainer()->getParserFactory()->create();
		$parser->startExternalParse(
			Title::makeTitle( NS_MAIN, 'CargoUtilsSmartParseTest' ),
			ParserOptions::newFromAnon(),
			Parser::OT_PREPROCESS
		);

		$actual = CargoUtils::smartParse( '[[Some page]]', $parser );

		$this->assertStringNotContainsString( '<!--LINK', $actual );
		$this->assertStringContainsString( '>Some page</a>', $actual );
		$this->assertStringNotContainsString( '<p>', $actual );
	}
}
