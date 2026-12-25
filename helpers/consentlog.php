<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxConsentLog - the proof of a customer's newsletter consent (GDPR Art. 7(1): the store must be able to show
 * that the person consented). Each change of the customer field "Newsletter" - 0 to 1 or 1 to 0 - is a row in
 * #__configbox_consent_log: when, from which form (checkout, quotation, saveorder, profile, ...; 'backoffice' for the
 * back office, 'api' without a form) and the exact words the form showed, in the language it showed them.
 *
 * ConfigboxModelCustomers::store() calls noteChange(). The opt-in is never ticked in advance (the setting that did it
 * is gone, migration 3.8.400). CBX sends no newsletters itself.
 *
 * Event (KenedoObserver): onConfigboxConsentChanged ($row) after a change is recorded - a store's newsletter tool
 * can listen to it.
 */
class ConfigboxConsentLog {

	const KIND_NEWSLETTER = 'newsletter';

	/**
	 * @return string The words the forms show with the newsletter choice
	 */
	public static function getNewsletterWording() {
		return KText::_('Newsletter');
	}

	/**
	 * @param int $customerId
	 * @return string|null The customer's newsletter value as stored now, null for a new customer
	 */
	public static function getStoredNewsletter($customerId) {
		if (!$customerId) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `newsletter` FROM `#__configbox_users` WHERE `id` = :id", array('id' => (int) $customerId));
		$value = $db->loadResult();
		return ($value === null) ? null : (string) (int) $value;
	}

	/**
	 * Records the change of a customer's newsletter consent, if it changed. A new customer who did not opt in is no
	 * change.
	 *
	 * @param int         $customerId
	 * @param string|null $before As getStoredNewsletter() answered before storing
	 * @param string|null $after  The value stored
	 * @param string      $source The form, 'backoffice' or 'api' ('' finds it out)
	 * @return bool Whether a row was written
	 */
	public static function noteNewsletterChange($customerId, $before, $after, $source = '') {

		$after = ((string) $after === '1') ? '1' : '0';
		$before = ($before === null) ? '0' : (((string) $before === '1') ? '1' : '0');

		if (!$customerId || $before === $after) {
			return false;
		}

		$row = new stdClass();
		$row->customer_id = (int) $customerId;
		$row->consent_kind = self::KIND_NEWSLETTER;
		$row->value = (int) $after;
		$row->changed_at = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
		$row->source = ($source !== '') ? $source : self::getSource();
		$row->wording = self::getNewsletterWording();
		$row->language_tag = KText::getLanguageTag();

		KenedoPlatform::getDb()->insertObject('#__configbox_consent_log', $row, 'id');

		KenedoObserver::triggerEvent('onConfigboxConsentChanged', array($row));

		return true;
	}

	/**
	 * @return string Where the change came from: the form's type, the back office, or the API
	 */
	protected static function getSource() {
		$formType = preg_replace('/[^a-z0-9_]/', '', strtolower((string) KRequest::getString('form_type', '')));
		if ($formType !== '') {
			return $formType;
		}
		return KenedoPlatform::p()->isAdminArea() ? 'backoffice' : 'api';
	}

	/**
	 * @param int $customerId
	 * @return object[] The customer's consent changes, newest first
	 */
	public static function getForCustomer($customerId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_consent_log` WHERE `customer_id` = :id ORDER BY `id` DESC", array('id' => (int) $customerId));
		return (array) $db->loadObjectList();
	}

}
