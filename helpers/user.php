<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountRegistration;
use Rovexo\CbxCore\Customer\AddressDetails;
use Rovexo\CbxCore\Customer\CustomerErrors;
use Rovexo\CbxCore\Customer\CustomerFields;
use Rovexo\CbxCore\Customer\CustomerGroups;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Customer\NewCustomerRecords;
use Rovexo\CbxCore\Customer\OrderAddresses;
use Rovexo\CbxCore\Customer\OrderAddressWriter;
use Rovexo\CbxCore\Customer\OrderOwnership;
use Rovexo\CbxCore\Customer\Passwords;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Customer\Salutations;
use Rovexo\CbxCore\Customer\SignedInBar;
use Rovexo\CbxCore\Customer\SignIns;
use Rovexo\CbxCore\Pricing\Tax\CustomerVatIdChecks;
use Rovexo\CbxCore\Pricing\Tax\FeeTaxes;

/**
 * ConfigboxUserHelper - the name from before the namespaces: the customer of the request, customers' records, the
 * address a classic order keeps, accounts on the host (registering, signing in and out, passwords, keeping the
 * session in step), salutations, the fields of the address form. Every method forwards to a service; new code asks
 * for that.
 *
 * Rovexo\CbxCore\Customer:
 *   RequestCustomer     who the request is made by: the customer the session acts as (getId(), setId(),
 *                       getIdSnapshot(), restoreIdSnapshot()) and the account signed in on the host
 *   Customers           the customers' records (get(), getGroupId(), forget(), getIdByEmail(), getIdByHostAccount(),
 *                       create(), pinToRequestCustomer())
 *   NewCustomerRecords  the record of somebody who has none yet (blank())
 *   AddressDetails      country, state, county, city, salutation and language in words (add())
 *   Salutations         the store's salutations (getAll(), get(), getOfOrder(), getSelect(), getGreeting())
 *   CustomerGroups      a customer group and its website group (get(), getHostGroupId())
 *   CustomerFields      the fields of the address form (getDefinitions(), getMessage(), getLabels())
 *   OrderAddresses      the address a classic order keeps (get(), forget(), isComplete())
 *   OrderAddressWriter  gives an order its address and its copies of places and salutations (set(), copyCountry() ...)
 *   OrderOwnership      whose the carts and orders are (move())
 *   AccountRegistration a host account for a customer and the mail about it (register(), sendMail())
 *   Passwords           changing a password, making one up (change(), generate())
 *   SignIns             checking a password, signing in and out (authenticate(), signIn(), signOut(), isSignedIn())
 *   HostAccountSync     the session follows the host's account; the host's events (sync(), onSignIn(), onStored(),
 *                       onDeleted(), link())
 *   SignedInBar         "Signed in as ..." with Log out (getSignOutTarget(), getHtml())
 *   CustomerErrors      what went wrong with an account in this request (add(), getAll(), getLast(), getMessage())
 * Rovexo\CbxCore\Pricing\Tax:
 *   FeeTaxes            whether an address pays tax, the rate on a delivery or payment fee (isVatFree(), getRate())
 *   CustomerVatIdChecks whether a typed VAT ID may be kept (getRefusal())
 *
 * What callers always passed (ids as text, NULL, FALSE) is cast here, and what comes back is what always came back:
 * records as the database gives them, FALSE where it was FALSE, an id as text where it was text.
 *
 * The static properties: $error and $errors are copies of what CustomerErrors holds, renewed by every method here
 * that can change them. $assignGroupsOnCreation is read by registerPlatformUser(). The five that were the class's
 * memory ($users, $orderAddresses, $userFields, $memoizedPlatformGroupIds, $salutations) are gone: the services
 * remember, and resetUserCache() and resetOrderAddressCache() make them forget. The customization check names a
 * store file that still reads one (property.gone).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxUserHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** @deprecated since 3.8.385 - the VAT ID check asks VIES's REST API (ConfigboxVatIdProviderVies::PRODUCTION_URL) */
	const viesWsdl = 'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl';

	/** @var string|null The message of the last action (a copy of CustomerErrors::getMessage()) */
	static $error;

	/** @var bool Whether registerPlatformUser() puts a new account into its website group (off for a sales partner applicant) */
	public static $assignGroupsOnCreation = true;

	/** @var string[] A copy of CustomerErrors::getAll() */
	static $errors = array();

	// ================================================================================================
	// The customer of the request
	// ================================================================================================

	/**
	 * @return int The customer the session acts as (0 if there is none yet)
	 * @see RequestCustomer::getId()
	 */
	static function getUserId() {
		return Cbx::get(RequestCustomer::class)->getId();
	}

	/**
	 * @param int $id
	 * @see RequestCustomer::setId()
	 */
	static function setUserId($id) {
		Cbx::get(RequestCustomer::class)->setId(intval($id));
	}

	/**
	 * A copy of the acting customer, to put back with restoreUserIdSnapshot(). For callers that run several tasks in
	 * one process.
	 *
	 * @return int|null The acting customer's id, or NULL when none is set.
	 * @see RequestCustomer::getIdSnapshot()
	 */
	static function getUserIdSnapshot() {
		return Cbx::get(RequestCustomer::class)->getIdSnapshot();
	}

	/**
	 * @param int|null $snapshot The value getUserIdSnapshot() returned. NULL removes the session's id.
	 * @return void
	 * @see RequestCustomer::restoreIdSnapshot()
	 */
	static function restoreUserIdSnapshot($snapshot) {
		Cbx::get(RequestCustomer::class)->restoreIdSnapshot(($snapshot === NULL) ? NULL : intval($snapshot));
	}

	/**
	 * Whether the visitor is a signed-in customer: signed in for the HOST, and the session acts as a registered (not
	 * temporary) customer. Never true in the admin area.
	 *
	 * @return bool
	 * @see SignIns::isSignedIn()
	 */
	static function isSignedInCustomer() {
		return Cbx::get(SignIns::class)->isSignedIn();
	}

	// ================================================================================================
	// Customers' records
	// ================================================================================================

	/**
	 * @param int $userId ConfigBox user id (leave empty for the current user)
	 * @param bool $augment Ignored since 3.0 (user data will always be augmented)
	 * @param bool $init If you want an "inited" record if not found (holds all fields and goes through Geo IP)
	 * @return ConfigboxUserData|NULL User data (or NULL if not found and $init is false - also when an earlier call
	 *                                got an "inited" record for the same id). The same object for the whole request
	 * @see Customers::get()
	 */
	static function getUser($userId = NULL, $augment = true, $init = true) {
		// What is empty is the current user; text that is no number was a record that is not there (-1: an id nobody has)
		$id = ($userId == NULL) ? NULL : ((is_scalar($userId) && (int) $userId !== 0) ? (int) $userId : -1);
		return Cbx::get(Customers::class)->get($id, (bool) $init);
	}

	/**
	 * @param int|null $userId (or NULL for current session's user)
	 * @return int|string The id as the record has it: text from the database, a number where it is the company's group
	 * @see Customers::getGroupId()
	 */
	static function getGroupId($userId = NULL) {
		$id = ($userId == NULL) ? NULL : ((is_scalar($userId) && (int) $userId !== 0) ? (int) $userId : -1);
		return Cbx::get(Customers::class)->getGroupId($id);
	}

	/**
	 * Resets the memo cache for either one user or all
	 * @param int|null $userId (or NULL to reset the whole memo cache)
	 * @see Customers::forget()
	 */
	static function resetUserCache($userId = NULL) {
		Cbx::get(Customers::class)->forget($userId ? (is_scalar($userId) ? (int) $userId : -1) : NULL);
	}

	/**
	 * @param string $email
	 * @return null|int
	 * @see Customers::getIdByEmail()
	 */
	static function getUserIdByEmail($email) {
		return Cbx::get(Customers::class)->getIdByEmail(is_scalar($email) ? (string) $email : '');
	}

	/**
	 * @param int $platformUserId
	 * @return int|NULL $userId (or NULL if there is no such user)
	 * @see Customers::getIdByHostAccount()
	 */
	static function getUserIdByPlatformUserId($platformUserId) {
		return Cbx::get(Customers::class)->getIdByHostAccount(is_scalar($platformUserId) ? (int) $platformUserId : 0);
	}

	/**
	 * @return int|false The new temporary customer's id; FALSE when the record could not be stored
	 * @see Customers::create()
	 */
	static function createNewUser() {
		$id = Cbx::get(Customers::class)->create();
		return ($id !== 0) ? $id : false;
	}

	/**
	 * Pins a customer form's data to the visitor's own record: the record id, the host account it is linked to, when
	 * it was made and its customer group are the stored ones, whatever the form posted.
	 *
	 * @param object $data The form data, changed in place
	 * @return object $data
	 * @see Customers::pinToRequestCustomer()
	 */
	static function pinCustomerDataToCurrentUser($data) {
		return Cbx::get(Customers::class)->pinToRequestCustomer($data);
	}

	/**
	 * @return ConfigboxDbUserData The record of somebody who has none yet
	 * @see NewCustomerRecords::blank()
	 */
	static function initUserRecord() {
		return Cbx::get(NewCustomerRecords::class)->blank();
	}

	/**
	 * Adds country, state, county, city, gender and salutation info (as shipping_ and billing_ keys) to the bare user record.
	 * BE AWARE: Alters the provided $user parameter var, does not return it
	 * Augments user records as well as order address (use $orderId param)
	 *
	 * @param ConfigboxDbUserData|ConfigboxUserData $user Bare user record (augmenting twice is fine), comes in referenced
	 * @param int $orderId Order ID, when provided, data is taken from the order_ tables instead
	 * @return bool false bare record isn't provided, true otherwise
	 * @see AddressDetails::add()
	 */
	static function augmentUserRecord(&$user, $orderId = NULL) {
		if (!$user) {
			return false;
		}
		// An order id that is no number was an order that keeps nothing (-1: an id no order has)
		Cbx::get(AddressDetails::class)->add($user, $orderId ? ((is_scalar($orderId) && (int) $orderId !== 0) ? (int) $orderId : -1) : 0);
		return true;
	}

	/**
	 * Changes ownership over carts and orders
	 * @param int $oldUserId
	 * @param int $newUserId
	 * @return bool
	 * @see OrderOwnership::move()
	 */
	static function moveUserOrders($oldUserId, $newUserId) {
		return Cbx::get(OrderOwnership::class)->move(is_scalar($oldUserId) ? (int) $oldUserId : 0, is_scalar($newUserId) ? (int) $newUserId : 0);
	}

	// ================================================================================================
	// Customer groups, salutations, the fields of the address form
	// ================================================================================================

	/**
	 * @param int $groupId
	 * @return ConfigboxGroupData|null Group data or NULL if group doesn't exist
	 * @see CustomerGroups::get()
	 */
	static function getGroupData($groupId) {
		return Cbx::get(CustomerGroups::class)->get(is_scalar($groupId) ? (int) $groupId : 0);
	}

	/**
	 * @param int $customerGroupId Empty for the store's default customer group
	 * @return string|null The website group's id as the database gives it (text); NULL for a group without one. Asked
	 *                     once per request and group, "none" included
	 * @see CustomerGroups::getHostGroupId()
	 */
	static function getPlatformGroupId($customerGroupId = NULL) {
		$id = Cbx::get(CustomerGroups::class)->getHostGroupId(($customerGroupId && is_scalar($customerGroupId)) ? (int) $customerGroupId : NULL);
		return ($id !== null) ? (string) $id : NULL;
	}

	/**
	 * @return object[] The salutations by their id
	 * @see Salutations::getAll()
	 */
	static function getSalutations() {
		return Cbx::get(Salutations::class)->getAll();
	}

	/**
	 * @param $salutationId
	 * @return object $salutation Object holding salutation info (see EntitySalutations), NULL for no or an unknown id
	 * @see Salutations::get()
	 */
	static function getSalutation($salutationId) {
		return Cbx::get(Salutations::class)->get(is_scalar($salutationId) ? (int) $salutationId : 0);
	}

	/**
	 * @param int $salutationId
	 * @param int $orderId
	 * @return null|object
	 * @see Salutations::getOfOrder()
	 */
	static function getOrderSalutation($salutationId, $orderId) {
		return Cbx::get(Salutations::class)->getOfOrder(is_scalar($salutationId) ? (int) $salutationId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param string $name ID/name of the dropdown
	 * @param int|null $selected ID of selected salutation (NULL if there is none - then "Please choose" is)
	 * @param string|string[] CSS classes for the dropdown
	 * @param string[] $attributes More HTML attributes of the select (autocomplete, aria-*)
	 * @return string
	 * @see Salutations::getSelect()
	 */
	static function getSalutationDropdown($name, $selected, $cssClasses, $attributes = array()) {
		// FALSE chose the entry 0, as an array key does; what is no plain value chooses nothing
		$chosen = is_bool($selected) ? (string) (int) $selected : (is_scalar($selected) ? (string) $selected : NULL);
		$classes = (is_string($cssClasses) || is_array($cssClasses)) ? $cssClasses : NULL;
		return Cbx::get(Salutations::class)->getSelect((string) $name, $chosen, $classes, is_array($attributes) ? $attributes : array());
	}

	/**
	 * The first line of a mail. A person without a salutation is greeted with the name alone.
	 *
	 * @param string $textKey Key of a text with the placeholders %1$s first name, %2$s last name, %3$s salutation
	 * @param string $firstName
	 * @param string $lastName
	 * @param string $salutation '' for none
	 * @return string Plain text - escape it for HTML
	 * @see Salutations::getGreeting()
	 */
	static function getGreeting($textKey, $firstName, $lastName, $salutation) {
		return Cbx::get(Salutations::class)->getGreeting((string) $textKey, (string) $firstName, (string) $lastName, (string) $salutation);
	}

	/**
	 * Returns the customer field definition array. Mind that the group id is ignored (definition per group are on ice)
	 * @return array of user fields
	 * @see CustomerFields::getDefinitions()
	 */
	static function getUserFields() {
		return Cbx::get(CustomerFields::class)->getDefinitions();
	}

	/**
	 * What a customer form says under a field that is empty though the store asks for it, or that is wrong.
	 *
	 * @param string $fieldName A customer field, billing or shipping
	 * @param string $errorCode empty_field or invalid_value
	 * @return string
	 * @see CustomerFields::getMessage()
	 */
	static function getUserFieldMessage($fieldName, $errorCode) {
		return Cbx::get(CustomerFields::class)->getMessage((string) $fieldName, (string) $errorCode);
	}

	/**
	 * @return string[]
	 * @see CustomerFields::getLabels()
	 */
	static function getUserFieldTranslations() {
		return Cbx::get(CustomerFields::class)->getLabels();
	}

	// ================================================================================================
	// The address a classic order keeps
	// ================================================================================================

	/**
	 * @param int $orderId
	 * @param bool $augment
	 * @param bool $init
	 * @return ConfigboxUserData|NULL The same object for the whole request
	 * @see OrderAddresses::get()
	 */
	static function getOrderAddress($orderId, $augment = true, $init = true) {
		if ($orderId === NULL) {
			return NULL;
		}
		return Cbx::get(OrderAddresses::class)->get(is_scalar($orderId) ? (int) $orderId : 0, (bool) $augment, (bool) $init);
	}

	/**
	 * Resets the memo cache for either one order or all
	 * @param int|null $orderId (or NULL to reset the whole memo cache)
	 * @see OrderAddresses::forget()
	 */
	static function resetOrderAddressCache($orderId = NULL) {
		Cbx::get(OrderAddresses::class)->forget($orderId ? (is_scalar($orderId) ? (int) $orderId : -1) : NULL);
	}

	/**
	 * @param ConfigboxUserData|ConfigboxDbUserData $orderAddress
	 * @param string $context
	 * @return bool
	 * @see OrderAddresses::isComplete()
	 */
	static function orderAddressComplete($orderAddress, $context = 'checkout') {
		return Cbx::get(OrderAddresses::class)->isComplete($orderAddress, (string) $context);
	}

	/**
	 * @param int $orderId
	 * @param ConfigboxUserData|ConfigboxDbUserData|null $userData NULL for the current user
	 * @param bool $wasUpdated
	 * @return bool
	 * @see OrderAddressWriter::set()
	 */
	static function setOrderAddress($orderId, $userData = NULL, $wasUpdated = true) {
		// The customer's comment on the order comes with the request
		$comment = (KRequest::getVar('comment', NULL) !== NULL) ? (string) KRequest::getString('comment') : NULL;
		return Cbx::get(OrderAddressWriter::class)->set(is_scalar($orderId) ? (int) $orderId : 0, is_object($userData) ? $userData : NULL, (bool) $wasUpdated, $comment);
	}

	/**
	 * @param int $countryId
	 * @param int $orderId
	 * @return bool
	 * @see OrderAddressWriter::copyCountry()
	 */
	static function storeOrderCountryData($countryId, $orderId) {
		return Cbx::get(OrderAddressWriter::class)->copyCountry(is_scalar($countryId) ? (int) $countryId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $stateId
	 * @param int $orderId
	 * @return bool
	 * @see OrderAddressWriter::copyState()
	 */
	static function storeOrderStateData($stateId, $orderId) {
		return Cbx::get(OrderAddressWriter::class)->copyState(is_scalar($stateId) ? (int) $stateId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $countyId
	 * @param int $orderId
	 * @return bool
	 * @see OrderAddressWriter::copyCounty()
	 */
	static function storeOrderCountyData($countyId, $orderId) {
		return Cbx::get(OrderAddressWriter::class)->copyCounty(is_scalar($countyId) ? (int) $countyId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $cityId
	 * @param int $orderId
	 * @return bool
	 * @see OrderAddressWriter::copyCity()
	 */
	static function storeOrderCityData($cityId, $orderId) {
		return Cbx::get(OrderAddressWriter::class)->copyCity(is_scalar($cityId) ? (int) $cityId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $salutationId
	 * @param int $orderId
	 * @return bool
	 * @see OrderAddressWriter::copySalutation()
	 */
	static function storeOrderSalutationData($salutationId, $orderId) {
		return Cbx::get(OrderAddressWriter::class)->copySalutation(is_scalar($salutationId) ? (int) $salutationId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	// ================================================================================================
	// Tax of an address
	// ================================================================================================

	/**
	 * Whether the customer's order is VAT-free. With an order id, the treatment recorded on that order (older orders
	 * keep the rule they were placed with).
	 *
	 * @param ConfigboxUserData|ConfigboxDbUserData $userRecord Object holding ConfigBox user record
	 * @param int $orderId, the order id (optional)
	 * @return boolean
	 * @see FeeTaxes::isVatFree()
	 */
	static function isVatFree($userRecord, $orderId = NULL) {
		return Cbx::get(FeeTaxes::class)->isVatFree(is_object($userRecord) ? $userRecord : NULL, ($orderId && is_scalar($orderId)) ? (int) $orderId : 0);
	}

	/**
	 * The tax rate on a delivery or payment fee at the customer's delivery address - the same rate a product of that
	 * tax class gets there.
	 *
	 * @param int $taxClassId
	 * @param ConfigboxDbUserData|ConfigboxDbUserData $orderAddress
	 * @param bool $checkVatFree
	 * @return float|int 0 where no tax is due
	 * @see FeeTaxes::getRate()
	 */
	static function getTaxRate($taxClassId, $orderAddress, $checkVatFree = true) {
		return Cbx::get(FeeTaxes::class)->getRate(is_scalar($taxClassId) ? (int) $taxClassId : 0, $orderAddress, (bool) $checkVatFree);
	}

	/**
	 * Whether a customer's VAT ID may be kept: false when VIES says it is not valid, or when it is an EU ID of the
	 * wrong shape - with the reason in plain words in self::$error. An ID VIES could not answer for is kept (true).
	 *
	 * @param string $vatIn
	 * @param int $billingCountryId Its country code is put in front of an EU ID typed without one
	 * @return bool
	 * @see CustomerVatIdChecks::getRefusal()
	 */
	static function checkVatIn($vatIn, $billingCountryId) {
		$reason = Cbx::get(CustomerVatIdChecks::class)->getRefusal((string) $vatIn, ($billingCountryId && is_scalar($billingCountryId)) ? (int) $billingCountryId : 0);
		$errors = Cbx::get(CustomerErrors::class);
		$errors->setMessage(($reason !== null) ? $reason : '');
		self::$error = $errors->getMessage();
		return ($reason === null);
	}

	// ================================================================================================
	// Accounts on the host: registering, passwords, signing in and out
	// ================================================================================================

	/**
	 * @param int $length
	 * @return string Password of defined length
	 * @see Passwords::generate()
	 */
	static function getPassword($length) {
		return Cbx::get(Passwords::class)->generate((int) $length);
	}

	/**
	 * Change the customer and platform user password
	 *
	 * @param int $cbUserId
	 * @param string $newPassword
	 * @return bool $success FALSE with the reason in self::$error
	 * @see Passwords::change()
	 */
	static function changeUserPassword($cbUserId, $newPassword) {
		$success = Cbx::get(Passwords::class)->change(intval($cbUserId), (string) $newPassword);
		$errors = Cbx::get(CustomerErrors::class);
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
		return $success;
	}

	/**
	 * @param ConfigboxUserData $cbUser ConfigBox user record
	 * @param string $passwordClear Password in clear text (leave empty to auto-generate)
	 * @param bool $isSilent An account made on the way (ConfigboxGuestAccount): the host gets silentAccount true and sendHostMail
	 *                       false with the user's data
	 * @return bool|object false on error (the host's reason in self::$error), object holding registration data
	 * @see AccountRegistration::register()
	 */
	static function registerPlatformUser($cbUser, $passwordClear = NULL, $isSilent = false) {
		$registration = Cbx::get(AccountRegistration::class)->register($cbUser, $passwordClear ? (string) $passwordClear : NULL, (bool) $isSilent, (bool) self::$assignGroupsOnCreation);
		$errors = Cbx::get(CustomerErrors::class);
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
		return ($registration !== null) ? $registration : false;
	}

	/**
	 * The mail to somebody the shop made an account for: the address they sign in with and a link to choose their
	 * password. The password is NOT in it; $passwordClear is ignored and kept for callers of before.
	 *
	 * @param ConfigboxUserData $user Configbox user record
	 * @param string $passwordClear Ignored (never sent)
	 * @param bool $isLastingLink The link to choose the password has no end date (ConfigboxPasswordSetup::createLink())
	 * @return bool $success
	 * @see AccountRegistration::sendMail()
	 */
	static function sendRegistrationEmail($user, $passwordClear = '', $isLastingLink = false) {
		$success = Cbx::get(AccountRegistration::class)->sendMail($user, (bool) $isLastingLink);
		$errors = Cbx::get(CustomerErrors::class);
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
		return $success;
	}

	/**
	 * @param int $userId ConfigBox user id
	 * @param string $password Clear text password
	 * @param string $secretKey 2FA secret key (optional)
	 * @return bool $success
	 * @see SignIns::authenticate()
	 */
	static function authenticateUser($userId, $password, $secretKey = '') {
		$id = ($userId == NULL) ? 0 : ((is_scalar($userId) && (int) $userId !== 0) ? (int) $userId : -1);
		return Cbx::get(SignIns::class)->authenticate($id, (string) $password, (string) $secretKey);
	}

	/**
	 * Signs a customer in WITHOUT a password - for the account a request just made or proved otherwise (a
	 * registration in the checkout, an accepted invitation, a punchout session). Not an account with a second
	 * sign-in step, unless $skipSecondStepCheck.
	 *
	 * @param int  $userId ConfigBox user id. An empty one (0, NULL) or one nobody has signs in nobody: FALSE, and the
	 *                     session stays as it was
	 * @param bool $skipSecondStepCheck true only for a sign-in that proves itself another way (punchout)
	 * @return bool $success
	 * @see SignIns::signIn()
	 */
	static function loginUser($userId, $skipSecondStepCheck = false) {
		$id = ($userId == NULL) ? 0 : ((is_scalar($userId) && (int) $userId !== 0) ? (int) $userId : -1);
		return Cbx::get(SignIns::class)->signIn($id, (bool) $skipSecondStepCheck);
	}

	/**
	 * Basically terminates the session for the current user, that's all. Not in the backend.
	 * @see SignIns::signOut()
	 */
	static function logoutUser() {
		Cbx::get(SignIns::class)->signOut();
	}

	/**
	 * That method used by the authentication plugin for Joomla
	 * To check for authentication, use ConfigboxUserHelper::authenticateUser
	 * @param $credentials
	 * @param $options
	 * @param $response
	 * @return bool|null
	 * @see SignIns::onAuthenticate()
	 */
	static function onAuthenticate( $credentials, $options, &$response ) {
		$answer = Cbx::get(SignIns::class)->onAuthenticate((array) $credentials, $response);
		$errors = Cbx::get(CustomerErrors::class);
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
		return $answer;
	}

	/**
	 * Keeps the ConfigBox session's user in step with the PLATFORM's signed-in user. Meant to run at the start of
	 * every storefront request; never in the admin area; once per request unless forced.
	 *
	 * An account its company suspended is signed out, and a page the browser asked for is asked again - that
	 * redirect is made here.
	 *
	 * @param bool $force Run again even if this request already synced
	 * @return int The ConfigBox user id the session acts as afterwards, 0 for a guest with no user yet
	 * @see HostAccountSync::sync()
	 */
	static function syncWithPlatformUser($force = false) {
		$userId = Cbx::get(HostAccountSync::class)->sync((bool) $force);
		$page = Cbx::get(HostAccountSync::class)->getPageToAskAgain();
		if ($page !== null) {
			KenedoPlatform::p()->redirect($page);
		}
		return $userId;
	}

	/**
	 * This method is used by the user plugin for Joomla. It is an event handler, not a method to login someone
	 * @param array $platformUser
	 * @return bool
	 * @see HostAccountSync::onSignIn()
	 */
	static function onLoginUser($platformUser) {
		return Cbx::get(HostAccountSync::class)->onSignIn((array) $platformUser);
	}

	/**
	 * That method used by the user plugin for Joomla
	 * @param array<string, mixed> $platformUser
	 * @param bool $isNew
	 * @param bool $success
	 * @param string $msg
	 * @return bool
	 * @see HostAccountSync::onStored()
	 */
	static function onAfterStoreUser($platformUser, $isNew, $success, $msg) {
		return Cbx::get(HostAccountSync::class)->onStored((array) $platformUser, (bool) $isNew);
	}

	/**
	 * The website deleted an account: its ConfigBox customer record goes - and nothing else. In the back office the
	 * person who deleted the account is told what remains.
	 *
	 * @param array|object $platformUser
	 * @return bool
	 * @see HostAccountSync::onDeleted()
	 */
	static function deleteUser($platformUser) {
		return Cbx::get(HostAccountSync::class)->onDeleted((array) $platformUser);
	}

	/**
	 * Writes the platform's identity onto a ConfigBox user row: the link, the name, the e-mail, and the promotion
	 * from temporary guest to real customer.
	 *
	 * @param int $userId ConfigBox user id
	 * @param int $platformUserId The host's user id
	 * @param string $firstName
	 * @param string $lastName
	 * @param string $email '' to leave the stored addresses alone
	 * @param string $passwordEncoded Whatever KenedoPlatform::getUserPasswordEncoded() gave
	 * @return void
	 * @see HostAccountSync::link()
	 */
	static function linkUserToPlatformUser($userId, $platformUserId, $firstName, $lastName, $email = '', $passwordEncoded = '') {
		Cbx::get(HostAccountSync::class)->link(intval($userId), intval($platformUserId), (string) $firstName, (string) $lastName, (string) $email, (string) $passwordEncoded);
	}

	// ================================================================================================
	// "Signed in as ..."
	// ================================================================================================

	/**
	 * What a Log out button needs (configbox/signout reads data-return and data-busy-label of a .cb-sign-out).
	 *
	 * @return array{label: string, busy: string, return: string}
	 * @see SignedInBar::getSignOutTarget()
	 */
	static function getSignOutTarget() {
		return Cbx::get(SignedInBar::class)->getSignOutTarget();
	}

	/**
	 * "Signed in as ..." with Log out, for the pages of somebody's account.
	 *
	 * @param string $buttonClass The look of Log out; the storefront's pages pass a class of storefront.css
	 * @return string The HTML, '' where nobody is signed in and in the admin area
	 * @see SignedInBar::getHtml()
	 */
	static function getSignedInBarHtml($buttonClass = 'btn btn-outline-secondary btn-sm') {
		return Cbx::get(SignedInBar::class)->getHtml((string) $buttonClass);
	}

	// ================================================================================================
	// What went wrong
	// ================================================================================================

	/**
	 * @param string $error
	 * @see CustomerErrors::add()
	 */
	static function addError($error) {
		$errors = Cbx::get(CustomerErrors::class);
		Cbx::get(CustomerErrors::class)->add((is_scalar($error) || $error instanceof Stringable) ? (string) $error : '');
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
	}

	/**
	 * @param string[] $errors Nothing happens for what is no list or an empty one
	 * @see CustomerErrors::addAll()
	 */
	static function addErrors($errors) {
		if (is_array($errors) && count($errors)) {
			$messages = array();
			foreach ($errors as $error) {
				$messages[] = (is_scalar($error) || $error instanceof Stringable) ? (string) $error : '';
			}
			$service = Cbx::get(CustomerErrors::class);
			Cbx::get(CustomerErrors::class)->addAll($messages);
			self::$errors = $service->getAll();
			self::$error = $service->getMessage();
		}
	}

	/**
	 * @see CustomerErrors::forget()
	 */
	static function resetErrors() {
		$errors = Cbx::get(CustomerErrors::class);
		Cbx::get(CustomerErrors::class)->forget();
		self::$errors = $errors->getAll();
		self::$error = $errors->getMessage();
	}

	/**
	 * @return string[]
	 * @see CustomerErrors::getAll()
	 */
	static function getErrors() {
		return Cbx::get(CustomerErrors::class)->getAll();
	}

	/**
	 * @return string The last error, '' for none
	 * @see CustomerErrors::getLast()
	 */
	static function getError() {
		return Cbx::get(CustomerErrors::class)->getLast();
	}

}
