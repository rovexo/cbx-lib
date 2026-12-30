<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Approvals\OldCallArguments;
use Rovexo\CbxCore\Sales\Approvals\Recipients\AccountPicker;
use Rovexo\CbxCore\Sales\Approvals\Recipients\AccountsOnlyConversion;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ApprovalMailFooter;
use Rovexo\CbxCore\Sales\Approvals\Recipients\KindRecipients;
use Rovexo\CbxCore\Sales\Approvals\Recipients\LegacyAddressLists;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ListWebsiteGroups;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientAccounts;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientListChanges;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientMemory;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientRecords;

/**
 * ConfigboxApprovalRecipients — who decides the store's approvals and is told about them: user
 * ACCOUNTS, nothing else (3.8.285 - groups and e-mail-only addresses are gone).
 *
 * Per kind of approval (ConfigboxApprovals::getStoreTypes()) the store lists accounts; a row "default"
 * stands for every kind that names nobody of its own. Being listed is what lets an account decide
 * (ConfigboxApprovals::mayDecideStore() asks isListed() before the platform's permission), so the
 * lists may name any account of the site.
 *
 * Kept in the Commerce settings store, key `approval_recipients`, as JSON:
 *   {"default": {"users": [12, 40]}, "ai_agent": {"users": [44]}, ...}
 *
 * The website group: an account added to a list is put into the group chosen as "Website group for
 * approvers" (ConfigboxSetupGroups role store_approvers) - it only decides who sees the Approvals menu
 * item. An account taken off every list leaves that group again, when the store had put it there
 * (ConfigboxSetupGroups::isAutomatic()) and it is no quote pricer in the same group. A Super User is
 * put into it only by a Super User (the bulk tool's rule). setConfig() does both.
 *
 * The quote waiting for prices has no fall-back to "default": nobody was told about those before, so
 * nobody is unless the store names somebody for them (Settings › Quotes, ConfigboxQuotePricing).
 *
 * Telling: notify() sends one e-mail per person, built in that person's language and with times in
 * their zone (an account's own language and zone, else the customer record behind the address, else
 * the store's).
 *
 * The platform answers (optional methods, asked through method_exists, so a platform without them
 * simply offers no accounts): getPlatformUsersWithCapability(), getPlatformGroupMemberIds(),
 * getPlatformUserContact(), getPlatformUserIdByEmail(), searchPlatformUsers(), listPlatformGroups().
 *
 * THE FORWARDING CLASS. The work is done by services under src/ (Rovexo\CbxCore\Sales\Approvals\Recipients):
 * each method here hands its arguments on, as loosely typed as it always took them, and answers what the
 * service answers. New code asks the services (Cbx::get(RecipientLists::class), or by constructor inside
 * src/). A store replaces a service with a class of the same name under CbxCustom\ in its customization
 * folder.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/technical/com_configbox_approvals.md
 */
class ConfigboxApprovalRecipients {

	const CBX_FACADE = true;

	const SETTING_KEY = RecipientLists::SETTING_KEY;

	const DEFAULT_ROW = RecipientLists::DEFAULT_ROW;

	/** The kinds that do NOT fall back to the default row when they name nobody. */
	const NO_FALLBACK = RecipientLists::NO_FALLBACK;

	/** The website group listed accounts are put into (ConfigboxSetupGroups role). */
	const GROUP_ROLE = ListWebsiteGroups::APPROVERS_ROLE;

	/** System variable: what the move to accounts only (3.8.285) converted and dropped, until shown. */
	const NOTICE_VAR = AccountsOnlyConversion::NOTICE_VARIABLE;

	// ================================================================================================
	// The setting
	// ================================================================================================

	/**
	 * @return array[] row (default or a kind) => users
	 * @see RecipientLists::getAll()
	 */
	public static function getConfig() {
		return Cbx::get(RecipientLists::class)->getAll();
	}

	/**
	 * Writes the lists, and puts the accounts added into the approvers' website group and takes the
	 * accounts no list names any more out of it.
	 *
	 * @param array[] $config As getConfig() gives it
	 * @see RecipientListChanges::replaceAll()
	 */
	public static function setConfig(array $config) {
		Cbx::get(RecipientListChanges::class)->replaceAll($config);
	}

	/**
	 * @param string $row
	 * @param array  $entry users
	 * @see RecipientListChanges::setRow()
	 */
	public static function setRow($row, array $entry) {
		Cbx::get(RecipientListChanges::class)->setRow(OldCallArguments::toText($row), $entry);
	}

