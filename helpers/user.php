<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxUserHelper {

	/** @deprecated since 3.8.385 - the VAT ID check asks VIES's REST API (ConfigboxVatIdProviderVies::PRODUCTION_URL) */
	const viesWsdl = 'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl';
	static $error;

	/** @var bool Whether registerPlatformUser() puts a new account into its website group (off for a sales partner applicant) */
	public static $assignGroupsOnCreation = true;
	static $errors = array();
	static $userFields;
	static $memoizedPlatformGroupIds;
	static $salutations;
	static protected $userExistsCheckDone = false;

	/**
	 * @var ConfigboxUserData[]
	 */
	static $orderAddresses;

	/**
	 * @var ConfigboxUserData[]
	 */
	static $users;

	/**
	 * @return int (0 if there is no user yet)
	 */
	static function getUserId() {

		$userId = KSession::get('user_id', 0, 'com_configbox');

		// First call in runtime we check if the user wasn't actually deleted (e.g. by the cleanup script)
		// Think the possibility that session data is still around while the user record was cleaned up (or simply deleted in the meantime)
		if ($userId && self::$userExistsCheckDone == false) {
			self::$userExistsCheckDone = true;
			$query = "SELECT `id` FROM `#__configbox_users` WHERE `id` = ".intval($userId);
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			$exists = $db->loadResult();
			if (!$exists) {
				KSession::delete('user_id', 'com_configbox');
				return 0;
			}
		}
		return KSession::get('user_id', 0, 'com_configbox');
	}

	/**
	 * @param int $id
	 */
	static function setUserId($id) {
		KSession::set('user_id', intval($id), 'com_configbox');
	}

	/**
	 * Takes a copy of the acting user, so it can be put back with restoreUserIdSnapshot() later.
	 *
	 * Distinguishes "no acting user is set" (NULL) from "the acting user is 0", which setUserId(0)
	 * would leave behind — that is why this returns NULL rather than falling back to 0, and why it
	 * reads the session directly instead of going through getUserId(). getUserId() is not a pure read:
	 * on its first call it verifies the user still exists and DELETES the session key if not, which is
	 * exactly what a snapshot must not do.
	 *
	 * As with KRequest::getSnapshot(), a normal web request has nothing to restore. This is for the
	 * callers that run SEVERAL tasks in ONE process — without it, the first task that runs as a given
	 * user silently makes every later task in that process run as them too, because the acting user
	 * lives in the session and setUserId() is never reverted.
	 *
	 * @return int|null The acting user id, or NULL when none is set.
	 * @see ConfigboxUserHelper::restoreUserIdSnapshot()
	 */
	static function getUserIdSnapshot() {

		$userId = KSession::get('user_id', NULL, 'com_configbox');

		return ($userId === NULL) ? NULL : intval($userId);

	}

	/**
	 * Puts back an acting user taken with getUserIdSnapshot().
	 *
	 * @param int|null $snapshot The value getUserIdSnapshot() returned. NULL removes the session key,
	 *                           restoring "no acting user is set".
	 * @return void
	 * @see ConfigboxUserHelper::getUserIdSnapshot()
	 */
	static function restoreUserIdSnapshot($snapshot) {

		if ($snapshot === NULL) {
			KSession::delete('user_id', 'com_configbox');
		}
		else {
			KSession::set('user_id', intval($snapshot), 'com_configbox');
		}

	}

	/**
	 * @param string $name ID/name of the dropdown
	 * @param int|null $selected ID of selected salutation (NULL if there is none - then "Please choose" is)
	 * @param string|string[] CSS classes for the dropdown
	 * @param string[] $attributes More HTML attributes of the select (autocomplete, aria-*)
	 * @return string
	 */
	static function getSalutationDropdown($name, $selected, $cssClasses, $attributes = array()) {

		$salutations = self::getSalutations();

		// Nobody is addressed as the first entry of the list just because they did not look at the field.
		$options = array('' => KText::_('Please choose'));
		foreach ($salutations as $id=>$item) {
			$options[$id] = $item->title;
		}

		$selectBox = KenedoHtml::getSelectField($name, $options, $selected, NULL, false, $cssClasses, NULL, $attributes);
		return $selectBox;
	}

	/**
	 * @param $salutationId
	 * @return object $salutation Object holding salutation info (see EntitySalutations)
	 */
	static function getSalutation($salutationId) {

		if (!$salutationId) {
			return NULL;
		}

		if (!isset(self::$salutations[KText::getLanguageTag()])) {
			self::getSalutations();
		}

		return self::$salutations[KText::getLanguageTag()][$salutationId];

	}

	/**
	 * The first line of a mail. A person without a salutation is greeted with the name alone: the
	 * salutation's placeholder goes with the space next to it, wherever the language puts it.
	 *
	 * @param string $textKey Key of a text with the placeholders %1$s first name, %2$s last name, %3$s salutation
	 * @param string $firstName
	 * @param string $lastName
	 * @param string $salutation '' for none
	 * @return string Plain text - escape it for HTML
	 */
	static function getGreeting($textKey, $firstName, $lastName, $salutation) {

		$text = KText::_($textKey);

		if (trim((string) $salutation) === '') {
			$text = preg_replace('/%3\$s\s|\s?%3\$s/u', '', $text);
		}

		return sprintf($text, $firstName, $lastName, $salutation);
	}

	/**
	 * @param int $salutationId
	 * @param int $orderId
	 * @return null|object
	 */
	static function getOrderSalutation($salutationId, $orderId) {

		if (!$salutationId || !$orderId) {
			return NULL;
		}

		$query = "SELECT * FROM `#__cbcheckout_order_salutations` WHERE `id` = ".intval($salutationId)." AND `order_id` = ".intval($orderId);
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$salutation = $db->loadObject();
		if (!$salutation) {
			return NULL;
		}
		else {
			$salutation->title = ConfigboxCacheHelper::getOrderTranslation($orderId, 'configbox_strings', 55, $salutationId);
		}

		return $salutation;

	}

	/**
	 * @return object[]
	 */
	static function getSalutations() {

		if (!isset(self::$salutations[KText::getLanguageTag()])) {
			$query = "SELECT * FROM `#__configbox_salutations`";
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$salutations[KText::getLanguageTag()] = $db->loadObjectList('id');
			foreach ( self::$salutations[KText::getLanguageTag()] AS $id=>$salutation) {
				$salutation->title = ConfigboxCacheHelper::getTranslation('#__configbox_strings',55,$id);
			}
		}

		return self::$salutations[KText::getLanguageTag()];

	}

	/**
	 * @param int $customerGroupId
	 * @return int $platformGroupId
	 */
	static function getPlatformGroupId($customerGroupId = NULL) {

		if (!$customerGroupId) {
			$customerGroupId = CbSettings::getInstance()->get('default_customer_group_id');
		}

		if (empty(self::$memoizedPlatformGroupIds[$customerGroupId])) {
			$query = "SELECT `joomla_user_group_id` FROM `#__configbox_groups` WHERE `id` = ".(int)$customerGroupId;
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$memoizedPlatformGroupIds[$customerGroupId] = $db->loadResult();
		}

		return self::$memoizedPlatformGroupIds[$customerGroupId];

	}

	/**
	 * Returns the customer field definition array. Mind that the group id is ignored (definition per group are on ice)
	 * @return array of user fields
	 */
	static function getUserFields() {

		if (!isset(self::$userFields)) {

			$db = KenedoPlatform::getDb();
			$query = 'SELECT * FROM `#__configbox_user_field_definitions`';
			$db->setQuery($query);
			self::$userFields = $db->loadObjectList('field_name');

			$copy = (array)self::$userFields['billing_city'];
			self::$userFields['billing_city_id'] = $copy;
			self::$userFields['billing_city_id']['field_name'] = 'billing_city_id';
			self::$userFields['billing_city_id'] = (object)self::$userFields['billing_city_id'];

			$copy = (array)self::$userFields['shipping_city'];
			self::$userFields['shipping_city_id'] = $copy;
			self::$userFields['shipping_city_id']['field_name'] = 'shipping_city_id';
			self::$userFields['shipping_city_id'] = (object)self::$userFields['shipping_city_id'];
		}
		return self::$userFields;
	}

	/**
	 * @param string $email
	 * @return null|int
	 */
	static function getUserIdByEmail($email) {
		if (trim($email) == '') {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_users` WHERE `is_temporary` = '0' AND `billing_email` = '".$db->getEscaped($email)."'";
		$db->setQuery($query);
		$id = $db->loadResult();
		return ($id) ? intval($id) : NULL;
	}

	/**
	 * @param int $platformUserId
	 * @return int|NULL $userId (or NULL if there is no such user)
	 */
	static function getUserIdByPlatformUserId($platformUserId) {

		if (!$platformUserId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_users` WHERE `platform_user_id` = ".intval($platformUserId)." LIMIT 1";
		$db->setQuery($query);
		$id = $db->loadResult();

		return ($id) ? intval($id) : NULL;

	}

	/**
	 * Resets the memo cache for either one user or all
	 * @param int|null $userId (or NULL to reset the whole memo cache)
	 */
	static function resetUserCache($userId = NULL) {
		if ($userId) {
			if (isset(self::$users[$userId])) {
				unset(self::$users[$userId]);
			}
		}
		else {
			self::$users = array();
		}
	}

	/**
	 * Resets the memo cache for either one order or all
	 * @param int|null $orderId (or NULL to reset the whole memo cache)
	 */
	static function resetOrderAddressCache($orderId = NULL) {
		if ($orderId) {
			if (isset(self::$orderAddresses[$orderId])) {
				unset(self::$orderAddresses[$orderId]);
			}
		}
		else {
			self::$orderAddresses = array();
		}
	}

	/**
	 * Pins a customer form's data (ConfigboxModelCustomers::getDataFromRequest()) to the visitor's own
	 * record: the record id, the host account it is linked to, when it was made and its customer group
	 * are the stored ones, whatever the form posted. For the storefront tasks that save the customer
	 * form (user/store, rfq, saveorder; checkout/storeOrderAddress did it already). Without it a posted
	 * `id` overwrote another customer's record, a posted `platform_user_id` linked the visitor's record
	 * to somebody's host account - which the next sign-in step then signed them in as, with no password -
	 * and a posted `group_id` chose the visitor's own price group.
	 *
	 * @param object $data The form data, changed in place
	 * @return object $data
	 */
	static function pinCustomerDataToCurrentUser($data) {

		$currentUser = self::getUser();

		$data->id = (int) $currentUser->id;
		$data->platform_user_id = (int) $currentUser->platform_user_id;
		$data->created = $currentUser->created;
		$data->group_id = (int) $currentUser->group_id;

		return $data;
	}

	/**
	 * @param int $userId ConfigBox user id (leave empty for the current user)
	 * @param bool $augment Ignored since 3.0 (user data will always be augmented)
	 * @param bool $init If you want an "inited" record if not found (holds all fields and goes through Geo IP)
	 * @return ConfigboxUserData|NULL User data (or NULL if not found and $init is false)
	 */
	static function getUser($userId = NULL, $augment = true, $init = true) {

		if ($userId == NULL) {
			$userId = self::getUserId();
		}

		if (!isset(self::$users[$userId])) {

			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__configbox_users` WHERE `id` = ".intval($userId);
			$db->setQuery($query);
			$user = $db->loadObject();

			if (!$user && $init == false) {
				return NULL;
			}

			if (!$user) {
				$user = self::initUserRecord();
			}

			if ($user) {
				// Somebody who belongs to a company has the COMPANY's customer group. Their own is kept
				// beside it: it counts again the day they leave, and it is what the account's record shows.
				$user->own_group_id = isset($user->group_id) ? $user->group_id : null;

				if (!empty($user->platform_user_id) && empty($user->is_temporary)) {
					$companyGroupId = ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser($user->platform_user_id);
					if ($companyGroupId) {
						$user->group_id = $companyGroupId;
					}
				}

				self::$users[$userId] = $user;
			}

			self::augmentUserRecord(self::$users[$userId]);

		}

		return self::$users[$userId];

	}

	/**
	 * @param int|null $userId (or NULL for current session's user)
	 * @return int
	 */
	static function getGroupId($userId = NULL) {
		$user = self::getUser($userId);
		return $user->group_id;
	}

	/**
	 * @param ConfigboxUserData|ConfigboxDbUserData $orderAddress
	 * @param string $context
	 * @return bool
	 */
	static function orderAddressComplete($orderAddress, $context = 'checkout') {

		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		// validateData() THROWS on refusal since the exceptions conversion - it never returns false
		// anymore. This helper's contract is the yes/no, and an incomplete address is the NORMAL
		// state of every fresh checkout, not an error - so the refusal is the "no" branch. Left
		// unguarded, the first guest reaching checkout got a 500 reading
		// "0 Billing Address is required."
		try {
			$model->addStorePropertyValues($orderAddress);
			$model->validateData($orderAddress, $context);
		}
		catch (KenedoValidationException $e) {
			return false;
		}

		return true;

	}

	/**
	 * Change the customer and platform user password
	 * The method is very complicated given the task. That is because we cannot rely on the platform to provide a
	 * direct way to get a password encrypted. So we need to store the platform user first, then retrieve the password.
	 *
	 * @param int $cbUserId
	 * @param string $newPassword
	 * @return bool $success
	 */
	static function changeUserPassword($cbUserId, $newPassword) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT `platform_user_id` FROM `#__configbox_users` WHERE `id` = ".intval($cbUserId);
		$db->setQuery($query);
		$platformId = $db->loadResult();

		if (!$platformId) {
			KLog::log('Could not change the password for customer with ID "'.$cbUserId.'". The customer account is not connected to a platform account.','error');
			self::$error = KText::_('We could not change your password because of a system error. Please contact us to solve this issue.');
			return false;
		}

		// Keep a copy of the old password for later
		$oldPassword = KenedoPlatform::p()->getUserPasswordEncoded($platformId);

		// Change the platform user password
		$success = KenedoPlatform::p()->changeUserPassword($platformId, $newPassword);

		if ($success == false) {
			self::$error = KText::_('We could not change your password because of a system error. Please contact us to solve this issue.');
			return false;
		}

		// Now get the password
		$password = ConfigboxPasswordSetup::hostSetsPassword() ? '' : KenedoPlatform::p()->getUserPasswordEncoded($platformId);

		// Update the customer password
		$query = "UPDATE `#__configbox_users` SET `password` = '".$db->getEscaped($password)."' WHERE `id` = ".intval($cbUserId);
		$db->setQuery($query);
		$success = $db->query();

		if ($success) {
			// A new password ends a lock after wrong passwords (ConfigboxSignInLockout).
			ConfigboxSignInLockout::clearForPlatformUser($platformId, 'password');
			return true;
		}
		else {
			// Change back the password to avoid out-of-sync issues
			KenedoPlatform::p()->changeUserPassword($platformId, $oldPassword);
			self::$error = KText::_('We could not change your password because of a system error. Please contact us to solve this issue.');
			return false;
		}
	}

	/**
	 * @param int $orderId
	 * @param bool $augment
	 * @param bool $init
	 * @return ConfigboxUserData
	 */
	static function getOrderAddress($orderId, $augment = true, $init = true) {

		if ($orderId === NULL) {
			$return = NULL;
			return $return;
		}

		if (!isset(self::$orderAddresses[$orderId])) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__cbcheckout_order_users` WHERE `order_id` = ".intval($orderId)." LIMIT 1";
			$db->setQuery($query);
			$orderAddress = $db->loadObject();

			if (!$orderAddress && $init == false) {
				$return = NULL;
				return $return;
			}

			if (!$orderAddress && $init == true) {
				$orderAddress = self::initUserRecord();
			}

			self::$orderAddresses[$orderId] = $orderAddress;
		}

		if ($augment) {
			self::augmentUserRecord( self::$orderAddresses[$orderId], $orderId );
		}

		return self::$orderAddresses[$orderId];
	}

	/**
	 * @param int $orderId
	 * @param ConfigboxUserData|ConfigboxDbUserData|null $userData
	 * @param bool $wasUpdated
	 * @return bool
	 */
	static function setOrderAddress($orderId, $userData = NULL, $wasUpdated = true) {

		if ($userData === NULL) {
			$userData = self::getUser();
		}

		/**
		 * @var ConfigboxDbUserData $record
		 */
		$record = new stdClass();

		if ($userData) {

			$record->id 			= $userData->id;

			$record->platform_user_id = $userData->platform_user_id;
			$record->language_tag 	= $userData->language_tag;
			$record->vat_number 			= $userData->vat_number;
			$record->shipping_same_as_billing 	= $userData->shipping_same_as_billing;
			$record->group_id 		= $userData->group_id;
			$record->newsletter 	= $userData->newsletter;

			if (!isset($userData->custom_1)) {
				$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
				KLog::log('Missing custom_1 in user data. This is the backtrace: '.var_export($trace, true), 'warning');
			}

			$record->custom_1 = $userData->custom_1;
			$record->custom_2 = $userData->custom_2;
			$record->custom_3 = $userData->custom_3;
			$record->custom_4 = $userData->custom_4;

			$record->billing_company_name 	= $userData->billing_company_name;
			$record->billing_first_name 		= $userData->billing_first_name;
			$record->billing_last_name 		= $userData->billing_last_name;
			$record->billing_salutation_id 	= $userData->billing_salutation_id;
			$record->billing_address_line_1 		= $userData->billing_address_line_1;
			$record->billing_address_line_2 		= $userData->billing_address_line_2;
			$record->billing_postal_code 		= $userData->billing_postal_code;
			$record->billing_city 			= $userData->billing_city;
			$record->billing_country_id 		= $userData->billing_country_id;
			$record->billing_state_id 			= $userData->billing_state_id;
			$record->billing_county_id		= $userData->billing_county_id;
			$record->billing_city_id			= $userData->billing_city_id;
			$record->billing_email 			= $userData->billing_email;
			$record->billing_phone 			= $userData->billing_phone;


			// Duplicate billing to delivery info if same delivery
			if ($userData->shipping_same_as_billing == 1) {
				$record->shipping_company_name 	= $userData->billing_company_name;
				$record->shipping_first_name 		= $userData->billing_first_name;
				$record->shipping_last_name 		= $userData->billing_last_name;
				$record->shipping_salutation_id 	= $userData->billing_salutation_id;
				$record->shipping_address_line_1 		= $userData->billing_address_line_1;
				$record->shipping_address_line_2 		= $userData->billing_address_line_2;
				$record->shipping_postal_code 		= $userData->billing_postal_code;
				$record->shipping_city 			= $userData->billing_city;
				$record->shipping_country_id 		= $userData->billing_country_id;
				$record->shipping_state_id 			= $userData->billing_state_id;
				$record->shipping_county_id		= $userData->billing_county_id;
				$record->shipping_city_id		= $userData->billing_city_id;
				$record->shipping_email 			= $userData->billing_email;
				$record->shipping_phone 			= $userData->billing_phone;
			}
			else {
				$record->shipping_company_name 	= $userData->shipping_company_name;
				$record->shipping_first_name 		= $userData->shipping_first_name;
				$record->shipping_last_name 		= $userData->shipping_last_name;
				$record->shipping_salutation_id 	= $userData->shipping_salutation_id;
				$record->shipping_address_line_1 		= $userData->shipping_address_line_1;
				$record->shipping_address_line_2 		= $userData->shipping_address_line_2;
				$record->shipping_postal_code 		= $userData->shipping_postal_code;
				$record->shipping_city 			= $userData->shipping_city;
				$record->shipping_country_id 		= $userData->shipping_country_id;
				$record->shipping_state_id 			= $userData->shipping_state_id;
				$record->shipping_county_id		= $userData->shipping_county_id;
				$record->shipping_city_id		= $userData->shipping_city_id;
				$record->shipping_email 			= $userData->shipping_email;
				$record->shipping_phone 			= $userData->shipping_phone;
			}

		}

		// Set the order id for storing in the order_ table
		$record->order_id = $orderId;

		// Set created time in case something went foul
		if (empty($record->created) || $record->created == '0000-00-00 00:00:00') {
			$record->created = KenedoTimeHelper::getNormalizedTime('NOW', 'datetime');
		}

		// Store the copies of location and salutation data
		if ($record->billing_country_id) {
			self::storeOrderCountryData($record->billing_country_id, $record->order_id);
		}
		if ($record->shipping_country_id && $record->shipping_country_id != $record->billing_country_id) {
			self::storeOrderCountryData($record->shipping_country_id, $record->order_id);
		}

		if ($record->billing_state_id) {
			self::storeOrderStateData($record->billing_state_id, $record->order_id);
		}
		if ($record->shipping_state_id && $record->shipping_state_id != $record->billing_state_id) {
			self::storeOrderStateData($record->shipping_state_id, $record->order_id);
		}

		if ($record->billing_county_id) {
			self::storeOrderCountyData($record->billing_county_id, $record->order_id);
		}
		if ($record->shipping_county_id && $record->shipping_county_id != $record->billing_county_id) {
			self::storeOrderCountyData($record->shipping_county_id, $record->order_id);
		}

		if ($record->billing_city_id) {
			self::storeOrderCityData($record->billing_city_id, $record->order_id);
		}
		if ($record->shipping_city_id && $record->shipping_city_id != $record->billing_city_id) {
			self::storeOrderCityData($record->shipping_city_id, $record->order_id);
		}

		if ($record->billing_salutation_id) {
			self::storeOrderSalutationData($record->billing_salutation_id, $record->order_id);
		}
		if ($record->shipping_salutation_id && $record->shipping_salutation_id != $record->billing_salutation_id) {
			self::storeOrderSalutationData($record->shipping_salutation_id, $record->order_id);
		}

		// I've seen multiple order address rows at times, removing them
		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM #__cbcheckout_order_users WHERE `id` != ".intval($record->id)." AND `order_id` = ".intval($orderId);
		$db->setQuery($query);
		$db->query();

		// Store the record
		$baseDataStored = $db->insertObject('#__cbcheckout_order_users', $record, 'id');

		// Bounce on failure
		if ($baseDataStored == false) {
			$internalMessage = 'Could not set order user record. SQL error is "'.$db->getErrorMsg().'". Record is '.var_export($record,true);
			KLog::log($internalMessage, 'error', KText::_('A system error occured during storing your order\'s address information'));
			return false;
		}

		if ($baseDataStored) {

			if (KRequest::getVar('comment',NULL) !== NULL) {
				$comment = KRequest::getString('comment');
				$db = KenedoPlatform::getDb();
				$query = "UPDATE `#__cbcheckout_order_records` SET `comment` = '".$db->getEscaped($comment)."' WHERE `id` = ".(int)$orderId;
				$db->setQuery($query);
				$db->query();
			}

			// The order's VAT treatment follows its address (domestic, intra-EU, export ...)
			ConfigboxTaxTreatment::recordForOrder($orderId, $record);

			// Augment and cache the order record

			self::$orderAddresses[$orderId] = $record;

			if ($wasUpdated) {
				self::augmentUserRecord($record, $orderId);
				KenedoObserver::triggerEvent( 'onConfigBoxUpdateOrderAddress' , array(self::$orderAddresses[$orderId], $orderId) );
			}


		}

		return $baseDataStored;

	}


	static function storeOrderCountryData($countryId, $orderId) {
		$data = ConfigboxCountryHelper::getCountry($countryId);
		if (!$data) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$record = clone $data;
		$record->order_id = $orderId;
		unset($record->custom_translatable_1, $record->custom_translatable_2);
		$success = $db->insertObject('#__cbcheckout_order_countries', $record);

		if ($success) {
			ConfigboxCacheHelper::copyTranslationToOrder($orderId, '#__configbox_strings', 42, $countryId);
			ConfigboxCacheHelper::copyTranslationToOrder($orderId, '#__configbox_strings', 43, $countryId);
		}

		return $success;

	}

	static function storeOrderStateData($stateId, $orderId) {
		$data = ConfigboxCountryHelper::getState($stateId);
		if (!$data) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$record = clone $data;
		$record->order_id = $orderId;
		$success = $db->insertObject('#__cbcheckout_order_states', $record);

		return $success;

	}

	static function storeOrderCountyData($countyId, $orderId) {
		$data = ConfigboxCountryHelper::getCounty($countyId);
		if (!$data) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$record = clone $data;
		$record->order_id = $orderId;
		$success = $db->insertObject('#__cbcheckout_order_counties', $record);

		return $success;

	}

	static function storeOrderCityData($cityId, $orderId) {
		$data = ConfigboxCountryHelper::getCity($cityId);
		if (!$data) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$record = clone $data;
		$record->order_id = $orderId;
		$success = $db->insertObject('#__cbcheckout_order_cities', $record);

		return $success;

	}

	static function storeOrderSalutationData($salutationId, $orderId) {
		$data = self::getSalutation($salutationId);
		if (!$data) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$record = clone $data;
		$record->order_id = $orderId;
		unset($record->title);
		$success = $db->insertObject('#__cbcheckout_order_salutations', $record);

		if ($success) {
			ConfigboxCacheHelper::copyTranslationToOrder($orderId, '#__configbox_strings', 55, $salutationId);
		}

		return $success;

	}

	/**
	 * @param int $groupId
	 * @return ConfigboxGroupData|null Group data or NULL if group doesn't exist
	 */
	static function getGroupData($groupId) {
		return ConfigboxCacheHelper::getGroupData($groupId);
	}

	/**
	 * Adds country, state, county, city, gender and salutation info (as shipping_ and billing_ keys) to the bare user record.
	 * BE AWARE: Alters the provided $user parameter var, does not return it
	 * Augments user records as well as order address (use $orderId param)
	 *
	 * @param ConfigboxDbUserData|ConfigboxUserData $user Bare user record (augmenting twice is fine), comes in referenced
	 * @param int $orderId Order ID, when provided, data is taken from the order_ tables instead
	 *
	 * @return bool false bare record isn't provided, true otherwise
	 */
	static function augmentUserRecord(&$user, $orderId = NULL) {

		if (!$user) {
			return false;
		}

		// Name of the customer's preferred language
		$user->language_name = '';

		if ($user->language_tag) {
			$language = KenedoLanguageHelper::getLanguageByTag($user->language_tag);
			if ($language) {
				$user->language_name = $language->label;
			}
		}

		// Country data for delivery
		$user->shipping_country_2_code = '';
		$user->shipping_country_3_code = '';
		$user->shipping_country_name   = '';

		if ($user->shipping_country_id) {

			if ($orderId) {
				$country = ConfigboxCountryHelper::getOrderCountry($user->shipping_country_id, $orderId);
			}
			else {
				$country = ConfigboxCountryHelper::getCountry($user->shipping_country_id);
			}

			if ($country) {
				$user->shipping_country_2_code 	= $country->country_2_code;
				$user->shipping_country_3_code 	= $country->country_3_code;
				$user->shipping_country_name  	= $country->country_name;
			}

		}

		// Country data for billing
		$user->billing_country_2_code 	= '';
		$user->billing_country_3_code 	= '';
		$user->billing_country_name   	= '';

		if ($user->billing_country_id) {

			if ($orderId) {
				$country = ConfigboxCountryHelper::getOrderCountry($user->billing_country_id, $orderId);
			}
			else {
				$country = ConfigboxCountryHelper::getCountry($user->billing_country_id);
			}

			if ($country) {
				$user->billing_country_2_code 	= $country->country_2_code;
				$user->billing_country_3_code 	= $country->country_3_code;
				$user->billing_country_name   	= $country->country_name;
			}

		}

		// State data for delivery
		$user->shipping_state_code = '';
		$user->shipping_state_fips = '';
		$user->shipping_state_name = '';

		if ($user->shipping_state_id) {

			if ($orderId) {
				$state = ConfigboxCountryHelper::getOrderState($user->shipping_state_id, $orderId);
				if (!$state) {
					$state = ConfigboxCountryHelper::getState($user->shipping_state_id);
				}
			}
			else {
				$state = ConfigboxCountryHelper::getState($user->shipping_state_id);
			}

			if ($state) {
				$user->shipping_state_code = $state->iso_code;
				$user->shipping_state_fips = $state->fips_number;
				$user->shipping_state_name = $state->name;
			}
			else {
				KLog::log('State data not found for delivery state ID "'.$user->shipping_state_id.'". var_export on state ID gives us '.var_export($user->shipping_state_id).'. Whole user data is '.var_export($user, true), 'error');
			}

		}


		// State data for billing
		$user->billing_state_code = '';
		$user->billing_state_fips = '';
		$user->billing_state_name = '';

		if ($user->billing_state_id) {

			if ($orderId) {
				$state = ConfigboxCountryHelper::getOrderState($user->billing_state_id, $orderId);
				if (!$state) {
					$state = ConfigboxCountryHelper::getState($user->billing_state_id);
				}
			}
			else {
				$state = ConfigboxCountryHelper::getState($user->billing_state_id);
			}

			if ($state) {
				$user->billing_state_code = $state->iso_code;
				$user->billing_state_fips = $state->fips_number;
				$user->billing_state_name = $state->name;
			}
			else {
				KLog::log('State data not found for billing state ID "'.$user->billing_state_id.'". var_export on state ID gives us '.var_export($user->billing_state_id).'. Whole user data is '.var_export($user, true), 'error');
			}

		}

		// County data for delivery
		if ($user->shipping_county_id) {
			if ($orderId) {
				$county = ConfigboxCountryHelper::getOrderCounty($user->shipping_county_id, $orderId);
			}
			else {
				$county = ConfigboxCountryHelper::getCounty($user->shipping_county_id);
			}

			$user->shipping_county = $county->county_name;
		}
		else {
			$user->shipping_county = '';
		}

		// County data for billing
		if ($user->billing_county_id) {

			if ($orderId) {
				$county = ConfigboxCountryHelper::getOrderCounty($user->billing_county_id, $orderId);
			}
			else {
				$county = ConfigboxCountryHelper::getCounty($user->billing_county_id);
			}

			$user->billing_county = $county->county_name;
		}
		else {
			$user->billing_county = '';
		}

		// City data for delivery
		if ($user->shipping_city_id) {
			if ($orderId) {
				$city = ConfigboxCountryHelper::getOrderCity($user->shipping_city_id, $orderId);
			}
			else {
				$city = ConfigboxCountryHelper::getCity($user->shipping_city_id);
			}

			$user->shipping_city = $city->city_name;
		}

		// City data for billing
		if ($user->billing_city_id) {
			if ($orderId) {
				$city = ConfigboxCountryHelper::getOrderCity($user->billing_city_id, $orderId);
			}
			else {
				$city = ConfigboxCountryHelper::getCity($user->billing_city_id);
			}

			$user->billing_city = $city->city_name;
		}

		// Salutation data for delivery
		if ($user->shipping_salutation_id) {

			if ($orderId) {
				$salutation = self::getOrderSalutation($user->shipping_salutation_id, $orderId);
			} else {
				$salutation = self::getSalutation($user->shipping_salutation_id);
			}

			$user->shipping_salutation = $salutation->title;
			$user->shipping_gender = $salutation->gender;

		}
		else {
			$user->shipping_salutation = '';
			$user->shipping_gender = (!empty($user->shipping_gender)) ? $user->shipping_gender : 1;
		}

		// Salutation data for billing
		if ($user->billing_salutation_id) {

			if ($orderId) {
				$salutation = self::getOrderSalutation($user->billing_salutation_id, $orderId);
			} else {
				$salutation = self::getSalutation($user->billing_salutation_id);
			}

			$user->billing_salutation = $salutation->title;
			$user->billing_gender = $salutation->gender;

		}
		else {
			$user->billing_salutation = '';
			$user->billing_gender = (!empty($user->billing_gender)) ? $user->billing_gender : 1;
		}

		return true;

	}

	/**
	 * @param int $length
	 * @return string Password of defined length
	 */
	static function getPassword($length) {

		// Letters and digits only (a verification code uses this too, it goes into links and e-mails), with
		// at least one lower case letter, one capital and one digit: host password rules ask for classes of
		// characters - Magento for three - and 8 characters drawn freely missed a digit about one time in
		// four, so Magento refused the registration. random_int: the old mt_srand(microtime) seed was guessable.
		$classes = array('abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '0123456789');
		$all = implode('', $classes);
		$length = max((int) $length, count($classes));

		$chars = array();
		foreach ($classes as $class) {
			$chars[] = $class[random_int(0, strlen($class) - 1)];
		}
		while (count($chars) < $length) {
			$chars[] = $all[random_int(0, strlen($all) - 1)];
		}

		// Shuffle with the same generator, so the classes are not always at the front.
		for ($i = count($chars) - 1; $i > 0; $i--) {
			$j = random_int(0, $i);
			$swap = $chars[$i];
			$chars[$i] = $chars[$j];
			$chars[$j] = $swap;
		}

		return implode('', $chars);

	}

	/**
	 * @param ConfigboxUserData $cbUser ConfigBox user record
	 * @param string $passwordClear Password in clear text (leave empty to auto-generate)
	 * @param bool $isSilent An account made on the way (ConfigboxGuestAccount): the host gets silentAccount true and sendHostMail
	 *                       false with the user's data
	 * @return bool|object false on error, object holding registration data
	 */
	static function registerPlatformUser($cbUser, $passwordClear = NULL, $isSilent = false) {

		self::$error = null;

		if (!$passwordClear) {
			$passwordClear = self::getPassword(12);
		}

		$user = new stdClass();
		$user->email 		= $cbUser->billing_email;
		$user->username 	= $cbUser->billing_email;
		$user->password 	= $passwordClear;
		$user->password2 	= $passwordClear;
		$user->name 		= $cbUser->billing_first_name . ' ' . $cbUser->billing_last_name;

		// An account made on the way (ConfigboxGuestAccount): the host sends no mail of its own, the person chooses the
		// password with our link
		$user->silentAccount = (bool) $isSilent;
		$user->sendHostMail = !$isSilent;

		$platformGroupId = (int) self::getPlatformGroupId($cbUser->group_id);

		// A customer group that names no Joomla group would leave the account in no group at all - and
		// an account in no group may not sign in ("You can't access the private section of this
		// site"), so the customer is registered and locked out in one go. Joomla's own group for new
		// accounts is what its registration form would have used.
		if ($platformGroupId === 0 && KenedoPlatform::getName() == 'joomla') {
			$platformGroupId = (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_users')->get('new_usertype', 2);
		}

		$platformGroupIds = $platformGroupId ? array($platformGroupId) : array();

		// The session value notifies the onAfterStoreUser method not to create a new customer record
		// That is because the method looks for a joomla id field to decide. This cannot be set before actually having a user registered. So..

		KSession::set('noUserSetup',true);
		$newUser = KenedoPlatform::p()->registerUser($user, $platformGroupIds);

		if ($newUser == false) {
			KSession::delete('noUserSetup');
			self::addError( KenedoPlatform::p()->getError() );
			return false;
		}

		// Into the website group of its kind right away (ConfigboxSetupGroups) - not an applicant for a
		// sales partner account, whose kind the store decides.
		// Still under noUserSetup: adding a group SAVES the platform user again, and the caller links the
		// customer record to the new platform user only after this method returns - so without the flag
		// onAfterStoreUser() finds no record for that platform user and creates a second one (two
		// configbox_users rows per e-mail; the cart then hangs off one, the customer group off the other).
		if (self::$assignGroupsOnCreation) {
			ConfigboxSetupGroups::applyToAccount($newUser->id);
		}

		KSession::delete('noUserSetup');

		$registrationData = new stdClass();

		$registrationData->platformUserId = $newUser->id;
		$registrationData->username = $newUser->username;
		$registrationData->passwordClear = $passwordClear;
		$registrationData->passwordEncrypted = $newUser->password;

		return $registrationData;

	}

	/**
	 * The mail to somebody the shop made an account for (ConfigboxModelCustomers::registerPlatformUser()): the
	 * address they sign in with and a link to choose their password (ConfigboxPasswordSetup). The password is
	 * NOT in it - it was until December 2026; $passwordClear is ignored and kept for callers of before.
	 *
	 * @param ConfigboxUserData $user Configbox user record
	 * @param string $passwordClear Ignored (never sent)
	 * @param bool $isLastingLink The link to choose the password has no end date (ConfigboxPasswordSetup::createLink())
	 * @return bool $success
	 */
	static function sendRegistrationEmail($user, $passwordClear = '', $isLastingLink = false) {

		// Get the store information for email data
		$shopData = ConfigboxStoreHelper::getStoreRecord();

		// Load the registration view content
		$registrationView = KenedoView::getView('ConfigboxViewEmailcustomerregistration');
		$registrationView->shopData = $shopData;
		$registrationView->customer = $user;
		$registrationView->hostSetsPassword = ConfigboxPasswordSetup::hostSetsPassword();
		$registrationView->passwordSetupUrl = ConfigboxPasswordSetup::createLink((int) $user->id, '', $isLastingLink);
		$registrationView->linkIsLasting = (bool) $isLastingLink;
		$registrationView->loginUrl = ConfigboxInvitationHelper::getStorefrontUrl(ConfigboxPasswordSetup::getLandingLink());
		// A store's template of before prints this where the password stood: how to get one - with the link
		// written out, as such a template has no button of its own. Never a gap, never a password.
		if ($registrationView->passwordSetupUrl !== '') {
			$registrationView->passwordClear = sprintf(KText::_('EMAIL_CUSTOMER_REGISTRATION_PASSWORD_AT', 'Choose it yourself at %s'), $registrationView->passwordSetupUrl);
		}
		elseif ($registrationView->hostSetsPassword) {
			$registrationView->passwordClear = KText::_('EMAIL_CUSTOMER_REGISTRATION_HOST_MAIL', 'You get a second e-mail with a link to choose your password.');
		}
		else {
			$registrationView->passwordClear = KText::_('EMAIL_CUSTOMER_REGISTRATION_RESET', 'To choose your password, open the sign-in page and ask for a new password with your e-mail address.');
		}

		$registrationHtml = $registrationView->getViewOutput('default');

		// Load the general email template and put the registration view content in it
		$emailView = KenedoView::getView('ConfigboxViewEmailtemplate');
		$emailView->prepareTemplateVars();
		$emailView->emailContent = $registrationHtml;

		$registrationHtml = $emailView->getViewOutput('default');

		// Use shop data email sales (and fall back to platform's mailer address
		$fromEmail = $shopData->shopemailsales;

		if (empty($fromEmail)) {
			$fromEmail = KenedoPlatform::p()->getMailerFromEmail();
		}

		// Use shop data company name (and fall back to platform's mailer name
		$fromName = $shopData->shopname;

		if (empty($fromName)) {
			$fromName = KenedoPlatform::p()->getMailerFromName();
		}

		// Prepare the email data
		$email = new stdClass();
		$email->senderEmail = $fromEmail;
		$email->senderName	= $fromName;
		$email->receipient = $user->billing_email;
		$email->subject = KText::sprintf('EMAIL_CUSTOMER_REGISTRATION_SUBJECT', $fromName);
		$email->body = $registrationHtml;
		$email->mode = 1;

		// Send the email
		$sendSuccess = KenedoPlatform::p()->sendEmail($email->senderEmail, $email->senderName, $email->receipient, $email->subject, $email->body, $email->mode);

		if (!$sendSuccess) {
			self::$error = KText::_('Registration email could not get sent.');
			KLog::log('Registration email could not get sent to "'.$email->senderEmail.'".','warning');
			return false;
		}
		else {
			return true;
		}
	}

	/**
	 * @param int $userId ConfigBox user id
	 * @param string $password Clear text password
	 * @param string $secretKey 2FA secret key (optional)
	 * @return bool $success
	 */
	static function authenticateUser($userId, $password, $secretKey = '') {
		$user = self::getUser($userId, NULL, false);
		if (!$user) {
			return false;
		}

		// The account this customer is linked to, where the host can check one by its ID
		if (!empty($user->platform_user_id) && method_exists(KenedoPlatform::p(), 'authenticateAccount')) {
			return KenedoPlatform::p()->authenticateAccount($user->platform_user_id, $password, $secretKey);
		}

		return KenedoPlatform::p()->authenticate($user->billing_email, $password, $secretKey);
	}

	/**
	 * Signs a customer in WITHOUT a password - for the account a request just made or proved otherwise
	 * (a registration in the checkout, an accepted invitation, a punchout session).
	 *
	 * An account with a second sign-in step (ConfigboxAccountSecurity) is not signed in this way: the
	 * password-less sign-in would skip it. The customer signs in themselves. A punchout session is the
	 * exception - the buyer's system proved itself with the punchout credentials.
	 *
	 * @param int  $userId ConfigBox user id
	 * @param bool $skipSecondStepCheck true only for a sign-in that proves itself another way (punchout)
	 * @return bool $success
	 */
	static function loginUser($userId, $skipSecondStepCheck = false) {

		$user = self::getUser($userId, NULL, false);

		if (!$user) {
			return false;
		}

		if (!$user->platform_user_id) {
			return false;
		}

		// Suspended by their company: no way in, PunchOut and invitations included.
		if (ConfigboxCommerce2Mandate::isSuspendedPlatformUser($user->platform_user_id)) {
			KLog::log('Customer '.(int) $userId.' was not signed in: their company suspended the account.', 'info');
			return false;
		}

		if (!$skipSecondStepCheck && ConfigboxAccountSecurity::isAvailable() && KenedoPlatform::p()->needsSecondSignInStep($user->platform_user_id)) {
			KLog::log('Customer '.(int) $userId.' was not signed in without a password: the account has a second sign-in step.', 'custom_account_security');
			return false;
		}

		$username = KenedoPlatform::p()->getUserName($user->platform_user_id);
		$success = KenedoPlatform::p()->login($username);

		if ($success) {
			self::setUserId($userId);
			return true;
		}
		else {
			return false;
		}

	}

	/**
	 * What a customer form says under a field that is empty though the store asks for it, or that is wrong: what
	 * to do, in the words of the Commerce checkout's address fields. The form shows it before anything is sent
	 * (views/customerform), the model when it refuses the data (ConfigboxModelCustomers::validateData()).
	 *
	 * @param string $fieldName A customer field, billing or shipping
	 * @param string $errorCode empty_field or invalid_value
	 * @return string
	 */
	static function getUserFieldMessage($fieldName, $errorCode) {

		$field = preg_replace('/^(billing|shipping)_/', '', $fieldName);

		if ($errorCode == 'invalid_value') {
			switch ($field) {
				case 'email':
					return KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.');
				case 'state_id':
					return KText::_('CUSTOMER_FIELD_STATE_INVALID', 'Choose a state or province of the country above.');
				case 'vat_number':
					return KText::_('CUSTOMER_FIELD_VAT_INVALID', 'Check the VAT number. It is not registered in the billing country.');
			}
			return KText::_('CUSTOMER_FIELD_INVALID', 'Please check this field.');
		}

		switch ($field) {
			case 'company_name':
				return KText::_('CUSTOMER_FIELD_COMPANY_MISSING', 'Enter the company name.');
			case 'salutation_id':
				return KText::_('CUSTOMER_FIELD_SALUTATION_MISSING', 'Choose the salutation.');
			case 'first_name':
				return KText::_('CUSTOMER_FIELD_FIRST_NAME_MISSING', 'Enter the first name.');
			case 'last_name':
				return KText::_('CUSTOMER_FIELD_LAST_NAME_MISSING', 'Enter the last name.');
			case 'address_line_1':
				return KText::_('COMMERCE2_FIELD_LINE1_MISSING', 'Enter the street and house number.');
			case 'postal_code':
				return KText::_('COMMERCE2_FIELD_POSTAL_MISSING', 'Enter the postal code.');
			case 'city':
				return KText::_('COMMERCE2_FIELD_CITY_MISSING', 'Enter the city.');
			case 'city_id':
				return KText::_('CUSTOMER_FIELD_CITY_CHOICE_MISSING', 'Choose the city.');
			case 'country_id':
				return KText::_('COMMERCE2_FIELD_COUNTRY_MISSING', 'Choose the country.');
			case 'state_id':
				return KText::_('CUSTOMER_FIELD_STATE_MISSING', 'Choose the state or province.');
			case 'county_id':
				return KText::_('CUSTOMER_FIELD_COUNTY_MISSING', 'Choose the county.');
			case 'email':
				return KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.');
			case 'phone':
				return KText::_('CUSTOMER_FIELD_PHONE_MISSING', 'Enter the phone number.');
			case 'vat_number':
				return KText::_('CUSTOMER_FIELD_VAT_MISSING', 'Enter the VAT number.');
		}

		return KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.');
	}

	/**
	 * @return string[]
	 */
	static function getUserFieldTranslations() {
		return array(
			'shipping_company_name'=>KText::_('Shipping Company Name'),
			'shipping_salutation_id'=>KText::_('Shipping Salutation'),
			'shipping_first_name'=>KText::_('Shipping First Name'),
			'shipping_last_name'=>KText::_('Shipping Last Name'),
			'shipping_address_line_1'=>KText::_('Shipping Address 1'),
			'shipping_address_line_2'=>KText::_('Shipping Address 2'),
			'shipping_postal_code'=>KText::_('Shipping Postal Code'),
			'shipping_city'=>KText::_('Shipping City'),
			'shipping_city_id'=>KText::_('Shipping City'),
			'shipping_country_id'=>KText::_('Shipping Country'),
			'shipping_state_id'=>KText::_('Shipping State'),
			'shipping_email'=>KText::_('Shipping Email'),
			'shipping_phone'=>KText::_('Shipping Phone'),
			'language_tag'=>KText::_('Preferred Language'),
			'timezone'=>KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),

			'vat_number'=>KText::_('VAT Number'),

			'billing_company_name'=>KText::_('Billing Company Name'),
			'billing_salutation_id'=>KText::_('Billing Salutation'),
			'billing_first_name'=>KText::_('Billing First Name'),
			'billing_last_name'=>KText::_('Billing Last Name'),
			'billing_address_line_1'=>KText::_('Billing Address'),
			'billing_address_line_2'=>KText::_('Billing Address 2'),
			'billing_postal_code'=>KText::_('Billing Postal Code'),
			'billing_city'=>KText::_('Billing City'),
			'billing_city_id'=>KText::_('Billing City'),
			'billing_country_id'=>KText::_('Billing Country'),
			'billing_state_id'=>KText::_('Billing State'),
			'billing_email'=>KText::_('Billing Email'),
			'billing_phone'=>KText::_('Billing Phone'),

			'shipping_same_as_billing'=>KText::_('Use billing address for shipping'),
			'newsletter'=>KText::_('Newsletter'),

			'billing_county_id'=>KText::_('Billing County'),
			'shipping_county_id'=>KText::_('Shipping County'),

		);
	}

	/**
	 * @return ConfigboxDbUserData
	 */
	static function initUserRecord() {

		/**
		 * @var ConfigboxDbUserData $info
		 */
		$info = new stdClass();

		$model = KenedoModel::getModel('ConfigboxModelCustomers');
		$properties = $model->getProperties();

		foreach ($properties as $property) {

			if ($property->getType() == 'groupstart' || $property->getType() == 'groupend') {
				continue;
			}

			if (count($property->getDataKeysForBaseTable($info)) == 0) {
				continue;
			}


			if ($property->propertyName == 'platform_user_id' || in_array($property->getType(), ['join', 'countryselect', 'countyselect', 'stateselect', 'currencyselect'])) {
				$info->{$property->propertyName} = NULL;
			}
			else {
				$info->{$property->propertyName} = '';
			}

		}

		$info->id = null;
		$info->is_temporary = 1;
		$info->group_id = CbSettings::getInstance()->get('default_customer_group_id');
		$info->language_tag = KText::getLanguageTag();
		// Never ticked in advance: a consent is given, not assumed (ConfigboxConsentLog)
		$info->newsletter = '0';
		$info->created = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');

		// Yes, it is vice versa
		$info->shipping_same_as_billing = (CbSettings::getInstance()->get('alternate_shipping_preset')) ? 0 : 1;

		if (CbSettings::getInstance()->get('enable_geolocation')) {

			$locationData = ConfigboxLocationHelper::getLocationByIp();

			if ($locationData !== false) {

				if ($locationData->city) {
					$info->shipping_city = $locationData->city;
					$info->billing_city = $locationData->city;
				}

				if ($locationData->zipcode) {
					$info->shipping_postal_code = $locationData->zipcode;
					$info->billing_postal_code = $locationData->zipcode;
				}

				if ($locationData->countryCode) {
					$id = ConfigboxCountryHelper::getCountryIdByCountry2Code( $locationData->countryCode );
					$info->shipping_country_id = $id;
					$info->billing_country_id = $id;
				}

				if ($locationData->stateFips) {
					$id = ConfigboxCountryHelper::getStateIdByFipsNumber( $info->shipping_country_id, $locationData->stateFips );
					$info->shipping_state_id = $id;
					$info->billing_state_id = $id;
				}

			}

		}

		if (!$info->shipping_country_id) {
			$info->shipping_country_id = CbSettings::getInstance()->get('default_country_id');
		}

		if (!$info->billing_country_id) {
			$info->billing_country_id = CbSettings::getInstance()->get('default_country_id');
		}

		return $info;

	}

	/**
	 * @return int $userId
	 */
	static function createNewUser() {

		$recordToSave = self::initUserRecord();

		$db = KenedoPlatform::getDb();
		$success = $db->insertObject('#__configbox_users', $recordToSave, 'id');

		if ($success == false) {
			return false;
		}
		else {
			return $recordToSave->id;
		}

	}

	/**
	 * Changes ownership over carts and orders
	 * @param int $oldUserId
	 * @param int $newUserId
	 * @return bool
	 */
	static function moveUserOrders($oldUserId, $newUserId) {

		if (!$oldUserId || !$newUserId) {
			return false;
		}

		if ($oldUserId == $newUserId) {
			return true;
		}

		$db = KenedoPlatform::getDb();

		$query = "SELECT `order_id` FROM `#__cbcheckout_order_users` WHERE `id` = ".intval($newUserId);
		$db->setQuery($query);
		$currentOrderIds = $db->loadResultList();

		$query = "UPDATE `#__cbcheckout_order_users` SET `id` = ".(int)$newUserId." WHERE `id` = ".(int)$oldUserId;

		if (count($currentOrderIds)) {
			$query .= ' AND `order_id` NOT IN ('.implode(', ', $currentOrderIds).')';
		}

		$query = "UPDATE `#__cbcheckout_order_records` SET `user_id` = ".(int)$newUserId." WHERE `user_id` = ".(int)$oldUserId;
		$db->setQuery($query);
		$db->query();

		$db->setQuery($query);
		$db->query();

		$query = "UPDATE `#__configbox_carts` SET `user_id` = ".(int)$newUserId." WHERE `user_id` = ".(int)$oldUserId;
		$db->setQuery($query);
		$db->query();

		return true;

	}

	/**
	 * Basically terminates the session for the current user, that's all.
	 * Just not in the backend - it's just because we got no username for CB's session row and it doesn't matter.
	 */
	static function logoutUser() {

		$isAdminArea = KenedoPlatform::p()->isAdminArea();

		if ($isAdminArea) {
			return;
		}

		KSession::terminateSession();

	}

	/**
	 * Whether the customer's order is VAT-free. ConfigboxTaxTreatment decides - see there for the rules.
	 * With an order id, the treatment recorded on that order (older orders keep the rule they were placed with).
	 *
	 * @param ConfigboxUserData|ConfigboxDbUserData $userRecord Object holding ConfigBox user record
	 * @param int $orderId, the order id (optional)
	 * @return boolean
	 * @see ConfigboxTaxTreatment
	 */
	static function isVatFree($userRecord, $orderId = NULL) {
		if ($orderId) {
			return ConfigboxTaxTreatment::forOrder($orderId)->exempt;
		}
		return ConfigboxTaxTreatment::forCustomer($userRecord)->exempt;
	}

	/**
	 * The tax rate on a delivery or payment fee at the customer's delivery address - the same rate a product
	 * of that tax class gets there (ConfigboxPrices::findRateForPlace()).
	 *
	 * @param int $taxClassId
	 * @param ConfigboxDbUserData|ConfigboxDbUserData $orderAddress
	 * @param bool $checkVatFree
	 * @return float
	 */
	static function getTaxRate($taxClassId, $orderAddress, $checkVatFree = true) {

		// If this is VAT free, tax rate is zero in any case
		if ($checkVatFree && self::isVatFree($orderAddress)) {
			return 0;
		}

		// No tax class means no tax - payment and shipping methods declare taxclass_id nullable,
		// so an unset class is a legitimate record, not a lookup failure. Only a NAMED class that
		// cannot be resolved is an error (the raiseError below). Without this, the first payment
		// method saved without a tax class killed the checkout's payment-options view with a 500.
		if (!$taxClassId) {
			return 0;
		}

		// The rate of the country the customer is taxed in (ConfigboxOss), with a second tax, without the taxes a
		// partial exemption spares (ConfigboxPrices::taxesForTreatment())
		$treatment = ConfigboxTaxTreatment::forCustomer($orderAddress);
		if ($checkVatFree == false) {
			$treatment = clone $treatment;
			$treatment->exempt = false;
		}
		$rate = (ConfigboxPrices::findRateForPlace(intval($taxClassId), 0, 0, 0, 0) === null) ? null : ConfigboxPrices::taxesForTreatment(
			intval($taxClassId),
			$treatment,
			intval($orderAddress->shipping_country_id),
			intval($orderAddress->shipping_state_id),
			intval($orderAddress->shipping_county_id),
			intval($orderAddress->shipping_city_id)
		)->rate;

		if ($rate === null) {
			KLog::log('Could not find tax rate for tax class id: '.$taxClassId, 'error', KText::_('Could not find tax rate for tax class id: "'.$taxClassId.'"'));
			return 0;
		}

		return $rate;

	}


	/**
	 * This method is used by the user plugin for Joomla. It is an event handler, not a method to login someone
	 * @param array $platformUser
	 * @return bool
	 */
	static function onLoginUser($platformUser) {

		$isAdminArea = KenedoPlatform::p()->isAdminArea();

		if ($isAdminArea) {
			return true;
		}

		// Remember old user id
		$oldUserId = KSession::get('user_id', 0, 'com_configbox');

		$platformUserId = KenedoPlatform::p()->getUserIdByUsername($platformUser['username']);

		// Suspended by their company: the platform's own login page is refused too (the host reads
		// false as a failed login). Should a host carry on anyway, syncWithPlatformUser() signs the
		// account out again with its next request.
		if (ConfigboxCommerce2Mandate::isSuspendedPlatformUser($platformUserId)) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCommerce2Mandate::getSuspendedMessage(), 'error');
			return false;
		}

		// See if there is a customer with that platform user id
		$userId = self::getUserIdByPlatformUserId($platformUserId);

		// If there is none, create one
		if (!$userId) {
			$userId = self::createNewUser();
		}

		$fullName = '';
		if (!empty($platformUser['name'])) {
			$fullName = $platformUser['name'];
		}
		elseif(!empty($platformUser['fullname'])) {
			$fullName = $platformUser['fullname'];
		}

		// Extract first and last name from platform's name
		$nameParts = explode(' ', $fullName);

		if (count($nameParts) > 1) {
			$lastName = array_pop($nameParts);
			$firstName = implode(' ',$nameParts);
		}
		else {
			$firstName = 'No first name';
			$lastName = $fullName;
		}

		// If the platform didn't send over the user's email address, but the username appears to be an email address,
		// then use that username as email address.
		if (empty($platformUser['email'])) {
			if (filter_var($platformUser['username'], FILTER_VALIDATE_EMAIL) == $platformUser['username']) {
				$platformUser['email'] = $platformUser['username'];
			}
		}

		$password = KenedoPlatform::p()->getUserPasswordEncoded($platformUserId);

		$email = !empty($platformUser['email']) ? $platformUser['email'] : '';

		self::linkUserToPlatformUser($userId, $platformUserId, $firstName, $lastName, $email, $password);

		// Set session var
		KSession::set('user_id', $userId, 'com_configbox');

		// If user id changed, update old user's records
		if ($oldUserId != 0) {
			self::moveUserOrders($oldUserId, $userId);
		}

		// The account's user group for its kind - once the store set the groups up (dashboard checklist).
		ConfigboxSetupGroups::applyToAccount($platformUserId);

		// The storefront shows the account's preferred currency from now on.
		ConfigboxCurrencyHelper::applyPreferredCurrency($userId);

		return true;
	}

	/**
	 * @var bool Whether syncWithPlatformUser() has run in this request (it is called per request, by design)
	 */
	static protected $platformSyncDone = false;

	/**
	 * Keeps the ConfigBox session's user in step with the PLATFORM's signed-in user.
	 *
	 * ConfigBox has its own notion of a customer - a `#__configbox_users` row, remembered in the
	 * ConfigBox session (its own cookie, nothing to do with the host's session) - and the host has
	 * its own: a Joomla user, a WordPress user, a Magento customer. The row's `platform_user_id`
	 * is the link, and until now only Joomla's user plugin ever filled it, by calling
	 * onLoginUser() at login. Every other host let a signed-in customer configure as an anonymous
	 * temporary ConfigBox user: no name, no address, no customer group, orders and carts belonging
	 * to nobody once the cookie was gone, and the customer-only features unable to tell them apart
	 * from a guest.
	 *
	 * This is the host-agnostic answer, meant to run at the start of EVERY storefront request
	 * (the Magento module does so from its init observer). It asks the platform who is signed in
	 * and makes the session act as that customer's ConfigBox user:
	 *
	 *  - signed in, session already acting as that customer's user: nothing to do (the common
	 *    case, one session read and one memoised user lookup)
	 *  - signed in, session acting as a GUEST user (the visitor configured, then signed in): the
	 *    customer's user is found by platform_user_id or created, name and e-mail are copied from
	 *    the platform, and the guest's carts and orders move over - exactly what onLoginUser()
	 *    does for Joomla, so a configuration started before signing in is not lost
	 *  - signed in, session acting as ANOTHER customer's user (one browser, two accounts, no
	 *    session reset in between): the session switches; nothing moves, that cart was theirs
	 *  - NOT signed in, session still acting as a platform-linked user: a logout happened. The
	 *    session is detached from the user and its cart, so the next person at that browser
	 *    starts as a guest and cannot see, or add to, the customer's cart. The guest users
	 *    created on the way are left for the cleanup, like any other temporary user.
	 *
	 * The name arrives through getUserProfile() when the platform has it (Magento keeps first
	 * and last name apart; see the platform class), and through getUserFullName() split on the
	 * last space otherwise - the same split onLoginUser() has always done.
	 *
	 * Never in the admin area, where the customer session holds nobody and the acting user is
	 * whatever an admin task set. Runs once per request unless forced - a caller that knows the
	 * platform's login state changed mid-request (a login observer) passes $force. Returns the
	 * ConfigBox user id the session acts as afterwards, 0 for a guest with no user yet.
	 *
	 * @param bool $force Run again even if this request already synced
	 * @return int
	 * @see ConfigboxPermissionHelper::canUseConfigurator() which relies on the detach-on-logout half
	 */
	static function syncWithPlatformUser($force = false) {

		$platform = KenedoPlatform::p();

		if ($platform->isAdminArea()) {
			return self::getUserId();
		}

		if (self::$platformSyncDone && !$force) {
			return self::getUserId();
		}

		self::$platformSyncDone = true;

		$platformUserId = $platform->isLoggedIn() ? (int) $platform->getUserId() : 0;

		// Suspended by their company while signed in (or signed in on the host's own login page, which
		// ConfigBox does not see on WordPress and Magento): the session ends here, on every host, with
		// the reason said.
		if ($platformUserId !== 0 && ConfigboxCommerce2Mandate::isSuspendedPlatformUser($platformUserId)) {
			$platform->logout();
			KSession::delete('user_id', 'com_configbox');
			KSession::delete('cart_id', 'com_configbox');
			$platform->sendSystemMessage(ConfigboxCommerce2Mandate::getSuspendedMessage(), 'error');
			KLog::log('Platform user '.$platformUserId.' is suspended by their company; signed out.', 'info');

			// The host drew this page's header with the account it had loaded already: a page the
			// browser asked for is asked again, so it shows signed out, with the message. (No loop:
			// the next request has nobody signed in.)
			$isPageRequest = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SERVER['HTTP_X_REQUESTED_WITH']));
			if ($isPageRequest && !empty($_SERVER['REQUEST_URI'])) {
				$platform->redirect((string) $_SERVER['REQUEST_URI']);
			}

			return 0;
		}

		$sessionUserId = self::getUserId();
		$sessionUser = $sessionUserId ? self::getUser($sessionUserId, false, false) : NULL;
		$sessionPlatformUserId = $sessionUser ? (int) $sessionUser->platform_user_id : 0;

		// Nobody signed in
		if ($platformUserId === 0) {

			// ..and the session still acts as a customer: that customer signed out. Detach.
			if ($sessionPlatformUserId !== 0) {
				KSession::delete('user_id', 'com_configbox');
				KSession::delete('cart_id', 'com_configbox');
				KLog::log('Platform user '.$sessionPlatformUserId.' is no longer signed in; detached the ConfigBox session from user '.$sessionUserId.'.', 'debug');
			}

			return 0;
		}

		// Signed in, and the session already acts as this customer
		if ($sessionPlatformUserId === $platformUserId) {
			return $sessionUserId;
		}

		// Signed in, and the session acts as a guest or as somebody else: bind it to this customer
		$userId = self::getUserIdByPlatformUserId($platformUserId);

		if (!$userId) {
			$userId = self::createNewUser();
		}

		if (!$userId) {
			KLog::log('Could not create a ConfigBox user for platform user '.$platformUserId.'; the session stays as it was.', 'error');
			return $sessionUserId;
		}

		if (method_exists($platform, 'getUserProfile')) {
			$profile = (array) $platform->getUserProfile($platformUserId);
			$firstName = isset($profile['first_name']) ? (string) $profile['first_name'] : '';
			$lastName = isset($profile['last_name']) ? (string) $profile['last_name'] : '';
			$email = isset($profile['email']) ? (string) $profile['email'] : '';
		}
		else {
			$nameParts = explode(' ', trim((string) $platform->getUserFullName($platformUserId)));
			$lastName = (string) array_pop($nameParts);
			$firstName = implode(' ', $nameParts);
			$email = '';
		}

		if ($email === '') {
			$username = (string) $platform->getUserName($platformUserId);
			if (filter_var($username, FILTER_VALIDATE_EMAIL) == $username) {
				$email = $username;
			}
		}

		self::linkUserToPlatformUser($userId, $platformUserId, $firstName, $lastName, $email, $platform->getUserPasswordEncoded($platformUserId));

		KSession::set('user_id', $userId, 'com_configbox');

		// A guest's carts and orders follow them into their account; another customer's stay theirs.
		if ($sessionUserId && $sessionUserId != $userId && $sessionPlatformUserId === 0) {
			self::moveUserOrders($sessionUserId, $userId);
		}
		elseif ($sessionUserId && $sessionUserId != $userId) {
			KSession::delete('cart_id', 'com_configbox');
		}

		self::resetUserCache($userId);

		KLog::log('ConfigBox session now acts as user '.$userId.' for platform user '.$platformUserId.' (was user '.$sessionUserId.').', 'debug');

		return $userId;

	}

	/**
	 * Writes the platform's identity onto a ConfigBox user row: the link, the name, the e-mail,
	 * and the promotion from temporary guest to real customer. The one write both onLoginUser()
	 * (Joomla's plugin) and syncWithPlatformUser() (every other host) do.
	 *
	 * The e-mail is written only when given, so a platform that does not hand one over does not
	 * blank what the customer typed into the ConfigBox address form.
	 *
	 * @param int $userId ConfigBox user id
	 * @param int $platformUserId The host's user id
	 * @param string $firstName
	 * @param string $lastName
	 * @param string $email '' to leave the stored addresses alone
	 * @param string $passwordEncoded Whatever KenedoPlatform::getUserPasswordEncoded() gave
	 * @return void
	 */
	static function linkUserToPlatformUser($userId, $platformUserId, $firstName, $lastName, $email = '', $passwordEncoded = '') {

		// Magento keeps its passwords to itself: no second copy of the hash
		if (ConfigboxPasswordSetup::hostSetsPassword()) {
			$passwordEncoded = '';
		}

		$db = KenedoPlatform::getDb();
		$query = "
			UPDATE `#__configbox_users` SET
			`platform_user_id` = ".intval($platformUserId).",

			`billing_first_name` = '".$db->getEscaped($firstName)."',
			`billing_last_name` = '".$db->getEscaped($lastName)."',

			`shipping_first_name` = '".$db->getEscaped($firstName)."',
			`shipping_last_name` = '".$db->getEscaped($lastName)."',

			`is_temporary` = '0',
			`password` = '".$db->getEscaped((string) $passwordEncoded)."'";

		if ($email !== '') {
			$query .= "
			,`billing_email` = '".$db->getEscaped($email)."',
			`shipping_email` = '".$db->getEscaped($email)."'
			";
		}

		$query .= "WHERE `id` = ".intval($userId);

		$db->setQuery($query);
		$db->query();

		self::resetUserCache($userId);

	}

	/**
	 * The website deleted an account: its ConfigBox customer record goes, as it always did - and nothing else. Orders,
	 * quotes, the Commerce customer, addresses and conversations stay (no silent cascade: some of it is a business
	 * record tax law makes the store keep). In the back office the person who deleted the account is told what
	 * remains and where the "Anonymise" action is, for when the deletion was a person's request (GDPR Art. 17).
	 *
	 * @param array|object $platformUser
	 * @return bool
	 */
	static function deleteUser($platformUser) {
		$platformUser = (array)$platformUser;

		$userId = self::getUserIdByPlatformUserId($platformUser['id']);

		$remaining = self::getRemainingDataOfPlatformUser((int) $platformUser['id'], (int) $userId);

		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__configbox_users` WHERE `id` = ".intval($userId);
		$db->setQuery($query);
		$response = $db->query();

		if ($remaining && KenedoPlatform::p()->isAdminArea()) {
			KenedoPlatform::p()->sendSystemMessage(self::getRemainingDataMessage($remaining, (int) $platformUser['id']), 'warning');
		}

		return (bool) $response;
	}

	/**
	 * What ConfigBox keeps about a website account beyond the customer record that goes with the account.
	 *
	 * @param int $platformUserId
	 * @param int $cbUserId The record that is about to be deleted
	 * @return array[] area key => label, count (areas with entries only)
	 */
	protected static function getRemainingDataOfPlatformUser($platformUserId, $cbUserId) {

		try {
			$subject = ConfigboxPrivacy::getSubjectForPlatformUser($platformUserId);
			if (!$subject) {
				return array();
			}
			$remaining = array();
			foreach (ConfigboxPrivacy::getInventory($subject) as $key => $area) {
				// The customer record and the carts go with the account (carts by foreign key).
				if ($area['count'] > 0 && !in_array($key, array('customer', 'carts', 'access'), true)) {
					$remaining[$key] = $area;
				}
			}
			return $remaining;
		}
		catch (Throwable $e) {
			KLog::log('Could not read what remains of a deleted account: '.$e->getMessage(), 'error');
			return array();
		}
	}

	/**
	 * @param array[] $remaining
	 * @param int     $platformUserId
	 * @return string HTML
	 */
	protected static function getRemainingDataMessage($remaining, $platformUserId) {

		$parts = array();
		foreach ($remaining as $area) {
			$parts[] = $area['label'].' ('.(int) $area['count'].')';
		}

		$text = hsc(sprintf(KText::_('PRIVACY_ACCOUNT_DELETED_REMAINS', 'ConfigBox still keeps data of this person: %s.'), implode(', ', $parts)));

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);

		if ($partyId) {
			$url = KLink::getRoute('index.php?option=com_configbox&controller=parties&task=edit&id='.$partyId, false);
			$text .= ' '.hsc(KText::_('PRIVACY_ACCOUNT_DELETED_HINT', 'If the person asked for their data to be deleted, use "Anonymise on a deletion request" on their customer record.'));
			$text .= ' <a href="'.hsc($url).'">'.hsc(KText::_('PRIVACY_ACCOUNT_DELETED_LINK', 'Open the customer record')).'</a>';
		}
		else {
			$text .= ' '.hsc(KText::_('PRIVACY_ACCOUNT_DELETED_KEPT', 'Orders stay for the statutory retention period. The guide Data protection (GDPR) explains how to answer a deletion request.'));
		}

		return $text;
	}

	/**
	 * That method used by the user plugin for Joomla
	 * @param string[] $platformUser
	 * @param bool $isNew
	 * @param bool $success
	 * @param string $msg
	 * @return bool
	 */
	static function onAfterStoreUser($platformUser, $isNew, $success, $msg) {

		// An administrator saved an existing account in the website's own user screen: its groups are
		// theirs now - the store takes none of them away by itself any more (ConfigboxSetupGroups::leaveAutomatic()).
		if (!$isNew && !empty($platformUser['id']) && KenedoPlatform::p()->isAdminArea()) {
			$db = KenedoPlatform::getDb();
			if (ConfigboxUpdateHelper::tableExists('#__cbx_website_group_auto')) {
				$db->setPreparedQuery("DELETE FROM `#__cbx_website_group_auto` WHERE `platform_user_id` = :user", array('user' => (string) $platformUser['id']));
				$db->query();
			}
		}

		// This session variable is set in the registerPlatformUser method to prevent this method to set up a second user account.
		if (KSession::get('noUserSetup',false) == true) {
			return true;
		}

		// See if there is a customer with that platform user id
		$userId = self::getUserIdByPlatformUserId($platformUser['id']);

		// If there is none, create one
		if (!$userId) {
			$userId = self::createNewUser();
		}

		// Extract first and last name from platform's name
		$nameParts = explode(' ', $platformUser['name']);

		if (count($nameParts) > 1) {
			$lastName = array_pop($nameParts);
			$firstName = implode(' ',$nameParts);
		}
		else {
			$firstName = 'No first name';
			$lastName = $platformUser['name'];
		}

		$db = KenedoPlatform::getDb();
		$query = "
			UPDATE `#__configbox_users` SET
			`platform_user_id` = ".intval($platformUser['id']).",
			`billing_first_name` = '".$db->getEscaped($firstName)."',
			`billing_last_name` = '".$db->getEscaped($lastName)."',
			`billing_email` = '".$db->getEscaped($platformUser['email'])."',
			`shipping_first_name` = '".$db->getEscaped($firstName)."',
			`shipping_last_name` = '".$db->getEscaped($lastName)."',
			`shipping_email` = '".$db->getEscaped($platformUser['email'])."',
			`is_temporary` = '0',
			`password` = '".$db->getEscaped($platformUser['password'])."'
			WHERE `id` = ".intval($userId);
		$db->setQuery($query);
		$db->query();

		if ($userId) {
			self::resetUserCache($userId);
			$customer = self::getUser($userId);
			KenedoObserver::triggerEvent('onConfigBoxUpdateUserInfo', array($customer) );
		}

		return true;

	}

	/**
	 * That method used by the authentication plugin for Joomla
	 * To check for authentication, use ConfigboxUserHelper::authenticate
	 * @param $credentials
	 * @param $options
	 * @param $response
	 * @return bool
	 */
	static function onAuthenticate( $credentials, $options, &$response ) {

		if (empty($credentials['username']) || empty($credentials['password'])) {
			self::addError(KText::_('Username or password incorrect.'));
			$response->status = 4;
			$response->error_message	= '';
			return false;
		}

		$username = $credentials['username'];
		$passwordClear = $credentials['password'];

		$userId = self::getUserIdByEmail($username);
		$user = self::getUser($userId, NULL, false);

		if (!$user) {
			self::addError(KText::_('Username or password incorrect.'));
			return null;
		}

		$passwordEncoded = KenedoPlatform::p()->getUserPasswordEncoded($user->platform_user_id);

		if (!$passwordEncoded) {
			self::addError(KText::_('Username or password incorrect.'));
			$response->status = 4;
			$response->error_message	= '';
			return false;
		}

		$passwordsMatch = KenedoPlatform::p()->passwordsMatch($passwordClear, $passwordEncoded);

		if (!$passwordsMatch) {
			self::addError(KText::_('Username or password incorrect.'));
			$response->status = 4;
			$response->error_message	= '';
			return false;
		}

		$response->status 			= 1;
		$response->error_message	= '';

		$response->email = $user->billing_email;
		$response->fullname = $user->billing_first_name . ' ' . $user->billing_last_name;
		$response->username = 'dummy';
		$response->language = $user->language_tag;

		if (!empty($user->platform_user_id)) {
			$username = KenedoPlatform::p()->getUserName($user->platform_user_id);
			if ($username) {
				$response->username = $username;
			}
		}

		return true;

	}

	/**
	 * Whether a customer's VAT ID may be kept: false when VIES says it is not valid, or when it is an EU ID of the wrong
	 * shape - with the reason in plain words in self::$error. An ID VIES could not answer for is kept (true): it is
	 * checked again when it matters, and until it is confirmed no VAT exemption rests on it.
	 *
	 * Kept for the classic customer form and for custom code - the check itself is ConfigboxVatIdValidation's.
	 *
	 * @param string $vatIn
	 * @param int $billingCountryId Its country code is put in front of an EU ID typed without one
	 * @return bool
	 */
	static function checkVatIn($vatIn, $billingCountryId) {

		self::$error = '';

		$country = $billingCountryId ? ConfigboxCountryHelper::getCountry((int) $billingCountryId) : null;
		$vatIn = ConfigboxVatIdValidation::completeWithCountry((string) $vatIn, $country ? (string) $country->country_2_code : '');

		$result = ConfigboxVatIdValidation::check($vatIn, 'customer');

		if (!$result) {
			return true;
		}

		if ($result->status === ConfigboxVatIdValidation::STATUS_INVALID) {
			self::$error = KText::_('VAT_ID_FORM_INVALID', 'The EU\'s VIES service does not confirm this VAT ID as valid. Please check it, or leave the field empty.');
			return false;
		}

		if ($result->status === ConfigboxVatIdValidation::STATUS_BAD_INPUT) {
			self::$error = KText::_('VAT_ID_FORM_BAD_INPUT', 'This is not a VAT ID of its country. It begins with the country code, for example DE123456789.');
			return false;
		}

		return true;
	}


	static function addError($error) {
		self::$errors[] = $error;

		// Backward compatibility
		self::$error = $error;
	}

	static function addErrors($errors) {

		if (is_array($errors) && count($errors)) {
			self::$errors = array_merge(self::$errors, $errors);

			// Backward compatibility
			self::$error = end($errors);
		}
	}

	static function resetErrors() {
		self::$errors = array();
		// Backward compatibility
		self::$error = '';
	}

	static function getErrors() {
		return self::$errors;
	}

	static function getError() {
		if (is_array(self::$errors) && count(self::$errors)) {
			return end(self::$errors);
		}
		else {
			return '';
		}
	}

	/**
	 * "Signed in as <name>" with a Log out button, for the head of the customer's own pages (partner area,
	 * customer area, account). Empty for a visitor who is not signed in on the host. The button needs the
	 * module configbox/signout in the view's getJsInitCallsOnce(); it signs out through the user controller's
	 * logoutUser task (KenedoPlatform::logout(), so the host session ends too) and then opens the store's home.
	 *
	 * @return string HTML
	 */
	/**
	 * Whether the visitor is a signed-in customer: signed in for the HOST, and its ConfigBox session
	 * acts as a registered (not temporary) ConfigBox user. The one answer every storefront page that
	 * says "signed in" or "please sign in" should give - the host's account control and the areas ask
	 * the platform, and the host's session is the one that decides (syncWithPlatformUser() makes
	 * ConfigBox's follow it). The ConfigBox half alone is not enough: on a host that does not call the
	 * sync on every request (WordPress), ConfigBox's session can outlive the host's.
	 *
	 * Never true in the admin area, where the customer session holds nobody.
	 *
	 * @return bool
	 * @see syncWithPlatformUser()
	 */
	static function isSignedInCustomer() {

		$platform = KenedoPlatform::p();

		if ($platform->isAdminArea() || $platform->isLoggedIn() == false) {
			return false;
		}

		$user = self::getUser();

		return ($user && !empty($user->id) && (int) $user->is_temporary === 0);

	}

	/**
	 * What a Log out button needs (configbox/signout reads data-return and data-busy-label of a .cb-sign-out): the
	 * bar below and the areas' tab menu on a phone.
	 *
	 * @return array{label: string, busy: string, return: string} return: where Log out lands - the storefront's home
	 *         in the visitor's language/store where the platform knows it (optional seam getStorefrontHomeUrl(), e.g.
	 *         Magento's store-view home), else the site's base
	 */
	static function getSignOutTarget() {

		$platform = KenedoPlatform::p();
		$homeUrl = method_exists($platform, 'getStorefrontHomeUrl') ? (string) $platform->getStorefrontHomeUrl() : '';
		if ($homeUrl === '') {
			$homeUrl = $platform->getUrlBase().'/';
		}

		return array(
			'label' => KText::_('SIGNED_IN_BAR_LOG_OUT', 'Log out'),
			'busy' => KText::_('SIGNED_IN_BAR_LOGGING_OUT', 'Logging out...'),
			'return' => $homeUrl,
		);
	}

	/**
	 * "Signed in as ..." with Log out, for the pages of somebody's account.
	 *
	 * @param string $buttonClass The look of Log out; the storefront's pages pass a class of storefront.css
	 * @return string The HTML, '' where nobody is signed in and in the admin area
	 */
	static function getSignedInBarHtml($buttonClass = 'btn btn-outline-secondary btn-sm') {

		$platform = KenedoPlatform::p();
		if ($platform->isAdminArea() || !$platform->isLoggedIn()) {
			return '';
		}

		$user = self::getUser();
		$name = '';
		if ($user) {
			$name = trim($user->billing_first_name.' '.$user->billing_last_name);
			if ($name === '') {
				$name = trim((string) $user->billing_email);
			}
		}

		$signOut = self::getSignOutTarget();
		$homeUrl = $signOut['return'];
		$label = $signOut['label'];
		$busy = $signOut['busy'];

		ob_start();
		?>
		<div class="cb-signed-in">
			<?php if ($name !== '') { ?>
				<span class="cb-signed-in-name"><?php echo sprintf(hsc(KText::_('SIGNED_IN_BAR_AS', 'Signed in as %s')), '<strong>'.hsc($name).'</strong>');?></span>
			<?php } ?>
			<button type="button" class="<?php echo hsc($buttonClass);?> cb-sign-out" data-return="<?php echo hsc($homeUrl);?>" data-busy-label="<?php echo hsc($busy);?>"><?php echo hsc($label);?></button>
		</div>
		<?php
		return ob_get_clean();

	}

}
