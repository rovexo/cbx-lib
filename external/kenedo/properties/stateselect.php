<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyStateselect extends KenedoProperty {

	protected $countryFieldName;

	/**
	 * Joins that come in with 0 are regarded as NULL (and will be stored in the DB as such)
	 *
	 * READ AS AN INT, exactly like countryselect. The string form compared only against '0', so an
	 * empty submission - which is what the picker posts when the chosen country has no states -
	 * survived as '' and went on to be written into an `int unsigned` column.
	 *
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
	 * A state reference is nullable unless declared otherwise: "no selection" comes in as 0 or empty
	 * and is stored as NULL (see getDataFromRequest()), and most state_id columns carry real FK
	 * constraints that refuse a 0.
	 *
	 * DECLARED HERE, NOT PER DEFINITION. Without it the property was declared NOT NULL, so the
	 * NOT-NULL coercion in KenedoModel::store() turned "no state" into 0 on the way to the database:
	 * a 500 on the FK-bearing shopdata table, and a silent bogus 0 on the users table, which has no
	 * FK to catch it. Its sibling countryselect always declared this.
	 *
	 * @return bool
	 */
	public function getDefaultNullable() {
		return true;
	}

	/**
	 * Stores the picked record's integer id, not its label.
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'int unsigned';
	}

}
