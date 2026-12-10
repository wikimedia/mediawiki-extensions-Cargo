<?php
/**
 * Class for the #cargo_declare parser function, as well as for the creation
 * (and re-creation) of Cargo database tables.
 *
 * @author Yaron Koren
 * @ingroup Cargo
 */

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

class CargoDeclare {

	public static $settings = [];

	/**
	 * "Reserved words" - terms that should not be used as table or field
	 * names, because they are reserved for SQL.
	 * (Some words here are much more likely to be used than others.)
	 * @todo - currently this list only includes reserved words from
	 * MySQL; other DB systems' additional words (if any) should be added
	 * as well.
	 *
	 * @var string[]
	 */
	private static $sqlReservedWords = [
		'accessible', 'add', 'all', 'alter', 'analyze',
		'and', 'as', 'asc', 'asensitive', 'before',
		'between', 'bigint', 'binary', 'blob', 'both',
		'by', 'call', 'cascade', 'case', 'change',
		'char', 'character', 'check', 'collate', 'column',
		'condition', 'constraint', 'continue', 'convert', 'create',
		'cross', 'current_date', 'current_time', 'current_timestamp', 'current_user',
		'cursor', 'database', 'databases', 'day_hour', 'day_microsecond',
		'day_minute', 'day_second', 'dec', 'decimal', 'declare',
		'default', 'delayed', 'delete', 'desc', 'describe',
		'deterministic', 'distinct', 'distinctrow', 'div', 'double',
		'drop', 'dual', 'each', 'else', 'elseif',
		'enclosed', 'escaped', 'exists', 'exit', 'explain',
		'false', 'fetch', 'float', 'float4', 'float8',
		'for', 'force', 'foreign', 'from', 'fulltext',
		'generated', 'get', 'grant', 'group', 'having',
		'high_priority', 'hour_microsecond', 'hour_minute', 'hour_second', 'if',
		'ignore', 'in', 'index', 'infile', 'inner',
		'inout', 'insensitive', 'insert', 'int', 'int1',
		'int2', 'int3', 'int4', 'int8', 'integer',
		'interval', 'into', 'io_after_gtids', 'io_before_gtids', 'is',
		'iterate', 'join', 'key', 'keys', 'kill',
		'leading', 'leave', 'left', 'like', 'limit',
		'linear', 'lines', 'load', 'localtime', 'localtimestamp',
		'lock', 'long', 'longblob', 'longtext', 'loop',
		'low_priority', 'master_bind', 'master_ssl_verify_server_cert', 'match', 'maxvalue',
		'mediumblob', 'mediumint', 'mediumtext', 'middleint', 'minute_microsecond',
		'minute_second', 'mod', 'modifies', 'natural', 'no_write_to_binlog',
		'not', 'null', 'numeric', 'on', 'optimize',
		'optimizer_costs', 'option', 'optionally', 'or', 'order',
		'out', 'outer', 'outfile', 'partition', 'precision',
		'primary', 'procedure', 'purge', 'range', 'read',
		'read_write', 'reads', 'real', 'references', 'regexp',
		'release', 'rename', 'repeat', 'replace', 'require',
		'resignal', 'restrict', 'return', 'revoke', 'right',
		'rlike', 'schema', 'schemas', 'second_microsecond', 'select',
		'sensitive', 'separator', 'set', 'show', 'signal',
		'smallint', 'spatial', 'specific', 'sql', 'sql_big_result',
		'sql_calc_found_rows', 'sql_small_result', 'sqlexception', 'sqlstate', 'sqlwarning',
		'ssl', 'starting', 'stored', 'straight_join', 'table',
		'terminated', 'then', 'tinyblob', 'tinyint', 'tinytext',
		'to', 'trailing', 'trigger', 'true', 'undo',
		'union', 'unique', 'unlock', 'unsigned', 'update',
		'usage', 'use', 'using', 'utc_date', 'utc_time',
		'utc_timestamp', 'values', 'varbinary', 'varchar', 'varcharacter',
		'varying', 'virtual', 'when', 'where', 'while',
		'with', 'write', 'xor', 'year_month', 'zerofill'
	];

