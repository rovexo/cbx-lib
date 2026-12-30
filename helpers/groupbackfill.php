<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxGroupBackfill — puts the accounts a site already has into the website groups of the
 * store's setup (ConfigboxSetupGroups): run once by migration 3.8.162, and by hand with
 * `configbox:groups:backfill [--dry-run]` (the CLI) or the setup checklist.
 *
 * ONLY WHERE IT IS CERTAIN:
 *
 *   Sales partners    the account works for an approved sales partner
 *   Direct customers  the account is a member of a customer's company, or has a quote, an order or a
 *                     saved address in the shop (as the customer or as the one who raised it), or
 *                     ordered through the shop's own checkout
 *   Approvers         the account is an approver or administrator of a customer's company
 *
 * NEVER TOUCHED: the site's administrators and back-office users (they keep their groups), blocked
 * accounts, and somebody who applied as a sales partner and waits. Groups are only added, never
 * taken away.
 *
 * UNCERTAIN: an account with none of the above - a reader of the website, a newsletter subscriber, an
 * account from before the shop. It is left alone and counted; the setup checklist names how many and
 * the CLI lists them, so somebody who knows can put them where they belong.
 *
 * The last run's outcome is kept in the system variable `groups_backfill_report` (JSON).
 */
class ConfigboxGroupBackfill {

	const REPORT_VAR = 'groups_backfill_report';

	/** @var array[]|null getUnplacedAccounts() without details, per request */
	protected static $unplacedMemo = null;