	/**
	 * @param mixed $entry
	 * @return array users (ids, once each)
	 * @see RecipientLists::clean()
	 */
	public static function cleanEntry($entry) {
		return Cbx::get(RecipientLists::class)->clean($entry);
	}

	/**
	 * What a kind uses: its own row, else the default row (except the kinds without a fall-back).
	 *
	 * @param string $type
	 * @return array users, inherited (bool: taken from the default row)
	 * @see RecipientLists::getEffective()
	 */
	public static function getEffectiveEntry($type) {
		return Cbx::get(RecipientLists::class)->getEffective(OldCallArguments::toKey($type));
	}

	/**
	 * @return string[] Every account any list names (ids as strings)
	 * @see RecipientLists::getListedAccountIds()
	 */
	public static function getListedUserIds() {
		return Cbx::get(RecipientLists::class)->getListedAccountIds();
	}

	/**
	 * Whether a list names the account - which lets it decide the store's approvals.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 * @see RecipientLists::isListed()
	 */
	public static function isListed($platformUserId) {
		return Cbx::get(RecipientLists::class)->isListed(OldCallArguments::toId($platformUserId));
	}

	// ================================================================================================
	// The website group
	// ================================================================================================

	/**
	 * The website group a list puts its accounts into: the one chosen in the settings, else the one the
	 * store's setup made - none when the settings chose "None".
	 *
	 * @param string $role store_approvers or pricers
	 * @return int|string 0 for none
	 * @see ListWebsiteGroups::getGroupId()
	 */
	public static function getListGroupId($role) {
		return Cbx::get(ListWebsiteGroups::class)->getGroupId(OldCallArguments::toText($role));
	}

	/**
	 * Puts an account into the website group of a role (store_approvers, pricers), noting it as the
	 * store's doing. A Super User only when a Super User does it.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role
	 * @return bool Whether it is in the group now
	 * @see ListWebsiteGroups::place()
	 */
	public static function placeInGroup($platformUserId, $role) {
		return Cbx::get(ListWebsiteGroups::class)->place(OldCallArguments::toId($platformUserId), OldCallArguments::toText($role));
	}

	/**
	 * Takes an account out of the website group of a role - only when the store had put it there, and
	 * it is not still named for the other role whose group is the same one.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role store_approvers or pricers
	 * @return bool Whether it was taken out
	 * @see ListWebsiteGroups::release()
	 */
	public static function releaseFromGroup($platformUserId, $role) {
		return Cbx::get(ListWebsiteGroups::class)->release(OldCallArguments::toId($platformUserId), OldCallArguments::toText($role));
	}

	/**
	 * After the website group was changed in the settings: everybody listed goes into the new one (the
	 * old group keeps its members - the store does not know what else it is used for).
	 *
	 * @param string $role store_approvers or pricers
	 * @see ListWebsiteGroups::placeAll()
	 */
	public static function placeAllInGroup($role) {
		Cbx::get(ListWebsiteGroups::class)->placeAll(OldCallArguments::toText($role));
	}

	// ================================================================================================
	// Who that is
	// ================================================================================================

	/**
	 * The people told about one kind - one entry per e-mail address.
	 *
	 * @param string $type
	 * @return object[] email, name, platformUserId, canDecide, language, zone
	 * @see KindRecipients::getOf()
	 */
	public static function resolve($type) {
		return Cbx::get(KindRecipients::class)->getOf(OldCallArguments::toKey($type));
	}

	/**
	 * @param string $type
	 * @return string[] The addresses told - for the senders that only need those
	 * @see KindRecipients::getAddresses()
	 */
	public static function getAddresses($type) {
		return Cbx::get(KindRecipients::class)->getAddresses(OldCallArguments::toKey($type));
	}

	/**
	 * @param string $type
	 * @return object[] resolve() entries of people who can decide
	 * @see KindRecipients::getDeciders()
	 */
	public static function getDeciders($type) {
		return Cbx::get(KindRecipients::class)->getDeciders(OldCallArguments::toKey($type));
	}

	/**
	 * A recipient for one account, as notify() takes it - for senders that pick the people themselves
	 * (ConfigboxQuotePricing). null when the account is not there or blocked.
	 *
	 * @param int|string $platformUserId
	 * @return object|null
	 * @see RecipientRecords::ofAccountId()
	 */
	public static function forAccountId($platformUserId) {
		return Cbx::get(RecipientRecords::class)->ofAccountId(OldCallArguments::toId($platformUserId));
	}