	/**
	 * Words that are similarly reserved for Cargo - thankfully, a much
	 * shorter list.
	 *
	 * @var string[]
	 */
	private static $cargoReservedWords = [
		'holds', 'matches', 'near', 'within'
	];

	/**
	 * FIXME: Should this throw an exception instead? This will
	 * enhance the method to be better tested.
	 *
	 * @param string $name The name of the table or field
	 * @param string $type The type of the field provided
	 * @return string|null
	 */
	public static function validateFieldOrTableName( $name, $type ) {
		// We can just call text() on all of these wfMessage() calls,
		// since the resulting text is passed to formatFieldError(),
		// which HTML-encodes the text.
		// TODO: use of raw wfMessage here may cause user-at-time-of-parse's language to be leaked into the parser cache
		if ( $type == 'table' ) {
			$typeDisplay = wfMessage( 'cargo-cargotables-header-table' )->text();
		} elseif ( $type == 'parent table' ) {
			$typeDisplay = wfMessage( 'cargo-parenttable' )->text();
		} elseif ( $type == 'field' ) {
			$typeDisplay = wfMessage( 'cargo-field' )->text();
		} else {
			$typeDisplay = '';
		}
		if ( $name === '' ) {
			return wfMessage( "cargo-declare-validate-empty-name", $typeDisplay )->text();
		} elseif ( preg_match( '/\s/', $name ) ) {
			return wfMessage( "cargo-declare-validate-has-whitespace", $typeDisplay, $name )->text();
		} elseif ( strpos( $name, '_' ) === 0 ) {
			return wfMessage( "cargo-declare-validate-starts-underscore", $typeDisplay, $name )->text();
		} elseif ( substr( $name, -1 ) === '_' ) {
			return wfMessage( "cargo-declare-validate-ends-underscore", $typeDisplay, $name )->text();
		} elseif ( strpos( $name, '__' ) !== false ) {
			return wfMessage( "cargo-declare-validate-gt1-underscore", $typeDisplay, $name )->text();
		} elseif ( preg_match( '/[\.,\-\'"<>(){}\[\]\\\\\/]/', $name ) ) {
			return wfMessage( "cargo-declare-validate-bad-character", $typeDisplay, $name, '.,-\'"<>(){}[]\/' )->text();
		} elseif ( in_array( strtolower( $name ), self::$sqlReservedWords ) ) {
			return wfMessage( "cargo-declare-validate-name-sql-kw", $name, $typeDisplay )->text();
		} elseif ( in_array( strtolower( $name ), self::$cargoReservedWords ) ) {
			return wfMessage( "cargo-declare-validate-name-cargo-kw", $name, $typeDisplay )->text();
		}
		return null;
	}

	/**
	 * Handles the #cargo_declare parser function.
	 *
	 * @param Parser $parser
	 * @return string
	 */
	public static function run( Parser $parser ) {
		$params = func_get_args();
		array_shift( $params ); // we already know the $parser...
		$args = [];
		foreach ( $params as $key => $value ) {
			$parts = explode( '=', $value, 2 );
			if ( count( $parts ) != 2 ) {
				continue;
			}
			$key = trim( $parts[0] );
			$value = trim( $parts[1] );
			$args[$key] = $value;
		}
		return self::declareTable( $parser, $args );
	}

