<?php
/**
 * Defines a class, CargoFilter, that holds the information in a filter.
 *
 * Based heavily on SD_Filter.php in the Semantic Drilldown extension.
 *
 * @author Yaron Koren
 * @ingroup Cargo
 */

class CargoFilter {
	public $name;
	public $tableAlias;
	public $tableName;
	public $fieldType;
	public $fieldDescription;
	public $searchableFiles;
	public $searchablePages;
	private $lang;
	public $allowed_values;
	public $required_filters = [];
	public $possible_applied_filters = [];

	public function __construct( $name, $tableAlias, $tableName, $fieldDescription, $searchablePages,
			$searchableFiles, $lang ) {
		$this->name = $name;
		$this->tableAlias = $tableAlias;
		$this->tableName = $tableName;
		$this->fieldDescription = $fieldDescription;
		$this->searchablePages = $searchablePages;
		$this->searchableFiles = $searchableFiles;
		$this->lang = $lang;
	}

	public function addRequiredFilter( $filterName ) {
		$this->required_filters[] = $filterName;
	}

	public function getTableName() {
		return $this->tableName;
	}

	public function getDateParts( $dateFromDB ) {
		// @TODO - This code may no longer be necessary.
		if ( $dateFromDB instanceof DateTime ) {
			$year = $dateFromDB->format( 'Y' );
			$month = $dateFromDB->format( 'm' );
			$day = $dateFromDB->format( 'd' );
			return [ $year, $month, $day ];
		}

		// It's a string.
		$dateParts = explode( '-', $dateFromDB );
		if ( count( $dateParts ) == 3 ) {
			return $dateParts;
		} else {
			// year, month, day
			return [ $dateParts[0], 0, 0 ];
		}
	}

	/**
	 * @param string $fullTextSearchTerm
	 * @param array $appliedFilters
	 * @param array $tableNames
	 * @param array $joinConds
	 * @return string|null
	 */
	public function getTimePeriod( $fullTextSearchTerm, $appliedFilters, $tableNames = [],
			$joinConds = [] ) {
		// If it's not a date/datetime field, return null.
		if ( !$this->fieldDescription->isDateOrDatetime() ) {
			return null;
		}

		$cdb = CargoUtils::getDB();
		$dbType = $cdb->getType();
		if ( $this->fieldDescription->mIsList ) {
			$fieldTableName = $this->tableName . '__' . $this->name;
			$fieldTableAlias = $this->tableAlias . '__' . $this->name;
			$date_field = $cdb->addIdentifierQuotes( $fieldTableAlias ) . '._value';
			$tableNames[$fieldTableAlias] = $fieldTableName;
			$joinConds[$fieldTableAlias] =
				CargoUtils::joinOfMainAndFieldTable( $cdb,
					[ $this->tableAlias => $this->tableName ],
					[ $fieldTableAlias => $fieldTableName ]
				);
		} else {
			$date_field = $cdb->addIdentifierQuotes( $this->tableAlias ) . '.' . $cdb->addIdentifierQuotes( $this->name );
		}
		[ $tableNames, $conds, $joinConds ] = $this->getQueryParts( $fullTextSearchTerm,
			$appliedFilters, $tableNames, $joinConds );
		if ( $dbType == "mysql" ) {
			// Until July 2021, invalid date values were stored in MySQL as 0 instead of null
			$conds[] = "$date_field != 0";
		}
		$res = $cdb->select( $tableNames, [ "MIN($date_field) AS min_date", "MAX($date_field) AS max_date" ], $conds,
			__METHOD__, null, $joinConds );
		$row = $res->fetchRow();
		$minDate = $row['min_date'];
		if ( $minDate === null ) {
			return null;
		}
		[ $minYear, $minMonth, $minDay ] = $this->getDateParts( $minDate );
		$maxDate = $row['max_date'];
		[ $maxYear, $maxMonth, $maxDay ] = $this->getDateParts( $maxDate );
		$yearDifference = $maxYear - $minYear;
		$monthDifference = ( 12 * $yearDifference ) + ( $maxMonth - $minMonth );
		if ( $yearDifference > 200 ) {
			return 'century';
		} elseif ( $yearDifference > 30 ) {
			return 'decade';
		} elseif ( $yearDifference > 2 ) {
			return 'year';
		} elseif ( $monthDifference > 1 ) {
			return 'month';
		} else {
			return 'day';
		}
	}