	/**
	 * @param int|string $platformUserId
	 * @return object|null id, name, email, username, language ('' = not set), blocked (bool)
	 * @see RecipientAccounts::get()
	 */
	public static function getAccount($platformUserId) {
		return Cbx::get(RecipientAccounts::class)->get(OldCallArguments::toId($platformUserId));
	}

	/**
	 * @param string $email
	 * @return int|string The account with that address, 0 for none
	 * @see RecipientAccounts::findIdByEmail()
	 */
	public static function findAccountIdByEmail($email) {
		return Cbx::get(RecipientAccounts::class)->findIdByEmail(OldCallArguments::toText($email));
	}

	/**
	 * @param int|string $groupId
	 * @return array The group's members (ids)
	 * @see AccountPicker::getGroupMemberIds()
	 */
	public static function getGroupMemberIds($groupId) {
		return Cbx::get(AccountPicker::class)->getGroupMemberIds(OldCallArguments::toId($groupId));
	}

	// ================================================================================================
	// What the picker offers
	// ================================================================================================

	/**
	 * @return object[] The accounts that hold the approvals permission: id, name, email - by name
	 * @see AccountPicker::getDeciderAccounts()
	 */
	public static function getDeciderAccounts() {
		return Cbx::get(AccountPicker::class)->getDeciderAccounts();
	}

	/**
	 * The site's accounts matching a term, for the pickers (Settings › Approvals and › Quotes, the
	 * setup assistant): any account, by name, user name or e-mail address. Where the platform cannot
	 * search its accounts, the ones that may decide approvals or price quotes already, filtered here.
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return array[] value (id), text ("Name (e-mail)") - as the remote Tom Select takes them
	 * @see AccountPicker::search()
	 */
	public static function searchAccounts($term, $limit = 30) {
		return Cbx::get(AccountPicker::class)->search(OldCallArguments::toText($term), ($limit === null || !is_scalar($limit)) ? null : (int) $limit);
	}

	/**
	 * @param int|string $platformUserId
	 * @return string The website groups the account is in, by title ("Registered, Store approvers"); '' where the
	 *                platform cannot say
	 * @see AccountPicker::getGroupsText()
	 */
	public static function getAccountGroupsText($platformUserId) {
		return Cbx::get(AccountPicker::class)->getGroupsText(OldCallArguments::toId($platformUserId));
	}

	/**
	 * @param object $account id, name, email
	 * @return string "Name (e-mail)" - how the pickers and lists show an account
	 * @see AccountPicker::getLabel()
	 */
	public static function getAccountLabel($account) {
		// What is no record has no name and no address, as before
		return is_object($account) ? Cbx::get(AccountPicker::class)->getLabel($account) : '';
	}

	/**
	 * The website groups a group setting offers: every group of the site where the platform lists them
	 * (KenedoPlatform::listPlatformGroups()), else the groups the store's setup made. A group below
	 * another is indented with "— " per level, so the select shows the tree (WordPress roles are flat).
	 *
	 * @return string[] id => title
	 * @see AccountPicker::getGroupChoices()
	 */
	public static function getGroupChoices() {
		return Cbx::get(AccountPicker::class)->getGroupChoices();
	}

	// ================================================================================================
	// Telling them
	// ================================================================================================

	/**
	 * Sends one e-mail per person told about a kind. $send is called once per person with the
	 * language and the time zone switched to theirs, and builds and sends that person's mail - so the
	 * subject, the text and every time in it are theirs.
	 *
	 * @param string   $type
	 * @param callable $send function(object $recipient): bool - whether it went out
	 * @param object[]|null $recipients Others than the kind's (a regional sales manager who decides)
	 * @return int How many went out
	 * @see RecipientNotifications::notify()
	 */
	public static function notify($type, $send, $recipients = null) {

		// What cannot be called fails for each person in turn and is logged for each, as before
		$sender = is_callable($send) ? $send : static function ($recipient) use ($send) {
			return $send($recipient);
		};

		if ($recipients !== null && !is_array($recipients)) {
			$recipients = ($recipients instanceof Traversable) ? iterator_to_array($recipients, false) : (array) $recipients;
		}

		return Cbx::get(RecipientNotifications::class)->notify(OldCallArguments::toKey($type), $sender, $recipients);
	}