	/**
	 * Implements #cargo_declare functionality which is shared among parser function and lua
	 *
	 * @param Parser $parser
	 * @param array $params
	 * @return string|null
	 */
	public static function declareTable( $parser, $params ) {
		if ( $parser->getPage()->getNamespace() !== NS_TEMPLATE ) {
			return CargoUtils::formatError( $parser->msg( "cargo-declare-must-from-template" )->parse() );
		}

		$tableName = null;
		$parentTables = [];
		$drilldownTabsParams = [];
		$tableSchema = new CargoTableSchema();
		$hasStartEvent = false;
		$hasEndEvent = false;
		foreach ( $params as $key => $value ) {
			if ( $key == '_table' ) {
				$tableName = $value;
				if ( in_array( strtolower( $tableName ), self::$sqlReservedWords ) ) {
					return CargoUtils::formatError( $parser->msg( "cargo-declare-tablenm-is-sql-kw", $tableName )->parse() );
				} elseif ( in_array( strtolower( $tableName ), self::$cargoReservedWords ) ) {
					return CargoUtils::formatError( $parser->msg( "cargo-declare-tablenm-is-cargo-kw", $tableName )->parse() );
				}
			} elseif ( $key == '_parentTables' ) {
				$tables = explode( ';', $value );
				foreach ( $tables as $table ) {
					$parentTable = [];
					$parentTableAlias = '';
					$foundMatch = preg_match( '/([^(]*)\s*\((.*)\)/s', $table, $matches );
					if ( $foundMatch ) {
						$parentTableName = trim( $matches[1] );
						if ( count( $matches ) >= 2 ) {
							$extraParams = explode( ',', $matches[2] );
							foreach ( $extraParams as $extraParam ) {
								if ( $extraParam ) {
									$extraParamParts = explode( '=', $extraParam, 2 );
									$extraParamKey = trim( $extraParamParts[0] );
									$extraParamValue = trim( $extraParamParts[1] );
									if ( $extraParamKey == '_localField' ) {
										$parentTable['_localField'] = $extraParamValue;
									} elseif ( $extraParamKey == '_remoteField' ) {
										$parentTable['_remoteField'] = $extraParamValue;
									} elseif ( $extraParamKey == '_alias' ) {
										$parentTableAlias = htmlspecialchars( $extraParamValue );
									} else {
										// It shouldn't be anything else.
										return CargoUtils::formatError( $parser->msg( "cargo-declare-parenttable-bad-parameter", $extraParamKey )->parse() );
									}
								}
							}
						}
					} else {
						$parentTableName = trim( $table );
					}
					if ( $parentTableName ) {
						if ( !$parentTableAlias ) {
							if ( array_key_exists( '_localField', $parentTable ) &&
								 $parentTable['_localField'] != '_pageName' ) {
								$parentTableAlias = strtolower( $parentTable['_localField'] );
								if ( array_key_exists( $parentTableAlias, $parentTables ) ) {
									$count =
										substr_count( implode( ',', array_keys( $parentTables ) ),
											$parentTableAlias );
									$parentTableAlias .= "_$count";
								}
							} else {
								$parentTableAlias = CargoUtils::makeDifferentAlias( $parentTableName );
								if ( array_key_exists( $parentTableAlias, $parentTables ) ) {
									$count =
										substr_count( implode( ',', array_keys( $parentTables ) ),
											$parentTableAlias );
									$parentTableAlias .= "_$count";
								}
							}
						}
						if ( !array_key_exists( '_localField', $parentTable ) ) {
							$parentTable['_localField'] = '_pageName';
						}
						if ( !array_key_exists( '_remoteField', $parentTable ) ) {
							$parentTable['_remoteField'] = '_pageName';
						}
						$parentTable['Name'] = $parentTableName;
						$parentTables[$parentTableAlias] = $parentTable;

						// Validate the parent table's name.
						$validationError = self::validateFieldOrTableName( $parentTableName, 'parent table' );
						if ( $validationError !== null ) {
							return CargoUtils::formatError( $validationError );
						}
					}
				}
			} elseif ( $key == '_drilldownTabs' ) {
				$value = CargoUtils::smartSplit( ',', $value );
				foreach ( $value as $tabValues ) {
					$foundMatch = preg_match_all( '/([^(]*)\s*\(?([^)]*)\)?/s', $tabValues, $matches );
					if ( $foundMatch == false ) {
						continue;
					}
					$tabName = $matches[1][0];
					$tabName = trim( $tabName );
					if ( !$tabName ) {
						continue;
					}
					$extraParams = $matches[2][0];
					$params = preg_split( '~(?<!\\\)' . preg_quote( ';', '~' ) . '~', $extraParams );
					$tabParams = [];
					foreach ( $params as $param ) {
						if ( !$param ) {
							continue;
						}
						$param = array_map( 'trim', explode( '=', $param, 2 ) );
						if ( $param[0] == 'fields' ) {
							$fields = array_map( 'trim', explode( ',', $param[1] ) );
							$drilldownFields = [];
							foreach ( $fields as $field ) {
								$field = array_map( 'trim', explode( '=', $field ) );
								if ( count( $field ) == 2 ) {
									$drilldownFields[$field[1]] = $field[0];
								} else {
									$drilldownFields[] = $field[0];
								}
							}
							$tabParams[$param[0]] = $drilldownFields;
						} else {
							$tabParams[$param[0]] = $param[1];
						}
					}
					if ( !array_key_exists( 'format', $tabParams ) ) {
						$tabParams['format'] = 'category';
					}
					if ( !array_key_exists( 'fields', $tabParams ) ) {
						$tabParams['fields'] = [ 'Title' => '_pageName' ];
					}
					$drilldownTabsParams[$tabName] = $tabParams;
				}
			} else {
				$fieldName = $key;
				$fieldDescriptionStr = $value;
				// Validate field name.
				$validationError = self::validateFieldOrTableName( $fieldName, 'field' );
				if ( $validationError !== null ) {
					return CargoUtils::formatError( $validationError );
				}

				try {
					$fieldDescription = CargoFieldDescription::newFromString( $fieldDescriptionStr );
				} catch ( Exception $e ) {
					return CargoUtils::formatError( $e->getMessage() );
				}
				if ( $fieldDescription == null ) {
					return CargoUtils::formatError( $parser->msg( "cargo-declare-field-parse-fail", $fieldName )->parse() );
				}
				if ( $fieldDescription->mIsHierarchy == true && $fieldDescription->mType == 'Coordinates' ) {
					return CargoUtils::formatError( $parser->msg( "cargo-declare-bad-hierarchy-type", $fieldDescription->mType )->parse() );
				}
				if ( $fieldDescription->mType == "Start date" || $fieldDescription->mType == "Start datetime" ) {
					if ( !$hasStartEvent ) {
						$hasStartEvent = true;
					} else {
						return CargoUtils::formatError( $parser->msg( "cargo-declare-ne1-startdttm" )->parse() );
					}
				}
				if ( $fieldDescription->mType == "End date" || $fieldDescription->mType == "End datetime" ) {
					if ( !$hasEndEvent && $hasStartEvent ) {
						$hasEndEvent = true;
					} elseif ( !$hasStartEvent ) {
						// if End date/datetime is declared before Start date/datetime type field
						return CargoUtils::formatError( $parser->msg( "cargo-declare-def-start-before-end" )->parse() );
					} else {
						return CargoUtils::formatError( $parser->msg( "cargo-declare-ne1-enddttm" )->parse() );
					}
				}
				$tableSchema->mFieldDescriptions[$fieldName] = $fieldDescription;
			}
		}

		// Validate table name.
		if ( $tableName == '' ) {
			return CargoUtils::formatError( $parser->msg( "cargo-notable" )->parse() );
		}
		$validationError = self::validateFieldOrTableName( $tableName, 'table' );
		if ( $validationError !== null ) {
			return CargoUtils::formatError( $validationError );
		}

		// Validate table name.

		$cdb = CargoUtils::getDB();

		foreach ( $parentTables as $extraParams ) {
			$parentTableName = $extraParams['Name'];
			$localField = $extraParams['_localField'] ?? '';
			$remoteField = $extraParams['_remoteField'];

			// Validate that parent table exists.
			if ( !$cdb->tableExists( $parentTableName, __METHOD__ ) ) {
				// orig, gives wrong tablename
				return CargoUtils::formatError( $parser->msg( "cargo-declare-parenttable-not-exist", $parentTableName )->parse() );
			}

			// Validate that remote field exists.
			if ( !$cdb->fieldExists( $parentTableName, $remoteField, __METHOD__ ) ) {
				return CargoUtils::formatError( $parser->msg( "cargo-declare-parenttable-no-field", $parentTableName, $remoteField )->parse() );
			}

			// Validate that local field exists;
			// this needs to be validated against what is declared
			// rather than against the DB, since the table may
			// not be built yet.
			$parentLocalFieldOK = false;
			// Declared field names are stored in CargoTableSchema()
			// object $tableSchema - check declared field names.
			foreach ( $tableSchema->mFieldDescriptions as $a => $b ) {
				if ( $a == $localField ) {
					$parentLocalFieldOK = true;
				}
			}
			// Check implied field name _pageName.
			if ( $localField == "_pageName" ) {
				$parentLocalFieldOK = true;
			}
			if ( !$parentLocalFieldOK ) {
				return CargoUtils::formatError( $parser->msg( "cargo-declare-invalid-localfield", $localField )->parse() );
			}
		}

		$parserOutput = $parser->getOutput();

		$parserOutput->setPageProperty( 'CargoTableName', $tableName );
		$parserOutput->setPageProperty( 'CargoParentTables', serialize( $parentTables ) );
		$parserOutput->setPageProperty( 'CargoDrilldownTabsParams', serialize( $drilldownTabsParams ) );
		$parserOutput->setPageProperty( 'CargoFields', $tableSchema->toDBString() );

		// Link to the Special:CargoTables page for this table, if it
		// exists already - otherwise, explain that it needs to be
		// created.
		$text = $parser->msg( 'cargo-definestable', $tableName )->text();
		$cdb = CargoUtils::getDB();
		if ( $cdb->tableExists( $tableName, __METHOD__ ) ) {
			$ct = SpecialPage::getTitleFor( 'CargoTables' );
			$pageName = $ct->getPrefixedText() . "/$tableName";
			$viewTableMsg = $parser->msg( 'cargo-cargotables-viewtablelink' )->parse();
			$text .= " [[$pageName|$viewTableMsg]].";
		} else {
			$text .= ' ' . $parser->msg( 'cargo-tablenotcreated' )->text();
		}

		// Also link to the replacement table, if it exists.
		if ( $cdb->tableExists( $tableName . '__NEXT', __METHOD__ ) ) {
			$text .= ' ' . $parser->msg( "cargo-cargotables-replacementgenerated" )->parse();
			$ctPage = CargoUtils::getSpecialPage( 'CargoTables' );
			$ctURL = $ctPage->getPageTitle()->getFullURL();
			$viewURL = $ctURL . '/' . $tableName;
			$viewURL .= strpos( $viewURL, '?' ) ? '&' : '?';
			$viewURL .= "_replacement";
			$viewReplacementTableMsg = $parser->msg( 'cargo-cargotables-viewreplacementlink' )->parse();
			$text .= "; [$viewURL $viewReplacementTableMsg].";
		}

		// For use by the Page Exchange extension and possibly others,
		// to automatically generate a Cargo table after the template
		// that declares it is created.
		if ( array_key_exists( 'createData', self::$settings ) ) {
			$userID = self::$settings['userID'];
			$user = MediaWikiServices::getInstance()
				->getUserFactory()
				->newFromId( (int)$userID );
			$title = Title::castFromPageReference( $parser->getPage() );
			$templatePageID = $title->getArticleID();
			CargoUtils::recreateDBTablesForTemplate(
				$templatePageID,
				$createReplacement = false,
				$user,
				$tableName,
				$tableSchema,
				$parentTables
			);

			// Populate (or re-populate) the table with any
			// existing data from the wiki.
			// @todo This should cycle through *all* the pages,
			// 500 at a time, in case there are a lot.
			$titlesToStore = $title->getTemplateLinksTo( [ 'LIMIT' => 1000 ] );
			$jobs = [];
			foreach ( $titlesToStore as $titleToStore ) {
				$jobs[] = new CargoPopulateTableJob( $titleToStore, [ 'dbTableName' => $tableName ] );
			}
			MediaWikiServices::getInstance()->getJobQueueGroup()->push( $jobs );

			// Ensure that this code doesn't get called more than
			// once per page save.
			unset( self::$settings['createData'] );
		}

		return $text;
	}

}
