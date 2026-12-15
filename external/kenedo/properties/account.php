<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyAccount - ONE user account of the site, picked with a search over all of them (the
 * remote Tom Select of the account lists, adminpicker&task=accounts). For a setting that names one
 * person: the recommendations' supervisor, who reviews what goes to the software vendor.
 *
 * The value lives where the definition's 'loadValue' / 'storeValue' put it (a settings store); this
 * class only renders the picker and reads the request: '' or 0 is "nobody" and stored as '0'.
 *
 * Settings:
 *   'defaultlabel' => '…'   what "nobody" says
 *   'backOfficeHint' => true  the person works in the back office: the picker offers its users
 *                             (ConfigboxBackOfficeAccounts), and an account that cannot open it is marked
 */
class KenedoPropertyAccount extends KenedoProperty {

	/**
	 * @param int  $userId
	 * @param bool $worksInBackOffice
	 * @return object|null
	 */
	public static function getPickedAccount($userId, $worksInBackOffice) {
		return $worksInBackOffice ? ConfigboxBackOfficeAccounts::getAccount($userId) : ConfigboxApprovalRecipients::getAccount($userId);
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => array('number', 'string'),
			'description' => 'A platform user id - any account of the site; 0 or empty for nobody.',
		);
	}

	/**
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		$value = KRequest::getVar($this->propertyName, NULL);

		if ($value === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = (is_numeric($value) && (int) $value > 0) ? (string) (int) $value : '0';
	}

	/**
	 * @param object $data
	 * @return bool
	 * @throws KenedoValidationException for an account that does not exist or is blocked
	 */
	function check($data) {

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if ($value === NULL || (int) $value === 0) {
			return true;
		}

		$account = self::getPickedAccount((int) $value, (bool) $this->getPropertyDefinition('backOfficeHint'));

		if (!$account || $account->blocked) {
			throw KenedoValidationException::forProperty($this, KText::_('ACCOUNT_PICK_UNKNOWN', 'That account does not exist or is blocked. Pick another one.'));
		}

		return true;
	}

}