	/**
	 * A recipient for a single address (a regional sales manager's) - as notify() takes it.
	 *
	 * @param string $email
	 * @return object
	 * @see RecipientRecords::ofAddress()
	 */
	public static function forAddress($email) {
		return Cbx::get(RecipientRecords::class)->ofAddress(OldCallArguments::toText($email));
	}

	/**
	 * The line every approval e-mail ends with: where to decide, and that somebody may have been
	 * quicker.
	 *
	 * @param object $recipient
	 * @return string
	 * @see ApprovalMailFooter::getFor()
	 */
	public static function getMailFooter($recipient) {
		// What is no record cannot decide, as before
		return Cbx::get(ApprovalMailFooter::class)->getFor(is_object($recipient) ? $recipient : new stdClass());
	}

	/**
	 * @return string The storefront page's absolute address, '' when it has none
	 * @see ApprovalMailFooter::getPageUrl()
	 */
	public static function getPageUrl() {
		return Cbx::get(ApprovalMailFooter::class)->getPageUrl();
	}

	// ================================================================================================
	// From the e-mail lists of before (migrations 3.8.162 and 3.8.285)
	// ================================================================================================

	/**
	 * Turns the e-mail lists the settings had into the setting of 3.8.162 - addresses as they were, the
	 * move to accounts (convertToAccountsOnly(), 3.8.285) then makes accounts of them and says what it
	 * dropped. Does nothing once the store has recipients of the new kind.
	 *
	 * @return array row => {users, emails}, what was written ([] when nothing)
	 * @see AccountsOnlyConversion::importAddressLists()
	 */
	public static function importLegacyLists() {
		return Cbx::get(AccountsOnlyConversion::class)->importAddressLists();
	}

	/**
	 * The move to accounts only (3.8.285): a row's e-mail addresses become the accounts with those
	 * addresses, a row's website groups become their members who may decide approvals. Addresses without
	 * an account (or of a blocked one) are dropped and logged. Everybody listed then goes into the
	 * approvers' website group. Idempotent: a setting without groups and addresses is left as it is.
	 *
	 * @return array converted (email, name, id, row, from: email|group, couldDecide), dropped (addresses)
	 * @see AccountsOnlyConversion::convert()
	 */
	public static function convertToAccountsOnly() {
		return Cbx::get(AccountsOnlyConversion::class)->convert();
	}

	/**
	 * What the move to accounts only did, until it was shown once in Settings › Approvals.
	 *
	 * @return array converted, dropped (see convertToAccountsOnly())
	 * @see AccountsOnlyConversion::getNotice()
	 */
	public static function getConversionNotice() {
		return Cbx::get(AccountsOnlyConversion::class)->getNotice();
	}

	/**
	 * The notice was shown.
	 * @see AccountsOnlyConversion::clearNotice()
	 */
	public static function clearConversionNotice() {
		Cbx::get(AccountsOnlyConversion::class)->clearNotice();
	}

	/**
	 * The settings of before as they read now (settings API, test automation): an e-mail list per old
	 * key is the addresses of its row's accounts.
	 *
	 * @return string[] old key => the row it reads and writes
	 * @see LegacyAddressLists::getKeys()
	 */
	public static function getLegacyKeys() {
		return Cbx::get(LegacyAddressLists::class)->getKeys();
	}

	/**
	 * @param string $legacyKey One of getLegacyKeys()
	 * @return string The addresses of the row's accounts, one per line
	 * @see LegacyAddressLists::get()
	 */
	public static function getLegacyList($legacyKey) {
		return Cbx::get(LegacyAddressLists::class)->get(OldCallArguments::toKey($legacyKey));
	}

	/**
	 * Writes a row from a list of addresses, as the old setting did: each address becomes the account
	 * with that address; an address of no account is dropped (and logged) - only accounts are told.
	 * For the AI agent list, its rows for held agent orders and access for systems follow, as they
	 * always shared it.
	 *
	 * @param string $legacyKey One of getLegacyKeys()
	 * @param string $list Addresses, separated by commas or line breaks
	 * @return string[] The addresses dropped
	 * @see LegacyAddressLists::set()
	 */
	public static function setLegacyList($legacyKey, $list) {
		return Cbx::get(LegacyAddressLists::class)->set(OldCallArguments::toKey($legacyKey), OldCallArguments::toText($list));
	}

	/**
	 * Forget what this request found out.
	 * @see RecipientMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(RecipientMemory::class)->forget();
	}

}