	/**
	 * @param string $fullTextSearchTerm
	 * @param array $appliedFilters
	 * @param array $tableNames
	 * @param array $joinConds
	 * @return array
	 */
	public function getQueryParts( $fullTextSearchTerm, $appliedFilters, $tableNames = [],
			$joinConds = [] ) {
		$cdb = CargoUtils::getDB();

		if ( !$tableNames ) {
			$tableNames = [ $this->tableName => $this->tableAlias ];
		}
		$conds = [];

		if ( $fullTextSearchTerm != null ) {
			[ $curTableNames, $curConds, $curJoinConds ] =
				CargoDrilldownPage::getFullTextSearchQueryParts( $fullTextSearchTerm,
					$this->tableName, $this->tableAlias, $this->searchablePages,
					$this->searchableFiles );
			$conds = array_merge( $conds, $curConds );
			foreach ( $curJoinConds as $tableAlias => $curJoinCond ) {
				if ( !array_key_exists( $tableAlias, $joinConds ) ) {
					$tableName = $curTableNames[$tableAlias];
					$joinConds = array_merge( $joinConds, [ $tableAlias => $curJoinCond ] );
					$tableNames[$tableAlias] = $tableName;
				}
			}
		}

		foreach ( $appliedFilters as $af ) {
			$conds[] = $af->checkSQL();
			$fieldTableName = $af->filter->tableName;
			$fieldTableAlias = CargoUtils::makeDifferentAlias( $fieldTableName );
			$columnName = $af->filter->name;
			if ( $af->filter->fieldDescription->mIsList ) {
				$fieldTableName = $af->filter->tableName . '__' . $af->filter->name;
				$fieldTableAlias = $af->filter->tableAlias . '__' . $af->filter->name;
				if ( !array_key_exists( $fieldTableAlias, $joinConds ) ) {
					$tableNames[$fieldTableAlias] = $fieldTableName;
					$joinConds[$fieldTableAlias] =
						CargoUtils::joinOfMainAndFieldTable( $cdb,
							[ $af->filter->tableAlias => $af->filter->tableName ],
							[ $fieldTableAlias => $fieldTableName ] );
				}
				$columnName = '_value';
			}
			if ( $af->filter->fieldDescription->mIsHierarchy ) {
				$hierarchyTableName = $af->filter->tableName . '__' . $af->filter->name . '__hierarchy';
				$hierarchyTableAlias = $af->filter->tableAlias . '__' . $af->filter->name . '__hierarchy';
				if ( !array_key_exists( $hierarchyTableAlias, $joinConds ) ) {
					$tableNames[$hierarchyTableAlias] = $hierarchyTableName;
					$joinConds[$hierarchyTableAlias] =
						CargoUtils::joinOfSingleFieldAndHierarchyTable( $cdb,
							[ $fieldTableAlias => $fieldTableName ], $columnName, [
								$hierarchyTableAlias => $hierarchyTableName,
							] );
				}
			}
		}
		return [ $tableNames, $conds, $joinConds ];
	}

	/**
	 * Gets an array of the possible time period values (e.g., years,
	 * months) for this filter, and, for each one,
	 * the number of pages that match that time period.
	 *
	 * @param string $fullTextSearchTerm
	 * @param array $appliedFilters
	 * @param array|null $mainTableAlias
	 * @param array $tableNames
	 * @param array $joinConds
	 * @return array
	 */
	public function getTimePeriodValues( $fullTextSearchTerm, $appliedFilters, $mainTableAlias = null,
			$tableNames = [], $joinConds = [] ) {
		$cdb = CargoUtils::getDB();

		$possible_dates = [];
		if ( $this->fieldDescription->mIsList ) {
			$fieldTableName = $this->tableName . '__' . $this->name;
			$fieldTableAlias = $this->tableAlias . '__' . $this->name;
			$dateField = $cdb->addIdentifierQuotes( $fieldTableAlias ) . '._value';
		} else {
			$dateField = $cdb->addIdentifierQuotes( $this->tableAlias ) . '.' . $cdb->addIdentifierQuotes( $this->name );
		}
		[ $yearValue, $monthValue, $dayValue ] = CargoUtils::getDateFunctions( $dateField );
		$timePeriod = $this->getTimePeriod( $fullTextSearchTerm, $appliedFilters, $tableNames,
			$joinConds );

		$fields = [];
		$fields['year_field'] = $yearValue;
		if ( $timePeriod == 'month' || $timePeriod == 'day' ) {
			$fields['month_field'] = $monthValue;
		}
		if ( $timePeriod == 'day' ) {
			$fields['day_of_month_field'] = $dayValue;
		}

		[ $tableNames, $conds, $joinConds ] = $this->getQueryParts( $fullTextSearchTerm,
			$appliedFilters, $tableNames, $joinConds );
		if ( $this->fieldDescription->mIsList ) {
			$tableNames[$fieldTableAlias] = $fieldTableName;
			$joinConds[$fieldTableAlias] =
				CargoUtils::joinOfMainAndFieldTable( $cdb,
					[ $this->tableAlias => $this->tableName ],
					[ $fieldTableAlias => $fieldTableName ]
				);
		}

		// Don't include imprecise date values in further filtering.
		if ( $timePeriod == 'month' || $timePeriod == 'day' ) {
			$precisionField = $cdb->addIdentifierQuotes( $this->tableAlias ) . '.' .
				$cdb->addIdentifierQuotes( $this->name . '__precision' );
			if ( $timePeriod == 'month' ) {
				$conds[] = $precisionField . ' <= ' . CargoStore::MONTH_ONLY;
			} elseif ( $timePeriod == 'day' ) {
				$conds[] = $precisionField . ' <= ' . CargoStore::DATE_ONLY;
			}
		}

		$selectOptions = [ 'GROUP BY' => array_values( $fields ), 'ORDER BY' => array_values( $fields ) ];
		$pageIDField = $cdb->addIdentifierQuotes( $mainTableAlias ) . '.' . $cdb->addIdentifierQuotes( '_pageID' );
		$fields['total'] = "COUNT(DISTINCT $pageIDField)";

		$res = $cdb->select(
			$tableNames,
			$fields,
			$conds,
			__METHOD__,
			$selectOptions,
			$joinConds
		);

		foreach ( $res as $row ) {
			if ( empty( current( (array)$row ) ) ) {
				$possible_dates['_none'] = $row->total;
			} elseif ( $timePeriod == 'day' ) {
				$month_string = CargoDrilldownUtils::monthToString( $row->month_field, $this->lang );
				$date_string = $month_string . ' ' . $row->day_of_month_field . ', ' . $row->year_field;
				$possible_dates[$date_string] = $row->total;
			} elseif ( $timePeriod == 'month' ) {
				$month_string = CargoDrilldownUtils::monthToString( $row->month_field, $this->lang );
				$date_string = $month_string . ' ' . $row->year_field;
				$possible_dates[$date_string] = $row->total;
			} elseif ( $timePeriod == 'year' ) {
				$date_string = $row->year_field;
				$possible_dates[$date_string] = $row->total;
			} elseif ( $timePeriod == 'decade' ) {
				// Unfortunately, there's no SQL DECADE()
				// function - so we have to take these values,
				// which are grouped into year "buckets", and
				// re-group them into decade buckets.
				$year_string = $row->year_field;
				$start_of_decade = $year_string - ( $year_string % 10 );
				$end_of_decade = $start_of_decade + 9;
				$decade_string = $start_of_decade . ' - ' . $end_of_decade;
				if ( !array_key_exists( $decade_string, $possible_dates ) ) {
					$possible_dates[$decade_string] = $row->total;
				} else {
					$possible_dates[$decade_string] += $row->total;
				}
			} else { // if ( $timePeriod == 'century' ) {
				// Same as with 'decade'.
				$year_string = $row->year_field;
				$start_of_century = $year_string - ( $year_string % 100 );
				$end_of_century = $start_of_century + 99;
				$century_string = $start_of_century . ' - ' . $end_of_century;
				if ( !array_key_exists( $century_string, $possible_dates ) ) {
					$possible_dates[$century_string] = $row->total;
				} else {
					$possible_dates[$century_string] += $row->total;
				}
			}
		}
		return $possible_dates;
	}

