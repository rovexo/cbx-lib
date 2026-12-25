<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A set of API token scopes, stored as the comma-separated list #__configbox_api_tokens.scopes holds
 * ('read,write'). Renders one checkbox per scope from ConfigboxApiTokenHelper::getKnownScopes(), so
 * a scope added there appears in the form without touching this type.
 *
 * Validation REFUSES an unknown scope rather than dropping it - same policy as
 * ConfigboxApiTokenHelper::normaliseScopes(), and for the same reason: a silently dropped scope
 * surfaces later as a confusing 403, far from the typo that caused it.
 */
class KenedoPropertyApitokenscopes extends KenedoProperty {

	/**
	 * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
	 *
	 * @return string
	 */
	public function getRequestMarkerName() {
		return $this->propertyName.'_submitted';
	}

	/**
	 * Checkboxes send nothing at all when none are ticked, which is indistinguishable from the field
	 * not being in the request - and absent must mean "unchanged" so seeding from the stored record
	 * works. The template posts this marker alongside the checkboxes; marker without values is a
	 * deliberate empty set (which validation then refuses on a required field).
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		$raw = KRequest::getVar($this->propertyName, NULL);

		if ($raw === NULL) {
			$markerSent = (KRequest::getVar($this->getRequestMarkerName(), NULL) !== NULL);
			$data->{$this->propertyName} = ($markerSent) ? '' : NULL;
			return;
		}

		// Checkboxes post an array; a seeded/API value arrives as the stored comma string.
		$values = is_array($raw) ? KRequest::getArray($this->propertyName) : explode(',', KRequest::getString($this->propertyName, ''));

		$clean = array();

		foreach ($values as $value) {
			$value = trim((string) $value);
			if ($value !== '' && !in_array($value, $clean, true)) {
				$clean[] = $value;
			}
		}

		$data->{$this->propertyName} = implode(',', $clean);

	}

	/**
	 * Enforce `required` (via the base) and membership in the known-scope set.
	 *
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException if a scope is not a known one
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';

		if ($value === '') {
			return true;
		}

		$known = ConfigboxApiTokenHelper::getKnownScopes();

		foreach (explode(',', $value) as $scope) {
			if (!in_array(trim($scope), $known, true)) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('Unknown scope "%s". Known scopes are: %s.', trim($scope), implode(', ', $known)));
			}
		}

		return true;

	}

	/**
	 * Dropdown filter options: one entry per known scope. A token carries a SET of scopes, so the
	 * filter means "tokens that HAVE this scope", not "tokens whose scopes equal this".
	 * @return string[]
	 */
	protected function getPossibleFilterValues() {

		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		foreach (ConfigboxApiTokenHelper::getKnownScopes() as $scope) {
			$options[$scope] = $scope;
		}

		return $options;

	}

	/**
	 * Exact set membership via FIND_IN_SET, never the base LIKE '%value%' — a substring match would
	 * make a hypothetical scope like `read-orders` answer the `read` filter.
	 *
	 * @param array $filters
	 * @return string[]
	 */
	public function getWheres($filters) {

		$db = KenedoPlatform::getDb();
		$wheres = array();

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			$colRef = '`'.$this->getTableAlias().'`.`'.$this->getTableColumnName().'`';

			$values = is_array($value) ? $value : array($value);

			$finds = array();
			foreach ($values as $val) {
				$finds[] = "FIND_IN_SET('".$db->getEscaped($val)."', ".$colRef.")";
			}

			if ($finds) {
				$wheres[] = '('.implode(' OR ', $finds).')';
			}

		}

		return $wheres;

	}

	/** The stored scopes, as a list: escaped text. */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	function getOutputValueFromRecordData($record) {

		$value = isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';

		return implode(', ', array_filter(array_map('trim', explode(',', $value))));

	}

	/**
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(255)';
	}

}
