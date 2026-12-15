<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyCountryselect extends KenedoProperty {

	/**
	 * Joins that come in with 0 are regarded as NULL (and will be stored in the DB as such)
	 * @param $data
	 */
	function getDataFromRequest( &$data ) {

		$requestVar = KRequest::getInt($this->propertyName, NULL);

		if (empty($requestVar)) {
			$data->{$this->propertyName} = NULL;
		}
		else {
			$data->{$this->propertyName} = $requestVar;
		}

	}

	/**
	 * A country reference is nullable unless declared otherwise: "no selection" comes in as 0 and
	 * is stored as NULL (see getDataFromRequest()), and the columns carry real FK constraints that
	 * refuse a 0.
	 *
	 * @return bool
	 */
	public function getDefaultNullable() {
		return true;
	}

	/**
	 * Stores the picked record's integer id, not its label - like its sibling stateselect, and for
	 * the same reason: every country_id column in the schema is `int unsigned`. Without this the
	 * base default (varchar(255)) was declared, so the artifacts described the column wrongly and
	 * castRecordValues() left the id a string while every other reference arrived as an int.
	 *
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'int unsigned';
	}

}