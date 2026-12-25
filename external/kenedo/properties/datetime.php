<?php 
defined('CB_VALID_ENTRY') or die(); 

class KenedoPropertyDatetime extends KenedoProperty {

	// Uses a native <input type="date"> (Slice 5) - no JS widget needed, so no getJsInitCalls*.

	/**
	 * The form's date input carries the day only (tmpl/datetime.php). Sent back unchanged, that day
	 * replaced the stored time with midnight: every save of an order or quote moved its "Created" to
	 * 00:00, which dropped it from "Latest quotes and orders" and reordered every list sorted by date.
	 * A posted day that is the stored value's day keeps the stored value, time included; another day
	 * is a change and is taken as posted.
	 *
	 * @param object $data
	 */
	function getDataFromRequest( &$data ) {

		parent::getDataFromRequest($data);

		$posted = $data->{$this->propertyName};

		if (!is_string($posted) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $posted) || $this->getStorageKind() !== 'column' || !$this->model) {
			return;
		}

		$key = $this->model->getTableKey();
		$id = $key ? KRequest::getInt($key, 0) : 0;

		if (!$id) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `".$this->propertyName."` FROM `".$this->model->getTableName()."` WHERE `".$key."` = :id", array('id' => $id));
		$stored = (string) $db->loadResult();

		if (strlen($stored) > 10 && strpos($stored, $posted.' ') === 0) {
			$data->{$this->propertyName} = $stored;
		}

	}

	function prepareForStorage( &$data ) {

		if (empty($data->{$this->propertyName})) {
			$data->{$this->propertyName} = NULL;
		}

	}


	/**
	 * In admin listings: a stored time (UTC) in the reader's zone and date format; a plain date as it is -
	 * a day has no zone to convert.
	 * @param object $record
	 * @return string
	 */
	/**
	 * The date as text, escaped (a `listValue` callback still draws its own HTML) - a varchar column read
	 * as a date may hold anything that was written to it.
	 */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	function getOutputValueFromRecordData($record) {

		// `listValue` (a callable) draws the list cell itself, as for a join or a dropdown.
		$callback = $this->getPropertyDefinition('listValue');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback, $record);
		}

		$value = (string) $record->{$this->propertyName};
		if ($value === '' || strpos($value, '0000-00-00') === 0) {
			return '';
		}
		if (strlen($value) <= 10) {
			return $value;
		}
		return KenedoTimeHelper::getFormatted($value);
	}

	/**
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'datetime';
	}

	/**
	 * Stored as NULL when never set, rather than as a zero date.
	 * @return bool
	 */
	public function getDefaultNullable() {
		return true;
	}

}