	/**
	 * What a run would do (or does).
	 *
	 * @param bool $dryRun true: decide only, change nothing
	 * @return array{added: array{partners: int, customers: int, approvers: int}, accounts: list<array{id: int, name: string, email: string, roles: list<string>, why: list<string>}>, uncertain: list<array{id: int, name: string, email: string}>, skipped: int, groupsMissing: list<string>}
	 *         added (role => number), accounts (id, name, email, roles added, why), uncertain
	 *               (id, name, email), skipped (number of back-office and blocked accounts), groupsMissing (titles)
	 */
	public static function run($dryRun = true) {

		$report = array('dryRun' => (bool) $dryRun, 'added' => array(), 'accounts' => array(), 'uncertain' => array(), 'skipped' => 0, 'groupsMissing' => array(), 'ranAt' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'));
		$platform = KenedoPlatform::p();

		if (ConfigboxSetupGroups::isAvailable() == false || !method_exists($platform, 'listPlatformUserIds')) {
			return $report;
		}

		$groups = array();
		foreach (array('partners', 'customers', 'approvers') as $role) {
			$groups[$role] = ConfigboxSetupGroups::getStoredGroupId($role);
			if (!$groups[$role]) {
				$report['groupsMissing'][] = ConfigboxSetupGroups::getTitle($role);
			}
			$report['added'][$role] = 0;
		}

		foreach ((array) $platform->listPlatformUserIds() as $userId) {

			$contact = method_exists($platform, 'getPlatformUserContact') ? $platform->getPlatformUserContact($userId) : null;

			if (!$contact || !empty($contact['blocked']) || (method_exists($platform, 'isPlatformBackOfficeUser') && $platform->isPlatformBackOfficeUser($userId))) {
				$report['skipped']++;
				continue;
			}

			$found = self::classify($userId);

			if ($found === null) {
				$report['uncertain'][] = array('id' => $userId, 'name' => (string) $contact['name'], 'email' => (string) $contact['email']);
				continue;
			}

			$added = array();

			foreach ($found['roles'] as $role) {

				if (empty($groups[$role]) || $platform->isUserInPlatformGroup($userId, $groups[$role])) {
					continue;
				}

				if ($dryRun || $platform->addUserToPlatformGroup($userId, $groups[$role])) {
					if (!$dryRun) {
						// Given by the store, not by hand (ConfigboxSetupGroups::leaveAutomatic()).
						ConfigboxSetupGroups::recordAutomatic($userId, $groups[$role], $role);
					}
					$added[] = $role;
					$report['added'][$role]++;
				}
			}

			if ($added) {
				$report['accounts'][] = array('id' => $userId, 'name' => (string) $contact['name'], 'email' => (string) $contact['email'], 'roles' => $added, 'why' => $found['why']);
			}
		}

		if ($dryRun == false) {
			$stored = $report;
			// The list of names is for the screen of the run; the variable keeps the figures and who is uncertain.
			unset($stored['accounts']);
			$stored['uncertain'] = array_slice($stored['uncertain'], 0, 200);
			ConfigboxSystemVars::setVar(self::REPORT_VAR, json_encode($stored));
		}

		return $report;
	}

	/**
	 * @return array|null The last real run's report (without the list of accounts changed)
	 */
	public static function getLastReport() {
		$report = json_decode((string) ConfigboxSystemVars::getVar(self::REPORT_VAR), true);
		return is_array($report) ? $report : null;
	}

	/**
	 * The accounts of the last run's uncertain list that are STILL in no group of the store - live:
	 * an account put into one of the store's groups since (here, in the setup assistant, or in the
	 * website's user list), blocked, deleted or now working in the back office is no longer listed.
	 *
	 * @param bool $withDetails Add what helps decide (dates, groups, company, country, customer group)
	 * @return array[] each: id, name, email, and with details: username, registered, lastVisit
	 *                 (formatted dates, '' unknown), lastVisitKnown (an empty lastVisit means never),
	 *                 websiteGroups (titles), company, country, customerGroup
	 */
	public static function getUnplacedAccounts($withDetails = false) {

		// The plain list is asked for several times a request (the dashboard's checklist, every step's
		// state in the progress list): made once. forgetUncertain() forgets it.
		if (!$withDetails && self::$unplacedMemo !== null) {
			return self::$unplacedMemo;
		}

		$report = self::getLastReport();

		if (!$report || empty($report['uncertain']) || ConfigboxSetupGroups::isAvailable() == false) {
			return array();
		}

		$platform = KenedoPlatform::p();

		$storeGroups = array();
		foreach (ConfigboxSetupGroups::ROLES as $role) {
			$groupId = ConfigboxSetupGroups::getStoredGroupId($role);
			if ($groupId) {
				$storeGroups[] = (string) $groupId;
			}
		}

		$out = array();

		foreach ($report['uncertain'] as $entry) {

			$userId = isset($entry['id']) ? $entry['id'] : 0;
			$contact = method_exists($platform, 'getPlatformUserContact') ? $platform->getPlatformUserContact($userId) : null;

			if (!$contact || !empty($contact['blocked'])) {
				continue;
			}

			if (method_exists($platform, 'isPlatformBackOfficeUser') && $platform->isPlatformBackOfficeUser($userId)) {
				continue;
			}

			// One read of the account's groups (not one query per group of the store).
			$userGroups = array_map('strval', (array) $platform->getPlatformGroupIdsOfUser($userId));
			if (array_intersect($storeGroups, $userGroups)) {
				continue;
			}

			$account = array('id' => $contact['id'], 'name' => (string) $contact['name'], 'email' => (string) $contact['email']);

			if ($withDetails) {
				$account += self::getAccountDetails($contact);
			}

			$out[] = $account;
		}

		if (!$withDetails) {
			self::$unplacedMemo = $out;
		}

		return $out;
	}

	/**
	 * @param array $contact The host's contact of the account
	 * @return array username, registered, lastVisit, lastVisitKnown, websiteGroups, company, country, customerGroup
	 */
	protected static function getAccountDetails(array $contact) {

		$platform = KenedoPlatform::p();
		$userId = $contact['id'];
		$db = KenedoPlatform::getDb();

		$dates = method_exists($platform, 'getPlatformUserDates') ? (array) $platform->getPlatformUserDates($userId) : array();
		$format = function ($utc) {
			return ($utc === null || $utc === '') ? '' : KenedoTimeHelper::getFormatted($utc, 'date');
		};

		$groups = array();
		foreach ((array) $platform->getPlatformGroupIdsOfUser($userId) as $groupId) {
			$title = (string) $platform->getPlatformGroupTitle($groupId);
			if ($title !== '') {
				$groups[] = $title;
			}
		}

		// The shop's customer record: its customer group, the company and country it was given.
		$db->setPreparedQuery("SELECT u.`group_id`, u.`billing_company_name`, u.`billing_country_id`, g.`title` AS group_title
			FROM `#__cbx_users` AS u
			LEFT JOIN `#__cbx_groups` AS g ON g.`id` = u.`group_id`
			WHERE u.`platform_user_id` = :user AND u.`is_temporary` = 0
			ORDER BY u.`id` DESC", array('user' => (int) $userId));
		$record = $db->loadObject();

		$company = $record ? trim((string) $record->billing_company_name) : '';
		$country = ($record && (int) $record->billing_country_id) ? (string) ConfigboxCountryHelper::getCountryName((int) $record->billing_country_id) : '';

		// A company the person works at, where the record names none.
		if ($company === '') {
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($userId);
			if ($partyId) {
				$employer = ConfigboxCommerce2Company::getCompanyForParty($partyId);
				$company = $employer ? (string) $employer->company_name : '';
			}
		}

		return array(
			'username' => isset($contact['username']) ? (string) $contact['username'] : '',
			'registered' => $format(isset($dates['registered']) ? $dates['registered'] : ''),
			'lastVisit' => $format(isset($dates['lastVisit']) ? $dates['lastVisit'] : ''),
			'lastVisitKnown' => !empty($dates['lastVisitKnown']),
			'websiteGroups' => $groups,
			'company' => $company,
			'country' => $country,
			'customerGroup' => $record ? (string) $record->group_title : '',
		);
	}

	/**
	 * Takes accounts off the stored uncertain list - somebody decided about them (the setup assistant's
	 * assignment). The figures of the run stay as they were.
	 *
	 * @param array $platformUserIds
	 */
	public static function forgetUncertain(array $platformUserIds) {

		self::$unplacedMemo = null;

		$report = self::getLastReport();

		if (!$report || empty($report['uncertain'])) {
			return;
		}

		$drop = array_flip(array_map('strval', $platformUserIds));

		$report['uncertain'] = array_values(array_filter($report['uncertain'], function ($entry) use ($drop) {
			return !isset($drop[(string) (isset($entry['id']) ? $entry['id'] : '')]);
		}));

		ConfigboxSystemVars::setVar(self::REPORT_VAR, json_encode($report));
	}

	/**
	 * @param int|string $platformUserId
	 * @return array|null roles, why - null when nothing certain is known about the account; roles may
	 *                    be empty (an applicant who waits: known, and left alone)
	 */
	public static function classify($platformUserId) {

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);
		$db = KenedoPlatform::getDb();
		$roles = array();
		$why = array();

		if ($partyId) {

			if (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
				return array('roles' => array('partners'), 'why' => array('works for a sales partner'));
			}

			if (ConfigboxCommerce2Partner::getPartnerForParty($partyId)) {
				// Applied as a sales partner and waits, or was declined: the store has not placed them.
				return array('roles' => array(), 'why' => array('sales partner request waiting'));
			}

			$membership = ConfigboxCommerce2Mandate::getMembership($partyId);

			if ($membership) {
				$roles[] = 'customers';
				$why[] = 'member of a company account';
				if (in_array($membership->role, array(ConfigboxCommerce2Mandate::ROLE_APPROVER, ConfigboxCommerce2Mandate::ROLE_ADMIN), true)) {
					$roles[] = 'approvers';
					$why[] = 'approves for the company';
				}
			}

			if (!$roles) {
				$checks = array(
					'has a quote'           => array("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `customer_party_id` = ? OR `author_party_id` = ?", 2),
					'has an order'          => array("SELECT COUNT(*) FROM `#__cbx_order` WHERE `customer_party_id` = ? OR `author_party_id` = ?", 2),
					'has a saved address'   => array("SELECT COUNT(*) FROM `#__cbx_address` WHERE `party_id` = ?", 1),
				);
				foreach ($checks as $reason => $check) {
					$db->setPreparedQuery($check[0], array_fill(0, $check[1], $partyId));
					if ((int) $db->loadResult() > 0) {
						$roles[] = 'customers';
						$why[] = $reason;
						break;
					}
				}
			}
		}

		// The shop's own checkout (orders of the ConfigBox customer record behind the account).
		if (!$roles && ConfigboxUpdateHelper::tableExists('#__cbx_classic_order_records')) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_classic_order_records` AS o INNER JOIN `#__cbx_users` AS u ON u.`id` = o.`user_id` WHERE u.`platform_user_id` = ?", array((int) $platformUserId));
			if ((int) $db->loadResult() > 0) {
				$roles[] = 'customers';
				$why[] = 'ordered in the shop';
			}
		}

		return $roles ? array('roles' => array_values(array_unique($roles)), 'why' => $why) : null;
	}

}
