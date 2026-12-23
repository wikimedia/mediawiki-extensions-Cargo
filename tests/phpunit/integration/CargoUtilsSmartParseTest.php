<?php

use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Parser\Parser;
use MediaWiki\Request\FauxRequest;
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

	/**
	 * action=pagevalues passes a parser that has not started a parse,
	 * so its output type is not set yet and must not be read (T449987).
	 */
	public function testParserNotStartedInPageValues() {
		$this->setRequest( new FauxRequest( [ 'action' => 'pagevalues' ] ) );
		// The same steps as CargoPageValues and CargoQueryDisplayer.
		$parser = $this->getServiceContainer()->getParserFactory()->create();
		$parser->setOptions( ParserOptions::newFromAnon() );
		$parser->resetOutput();
		$parser->setPage( PageReferenceValue::localReference( NS_SPECIAL, 'PageValues/Some page' ) );

		$actual = CargoUtils::smartParse( '[[Some page]]', $parser );

		$this->assertStringContainsString( '>Some page</a>', $actual );
	}
}