	/**
	 * Gets an array of all values that this field has, and, for each
	 * one, the number of pages that match that value.
	 *
	 * @param string $fullTextSearchTerm
	 * @param array $appliedFilters
	 * @param bool $isApplied
	 * @param string|null $mainTableAlias
	 * @param array $tableNames
	 * @param array $join_conds
	 * @return array
	 */
	public function getAllValues( $fullTextSearchTerm, $appliedFilters, $isApplied = false,
			$mainTableAlias = null, $tableNames = [], $join_conds = [] ) {
		$cdb = CargoUtils::getDB();

		[ $tableNames, $conds, $joinConds ] = $this->getQueryParts( $fullTextSearchTerm,
			$appliedFilters, $tableNames, $join_conds );
		if ( $this->fieldDescription->mIsList ) {
			$fieldTableName = $this->tableName . '__' . $this->name;
			$fieldTableAlias = $this->tableAlias . '__' . $this->name;
			if ( !array_key_exists( $fieldTableAlias, $joinConds ) ) {
				if ( !$isApplied ) {
					$tableNames[$fieldTableAlias] = $fieldTableName;
				}
				$joinConds[$fieldTableAlias] =
					CargoUtils::joinOfMainAndFieldTable( $cdb,
						[ $this->tableAlias => $this->tableName ], [
							$fieldTableAlias => $fieldTableName,
						] );
			}
			$fieldName =
				CargoUtils::escapedFieldName( $cdb, [ $fieldTableAlias => $fieldTableName ],
					'_value' );
		} else {
			$fieldName =
				CargoUtils::escapedFieldName( $cdb, [ $this->tableAlias => $this->tableName ],
					$this->name );
		}
		if ( $isApplied ) {
			$conds = null;
		}
		$pageIDField = $cdb->addIdentifierQuotes( $mainTableAlias ) . '.' . $cdb->addIdentifierQuotes( '_pageID' );
		$countClause = "COUNT(DISTINCT $pageIDField) AS total";
		$res = $cdb->select( $tableNames, [ "$fieldName AS value", $countClause ], $conds, __METHOD__,
			[ 'GROUP BY' => $fieldName ], $joinConds );
		$possible_values = [];
		foreach ( $res as $row ) {
			$value_string = $row->value;
			if ( $value_string == '' ) {
				// Null and empty string values are grouped
				// separately, but both count as "none".
				$possible_values['_none'] = ( $possible_values['_none'] ?? 0 ) + $row->total;
				continue;
			}
			$possible_values[$value_string] = $row->total;
		}

		return $possible_values;
	}
}
