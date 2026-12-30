<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\TableNames;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * ConfigboxPrivacy - a customer's rights under the GDPR, as the back office and the customer carry them out:
 * a copy of their data (Art. 15 and 20) and the erasure of it on request (Art. 17).
 *
 * NOTHING HERE RUNS BY ITSELF. The store's rule is that customer data stays as it is until a deletion request comes
 * in; anonymise() is a deliberate action of a person in the back office (or of the website's own privacy tool, the
 * Joomla com_privacy plugin), and it always writes a record of itself (#__cbx_privacy_requests).
 *
 * THE SUBJECT. A person can be on file several times: a ConfigBox customer record (#__cbx_users, one or more,
 * all with the same website account), and a Commerce party (#__cbx_party) with its addresses, quotes and orders. A
 * subject is all of them together (getSubjectForCustomer() / getSubjectForParty()); both entry points find the same
 * person through the website account they share.
 *
 * AREAS. What is kept about the person is gathered in areas - the customer record, the Commerce customer, the
 * addresses, quotes, orders, carts, uploaded files, chat conversations, AI agent activity, sign-in and sessions.
 * Each area can collect() what it holds (for the export and for the summary the back office shows) and anonymise()
 * it. A store adds its own areas (or replaces one) with the event onConfigboxPrivacyGetAreas, see getAreas().
 *
 * WHAT IS KEPT. Orders and invoices are business records that tax law makes a store keep (often 6 to 10 years).
 * Orders younger than the setting order_retention_years keep their personal data; older ones are anonymised too.
 * Issued invoice files are never touched here - they leave with the store's own document retention.
 *
 * Events (all by reference where they say so):
 *   onConfigboxPrivacyGetAreas(&$areas)                         add/replace/remove an area (see getAreas())
 *   onConfigboxPrivacyBeforeAnonymise($subject, &$options)      step in before anything changes; throw to stop
 *   onConfigboxPrivacyAfterAnonymise($subject, $summary)        the store's own tables, a CRM, a mail to the DPO
 *   onConfigboxPrivacyBeforeExport($subject, &$data, &$files)   add to or remove from the download
 *
 * @see ConfigboxStaffAudit the record of who did it
 * @see docs/customization/com_configbox_privacy_tools.md
 * @see docs/admin-guide/settings/data-protection-gdpr.md
 */
class ConfigboxPrivacy {

	/** What replaces a name, as stored (data, not interface text: the same in every language). */
	const ANONYMOUS_NAME = 'Anonymised';

	/** The domain of the e-mail addresses that replace a customer's: reserved, it can never receive mail. */
	const ANONYMOUS_EMAIL_DOMAIN = 'anonymised.invalid';

	const KIND_ERASURE = 'erasure';
	const KIND_EXPORT = 'export';

	// =================================================================================================================
	// The subject
	// =================================================================================================================

	/**
	 * The person behind a ConfigBox customer record.
	 *
	 * @param int $cbUserId
	 * @return array|null cbUserIds int[], platformUserId int, partyIds int[], label string; null when there is none
	 */
	public static function getSubjectForCustomer($cbUserId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `platform_user_id` FROM `#__cbx_users` WHERE `id` = ".(int) $cbUserId);
		$row = $db->loadAssoc();

		if (!$row) {
			return null;
		}

		$platformUserId = (int) $row['platform_user_id'];

		return self::buildSubject($platformUserId, array((int) $row['id']), array());
	}

	/**
	 * The person behind a Commerce customer (party).
	 *
	 * @param int $partyId
	 * @return array|null see getSubjectForCustomer()
	 */
	public static function getSubjectForParty($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `platform_user_id`, `kind` FROM `#__cbx_party` WHERE `id` = ".(int) $partyId);
		$row = $db->loadAssoc();

		if (!$row) {
			return null;
		}

		return self::buildSubject((int) $row['platform_user_id'], array(), array((int) $row['id']));
	}

	/**
	 * The person behind a website account.
	 *
	 * @param int $platformUserId
	 * @return array|null see getSubjectForCustomer()
	 */
	public static function getSubjectForPlatformUser($platformUserId) {

		if ((int) $platformUserId === 0) {
			return null;
		}

		$subject = self::buildSubject((int) $platformUserId, array(), array());

		return ($subject['cbUserIds'] || $subject['partyIds']) ? $subject : null;
	}

	/**
	 * The person behind an e-mail address, for a request of somebody without a website account (a guest who
	 * ordered): customer records with it as billing address, Commerce customers with it as e-mail.
	 *
	 * @param string $email
	 * @return array|null see getSubjectForCustomer()
	 */
	public static function getSubjectForEmail($email) {

		$email = trim((string) $email);

		if ($email === '' || strpos($email, '@') === false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_users` WHERE `billing_email` = :email", array('email' => $email));
		$cbUserIds = array_map('intval', (array) $db->loadResultList());

		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email AND `kind` = 'person'", array('email' => $email));
		$partyIds = array_map('intval', (array) $db->loadResultList());

		if (!$cbUserIds && !$partyIds) {
			return null;
		}

		return self::buildSubject(0, $cbUserIds, $partyIds);
	}

	/**
	 * @param int   $platformUserId
	 * @param int[] $cbUserIds
	 * @param int[] $partyIds
	 * @return array
	 */
	protected static function buildSubject($platformUserId, array $cbUserIds, array $partyIds) {

		$db = KenedoPlatform::getDb();

		if ($platformUserId > 0) {
			$db->setQuery("SELECT `id` FROM `#__cbx_users` WHERE `platform_user_id` = ".(int) $platformUserId);
			$cbUserIds = array_merge($cbUserIds, array_map('intval', (array) $db->loadResultList()));

			$db->setQuery("SELECT `id` FROM `#__cbx_party` WHERE `platform_user_id` = ".(int) $platformUserId);
			$partyIds = array_merge($partyIds, array_map('intval', (array) $db->loadResultList()));
		}

		$cbUserIds = array_values(array_unique(array_filter($cbUserIds)));
		$partyIds = array_values(array_unique(array_filter($partyIds)));

		$subject = array(
			'platformUserId' => (int) $platformUserId,
			'cbUserIds'      => $cbUserIds,
			'partyIds'       => $partyIds,
			'label'          => '',
		);

		$subject['label'] = self::getSubjectLabel($subject);

		return $subject;
	}

	/**
	 * A name for the subject, for the back office's confirmation only - never stored in a record of the request.
	 *
	 * @param array $subject
	 * @return string
	 */
	public static function getSubjectLabel($subject) {

		$db = KenedoPlatform::getDb();

		foreach ($subject['cbUserIds'] as $id) {
			$db->setQuery("SELECT CONCAT_WS(' ', `billing_first_name`, `billing_last_name`), `billing_email` FROM `#__cbx_users` WHERE `id` = ".(int) $id);
			$row = $db->loadRow();
			if ($row && trim($row[0].$row[1]) !== '') {
				return trim(trim($row[0]).' '.($row[1] ? '<'.$row[1].'>' : ''));
			}
		}

		foreach ($subject['partyIds'] as $id) {
			$db->setQuery("SELECT COALESCE(NULLIF(`display_name`, ''), CONCAT_WS(' ', `first_name`, `last_name`)), `email` FROM `#__cbx_party` WHERE `id` = ".(int) $id);
			$row = $db->loadRow();
			if ($row && trim($row[0].$row[1]) !== '') {
				return trim(trim($row[0]).' '.($row[1] ? '<'.$row[1].'>' : ''));
			}
		}

		return '';
	}

	// =================================================================================================================
	// The areas
	// =================================================================================================================

	/**
	 * What is kept about a person, by area. Each area is an array:
	 *   label     string   what the back office calls it
	 *   collect   callable function(array $subject): array('rows' => array[], 'files' => string[] absolute paths)
	 *   anonymise callable function(array $subject, array $options): array('changed' => int, 'kept' => int, 'note' => string)
	 *
	 * A store adds an area for its own tables with onConfigboxPrivacyGetAreas(&$areas): $areas['my_area'] = array(...).
	 *
	 * @return array[]
	 */
	public static function getAreas() {

		$areas = array(
			'customer'  => array('label' => KText::_('PRIVACY_AREA_CUSTOMER', 'Customer record'), 'collect' => array(static::class, 'collectCustomer'), 'anonymise' => array(static::class, 'anonymiseCustomer')),
			'party'     => array('label' => KText::_('PRIVACY_AREA_PARTY', 'Commerce customer'), 'collect' => array(static::class, 'collectParty'), 'anonymise' => array(static::class, 'anonymiseParty')),
			'addresses' => array('label' => KText::_('PRIVACY_AREA_ADDRESSES', 'Addresses'), 'collect' => array(static::class, 'collectAddresses'), 'anonymise' => array(static::class, 'anonymiseAddresses')),
			'quotes'    => array('label' => KText::_('PRIVACY_AREA_QUOTES', 'Quotes'), 'collect' => array(static::class, 'collectQuotes'), 'anonymise' => array(static::class, 'anonymiseQuotes')),
			'orders'    => array('label' => KText::_('PRIVACY_AREA_ORDERS', 'Orders'), 'collect' => array(static::class, 'collectOrders'), 'anonymise' => array(static::class, 'anonymiseOrders')),
			'classic_orders' => array('label' => KText::_('PRIVACY_AREA_CLASSIC_ORDERS', 'Orders of the classic checkout'), 'collect' => array(static::class, 'collectClassicOrders'), 'anonymise' => array(static::class, 'anonymiseClassicOrders')),
			'uploads'   => array('label' => KText::_('PRIVACY_AREA_UPLOADS', 'Uploaded files'), 'collect' => array(static::class, 'collectUploads'), 'anonymise' => array(static::class, 'anonymiseUploads')),
			'carts'     => array('label' => KText::_('PRIVACY_AREA_CARTS', 'Carts and saved carts'), 'collect' => array(static::class, 'collectCarts'), 'anonymise' => array(static::class, 'anonymiseCarts')),
			'chat'      => array('label' => KText::_('PRIVACY_AREA_CHAT', 'Conversations with the AI assistant'), 'collect' => array(static::class, 'collectChat'), 'anonymise' => array(static::class, 'anonymiseChat')),
			'agentlog'  => array('label' => KText::_('PRIVACY_AREA_AGENTLOG', 'AI agent activity'), 'collect' => array(static::class, 'collectAgentLog'), 'anonymise' => array(static::class, 'anonymiseAgentLog')),
			'access'    => array('label' => KText::_('PRIVACY_AREA_ACCESS', 'Sign-in, connections and sessions'), 'collect' => array(static::class, 'collectAccess'), 'anonymise' => array(static::class, 'anonymiseAccess')),
			'legal'     => array('label' => KText::_('PRIVACY_AREA_LEGAL', 'Accepted terms, withdrawals and newsletter consent'), 'collect' => array('ConfigboxLegalAcceptance', 'collectForPrivacy'), 'anonymise' => array('ConfigboxLegalAcceptance', 'anonymiseForPrivacy')),
			'refunds'   => array('label' => KText::_('PRIVACY_AREA_REFUNDS', 'Invoices, refunds and credit notes'), 'collect' => array('ConfigboxOrderRefund', 'collectForPrivacy'), 'anonymise' => array('ConfigboxOrderRefund', 'anonymiseForPrivacy')),
			'tracking'  => array('label' => KText::_('PRIVACY_AREA_TRACKING', 'Conversion tracking'), 'collect' => array('ConfigboxTracking', 'collectForPrivacy'), 'anonymise' => array('ConfigboxTracking', 'anonymiseForPrivacy')),
		);

		KenedoObserver::triggerEvent('onConfigboxPrivacyGetAreas', array(&$areas));

		return $areas;
	}

	/**
	 * How much each area holds about the subject - for the card on the customer screen and the notice when a website
	 * account is deleted.
	 *
	 * @param array $subject
	 * @return array[] area key => array(label, count)
	 */
	public static function getInventory($subject) {

		$inventory = array();

		foreach (self::getAreas() as $key => $area) {
			try {
				$collected = call_user_func($area['collect'], $subject);
				$count = count(isset($collected['rows']) ? $collected['rows'] : array());
			}
			catch (Throwable $e) {
				KLog::log('Privacy inventory: area "'.$key.'" failed: '.$e->getMessage(), 'error');
				$count = 0;
			}
			$inventory[$key] = array('label' => $area['label'], 'count' => $count);
		}

		return $inventory;
	}

	// =================================================================================================================
	// Erasure
	// =================================================================================================================

	/**
	 * Anonymises everything kept about the subject, area by area, keeping orders within the statutory retention
	 * period. Writes the record of the request and the staff activity row.
	 *
	 * @param array $subject From getSubjectForCustomer() / getSubjectForParty()
	 * @param array $options channel (backoffice, website-privacy-tool, cli, ...), reference (the request's number in
	 *                       the store's own records, optional - never personal data)
	 * @return array summary: area key => array(label, changed, kept, note); 'request_id' => int
	 * @throws Exception when a store's observer stops it
	 */
	public static function anonymise($subject, $options = array()) {

		$options += array(
			'channel'   => 'backoffice',
			'reference' => '',
		);

		$options['retentionCutoff'] = self::getOrderRetentionCutoff();

		KenedoObserver::triggerEvent('onConfigboxPrivacyBeforeAnonymise', array($subject, &$options));

		$summary = array();

		foreach (self::getAreas() as $key => $area) {

			if (empty($area['anonymise'])) {
				continue;
			}

			try {
				$result = (array) call_user_func($area['anonymise'], $subject, $options);
			}
			catch (Throwable $e) {
				KLog::log('Anonymising area "'.$key.'" failed: '.$e->getMessage()."\n".$e->getTraceAsString(), 'error');
				$result = array('changed' => 0, 'kept' => 0, 'note' => 'failed', 'failed' => true);
			}

			$summary[$key] = array(
				'label'   => $area['label'],
				'changed' => isset($result['changed']) ? (int) $result['changed'] : 0,
				'kept'    => isset($result['kept']) ? (int) $result['kept'] : 0,
				'note'    => isset($result['note']) ? (string) $result['note'] : '',
				'failed'  => !empty($result['failed']),
			);

		}

		$requestId = self::recordRequest(self::KIND_ERASURE, $subject, $options, $summary);

		foreach ($subject['cbUserIds'] as $id) {
			ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_ANONYMISE, 'customer', $id, $options['channel'], 'privacy request #'.$requestId);
		}
		foreach ($subject['partyIds'] as $id) {
			ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_ANONYMISE, 'party', $id, $options['channel'], 'privacy request #'.$requestId);
		}

		foreach ($subject['cbUserIds'] as $id) {
			if (method_exists('ConfigboxUserHelper', 'resetUserCache')) {
				ConfigboxUserHelper::resetUserCache($id);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxPrivacyAfterAnonymise', array($subject, $summary));

		$summary['request_id'] = $requestId;

		return $summary;
	}

	/**
	 * The result of anonymise() in a sentence or two, for the message after the action.
	 *
	 * @param array $summary
	 * @return string
	 */
	public static function describeSummary($summary) {

		$changed = array();
		$kept = array();
		$failed = array();

		foreach ($summary as $key => $item) {
			if (!is_array($item)) {
				continue;
			}
			if (!empty($item['failed'])) {
				$failed[] = $item['label'];
			}
			if ($item['changed'] > 0) {
				$changed[] = $item['label'].' ('.$item['changed'].')';
			}
			if ($item['kept'] > 0) {
				$kept[] = $item['label'].' ('.$item['kept'].')';
			}
		}

		$text = KText::_('PRIVACY_ANONYMISED_DONE', 'The customer is anonymised.');

		if ($changed) {
			$text .= ' '.sprintf(KText::_('PRIVACY_ANONYMISED_CHANGED', 'Anonymised or removed: %s.'), implode(', ', $changed));
		}
		if ($kept) {
			$text .= ' '.sprintf(KText::_('PRIVACY_ANONYMISED_KEPT', 'Kept for the statutory retention period: %s.'), implode(', ', $kept));
		}
		if ($failed) {
			$text .= ' '.sprintf(KText::_('PRIVACY_ANONYMISED_FAILED_AREAS', 'Could not be finished, see the error log: %s.'), implode(', ', $failed));
		}

		return $text;
	}

	/**
	 * The date before which an order counts as out of its retention period ('' when orders are kept for good).
	 *
	 * @return string Y-m-d H:i:s (UTC) or ''
	 */
	public static function getOrderRetentionCutoff() {

		$years = (int) CbSettings::getInstance()->get('order_retention_years', 10);

		if ($years <= 0) {
			return '';
		}

		return gmdate('Y-m-d H:i:s', strtotime('-'.$years.' years'));
	}

	/**
	 * @param int $id
	 * @return string The address that replaces a customer's e-mail address: unique, and undeliverable
	 */
	public static function getAnonymousEmail($id) {
		return 'anonymised-'.(int) $id.'@'.self::ANONYMOUS_EMAIL_DOMAIN;
	}

	/**
	 * The record that the request was carried out: what kind, when, by whom, how it came in, and counts per area.
	 * No personal data of the customer.
	 *
	 * @param string $kind
	 * @param array  $subject
	 * @param array  $options
	 * @param array  $summary
	 * @return int
	 */
	protected static function recordRequest($kind, $subject, $options, $summary) {

		$counts = array();
		foreach ($summary as $key => $item) {
			$counts[$key] = array('changed' => $item['changed'], 'kept' => $item['kept'], 'failed' => $item['failed']);
		}

		// A customer's own download is theirs (the website's account); everything else is done by the team, whose
		// account is the back-office user (on Magento the admin user, not the storefront customer).
		if ((string) $options['channel'] === 'customer') {
			$staffUserId = (int) KenedoPlatform::p()->getUserId();
			$staffName = $staffUserId ? (string) KenedoPlatform::p()->getUserFullName($staffUserId) : '';
		}
		else {
			$staffUserId = ConfigboxBackOfficeAccounts::getCurrentUserId();
			$staffName = $staffUserId ? ConfigboxBackOfficeAccounts::getFullName($staffUserId) : '';
		}

		$row = (object) array(
			'kind'            => $kind,
			'channel'         => mb_substr((string) $options['channel'], 0, 24),
			'cb_user_id'      => $subject['cbUserIds'] ? $subject['cbUserIds'][0] : null,
			'party_id'        => $subject['partyIds'] ? $subject['partyIds'][0] : null,
			'done_at'         => gmdate('Y-m-d H:i:s'),
			'done_by_user_id' => $staffUserId ?: null,
			'done_by_name'    => $staffUserId ? mb_substr($staffName, 0, 190) : null,
			'reference'       => ((string) $options['reference'] !== '') ? mb_substr((string) $options['reference'], 0, 190) : null,
			'summary'         => json_encode(array('areas' => $counts, 'cbUserIds' => $subject['cbUserIds'], 'partyIds' => $subject['partyIds'])),
		);

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__cbx_privacy_requests', $row, 'id');

		return (int) $row->id;
	}

	/** Hours between two downloads a customer makes of their own data (system variable privacy_download_interval_hours, 0 = no wait) */
	const CUSTOMER_DOWNLOAD_HOURS = 24;

	/**
	 * When the customer may download their own data again: their last download in the customer area
	 * (#__cbx_privacy_requests, kind export, channel customer) plus the interval. null while they may.
	 *
	 * @param int $cbUserId
	 * @return array|null array('last' => UTC datetime, 'next' => UTC datetime), null when a download is allowed now
	 */
	public static function getCustomerDownloadWait($cbUserId) {
		$stored = trim((string) ConfigboxSystemVars::getVar('privacy_download_interval_hours'));
		$hours = ($stored !== '' && is_numeric($stored)) ? (float) $stored : (float) self::CUSTOMER_DOWNLOAD_HOURS;
		if ($hours <= 0 || (int) $cbUserId === 0) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT MAX(`done_at`) FROM `#__cbx_privacy_requests` WHERE `kind` = :kind AND `channel` = 'customer' AND `cb_user_id` = :id",
			array('kind' => self::KIND_EXPORT, 'id' => (int) $cbUserId));
		$last = (string) $db->loadResult();
		if ($last === '') {
			return null;
		}
		$next = gmdate('Y-m-d H:i:s', strtotime($last.' UTC') + (int) round($hours * 3600));
		return ($next > gmdate('Y-m-d H:i:s')) ? array('last' => $last, 'next' => $next) : null;
	}

	/**
	 * "You downloaded your data today at 10:56. You can download it again from 22 Dec 2026, 10:56."
	 *
	 * @param array $wait getCustomerDownloadWait()'s answer
	 * @return string
	 */
	public static function describeCustomerDownloadWait($wait) {
		$last = KenedoTimeHelper::getFormatted($wait['last'], '');
		$next = KenedoTimeHelper::getFormatted($wait['next'], '');
		return sprintf(KText::_('PRIVACY_YOURDATA_DOWNLOADED_RECENTLY', 'You downloaded your data on %1$s. You can download it again from %2$s.'), $last, $next);
	}

	/**
	 * The data protection requests carried out for a subject, newest first.
	 *
	 * @param array $subject
	 * @return object[]
	 */
	public static function getRequests($subject) {

		$conditions = array();
		if ($subject['cbUserIds']) {
			$conditions[] = "`cb_user_id` IN (".implode(',', $subject['cbUserIds']).")";
		}
		if ($subject['partyIds']) {
			$conditions[] = "`party_id` IN (".implode(',', $subject['partyIds']).")";
		}
		if (!$conditions) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_privacy_requests` WHERE ".implode(' OR ', $conditions)." ORDER BY `id` DESC");

		return (array) $db->loadObjectList();
	}

	// =================================================================================================================
	// Export
	// =================================================================================================================

	/**
	 * Builds the download: a ZIP with data.json (every area's rows) and the uploaded files under files/.
	 *
	 * @param array  $subject
	 * @param string $channel backoffice or customer
	 * @return string Path of the ZIP in the temp folder - the caller sends and removes it
	 * @throws Exception when no ZIP can be written
	 */
	public static function buildExport($subject, $channel = 'backoffice') {

		if (class_exists('ZipArchive') == false) {
			throw new Exception('The PHP extension zip is needed for the data download.');
		}

		$data = array(
			'generated_at' => gmdate('c'),
			'store'        => (string) KenedoPlatform::p()->getUrlBase(),
			'about'        => KText::_('PRIVACY_EXPORT_ABOUT', 'A copy of the personal data this store keeps about you, by area. Uploaded files are in the folder files.'),
			'areas'        => array(),
		);

		$files = array();

		foreach (self::getAreas() as $key => $area) {
			try {
				$collected = (array) call_user_func($area['collect'], $subject);
			}
			catch (Throwable $e) {
				KLog::log('Privacy export: area "'.$key.'" failed: '.$e->getMessage(), 'error');
				$collected = array('rows' => array(), 'files' => array());
			}
			$data['areas'][$key] = array(
				'label' => $area['label'],
				'rows'  => isset($collected['rows']) ? array_values((array) $collected['rows']) : array(),
			);
			foreach ((array) (isset($collected['files']) ? $collected['files'] : array()) as $path) {
				if (is_string($path) && is_file($path)) {
					$files[basename($path)] = $path;
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxPrivacyBeforeExport', array($subject, &$data, &$files));

		$dir = KenedoPlatform::p()->getTmpPath();
		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		$path = $dir.'/cbx-data-export-'.bin2hex(random_bytes(8)).'.zip';

		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new Exception('The data download could not be written.');
		}

		$zip->addFromString('data.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));

		foreach ($files as $name => $file) {
			$zip->addFile($file, 'files/'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $name));
		}

		$zip->close();

		$requestSummary = array();
		foreach ($data['areas'] as $key => $area) {
			$requestSummary[$key] = array('changed' => 0, 'kept' => count($area['rows']), 'failed' => false);
		}
		self::recordRequest(self::KIND_EXPORT, $subject, array('channel' => $channel, 'reference' => ''), $requestSummary);

		// The staff activity log is about the team: a customer downloading their own data is in the request record only.
		if ($channel !== 'customer') {
			foreach ($subject['cbUserIds'] as $id) {
				ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EXPORT, 'customer', $id, $channel);
			}
			foreach ($subject['partyIds'] as $id) {
				ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EXPORT, 'party', $id, $channel);
			}
		}

		return $path;
	}

	/**
	 * Sends a built ZIP to the browser and removes it. The task ends here (Kernel::endTask()): the call does not
	 * come back.
	 *
	 * @param string $path
	 */
	public static function sendExport($path) {

		$fileName = 'personal-data-'.gmdate('Y-m-d').'.zip';

		$response = Cbx::get(Responses::class)->file($path, $fileName, 'application/zip')
			->setHeader('Content-Length', (string) filesize($path))
			->setHeader('Cache-Control', 'private, no-store')
			->setHeader('X-Content-Type-Options', 'nosniff')
			->setTemporary(true);

		Cbx::get(Kernel::class)->endTask($response);
	}

	// =================================================================================================================
	// Area: customer record (#__cbx_users)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return array
	 */
	public static function collectCustomer($subject) {

		$rows = array();
		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		foreach ($subject['cbUserIds'] as $id) {
			$record = $model->getRecord($id);
			if (!$record) {
				continue;
			}
			$row = self::toArray($record);
			unset($row['password']);
			$rows[] = $row;
		}

		return array('rows' => $rows, 'files' => array());
	}

	/**
	 * Names, addresses, e-mail, phone, VAT ID and the store's own customer fields (every text property of the model,
	 * so a store's own fields go too); the link to the website account and the password are cleared.
	 *
	 * @param array $subject
	 * @param array $options
	 * @return array
	 */
	public static function anonymiseCustomer($subject, $options) {

		if (!$subject['cbUserIds']) {
			return array('changed' => 0);
		}

		$db = KenedoPlatform::getDb();
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_users');
		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		// Text columns the form knows (the store's own fields included) plus the fixed set of the record.
		$clear = array();
		foreach ($model->getProperties() as $name => $property) {
			$type = (string) $property->getPropertyDefinition('type');
			if (in_array($type, array('string', 'phone', 'textarea'), true) && isset($columns[$name])) {
				$clear[$name] = true;
			}
		}
		foreach (array('billing_company_name', 'billing_first_name', 'billing_last_name', 'billing_address_line_1', 'billing_address_line_2', 'billing_postal_code', 'billing_city', 'billing_phone',
			'shipping_company_name', 'shipping_first_name', 'shipping_last_name', 'shipping_address_line_1', 'shipping_address_line_2', 'shipping_postal_code', 'shipping_city', 'shipping_phone',
			'vat_number', 'password') as $name) {
			if (isset($columns[$name])) {
				$clear[$name] = true;
			}
		}

		$keep = array('id', 'platform_user_id', 'group_id', 'language_tag', 'billing_email', 'shipping_email', 'is_temporary', 'created');
		foreach ($keep as $name) {
			unset($clear[$name]);
		}

		$changed = 0;

		foreach ($subject['cbUserIds'] as $id) {

			$sets = array();
			foreach (array_keys($clear) as $name) {
				$sets[] = "`".$name."` = ''";
			}
			foreach (array('billing_first_name', 'shipping_first_name') as $name) {
				if (isset($columns[$name])) {
					$sets[] = "`".$name."` = '".$db->getEscaped(self::ANONYMOUS_NAME)."'";
				}
			}
			foreach (array('billing_email', 'shipping_email') as $name) {
				if (isset($columns[$name])) {
					$sets[] = "`".$name."` = '".$db->getEscaped(self::getAnonymousEmail($id))."'";
				}
			}
			if (isset($columns['platform_user_id'])) {
				$sets[] = "`platform_user_id` = 0";
			}

			$db->setQuery("UPDATE `#__cbx_users` SET ".implode(', ', $sets)." WHERE `id` = ".(int) $id);
			$db->query();
			$changed++;

		}

		return array('changed' => $changed);
	}

	// =================================================================================================================
	// Area: Commerce customer (#__cbx_party)
	// =================================================================================================================

	public static function collectParty($subject) {

		$rows = array();

		foreach ($subject['partyIds'] as $id) {
			try {
				$record = KenedoModel::getModel('ConfigboxModelParty')->getRecord($id);
			}
			catch (Throwable $e) {
				$record = null;
			}
			if ($record) {
				$rows[] = self::toArray($record);
			}
		}

		return array('rows' => $rows, 'files' => array());
	}

	public static function anonymiseParty($subject, $options) {

		$db = KenedoPlatform::getDb();
		$changed = 0;

		foreach ($subject['partyIds'] as $id) {
			$db->setPreparedQuery("UPDATE `#__cbx_party` SET `display_name` = :name, `first_name` = NULL, `last_name` = NULL, `email` = :email, `phone` = NULL,
				`tax_id` = NULL, `tax_id_type` = NULL, `buyer_company_name` = NULL, `buyer_reference` = NULL, `custom_fields` = NULL, `platform_user_id` = NULL,
				`is_anonymous` = '1', `updated_at` = UTC_TIMESTAMP()
				WHERE `id` = :id AND `kind` = 'person'", array('name' => self::ANONYMOUS_NAME, 'email' => self::getAnonymousEmail($id), 'id' => (int) $id));
			$db->query();
			$changed += (int) $db->getAffectedRows();
		}

		// A company is the business's data, not the person's: kept, with its contact fields. The person's link to it
		// (party relationship) stays too - it says nothing more than the anonymised party.
		return array('changed' => $changed);
	}

	// =================================================================================================================
	// Area: addresses (#__cbx_address)
	// =================================================================================================================

	public static function collectAddresses($subject) {

		if (!$subject['partyIds']) {
			return array('rows' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_address` WHERE `party_id` IN (".implode(',', $subject['partyIds']).") ORDER BY `id`");

		return array('rows' => (array) $db->loadAssocList());
	}

	/**
	 * Everything but the country and region, which tax reports may still need.
	 */
	public static function anonymiseAddresses($subject, $options) {

		if (!$subject['partyIds']) {
			return array('changed' => 0);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_address` SET `label` = '', `recipient_name` = :name, `organization` = '', `phone` = '', `email` = '', `line1` = '', `line2` = '',
			`city` = '', `postal_code` = '', `tax_id` = '', `tax_id_type` = '', `tax_id_validation_ref` = NULL, `custom_fields` = NULL, `updated_at` = UTC_TIMESTAMP()
			WHERE `party_id` IN (".implode(',', $subject['partyIds']).")", array('name' => self::ANONYMOUS_NAME));
		$db->query();

		return array('changed' => (int) $db->getAffectedRows());
	}

	// =================================================================================================================
	// Area: quotes (#__cbx_quote)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return int[]
	 */
	protected static function getQuoteIds($subject) {

		if (!$subject['partyIds']) {
			return array();
		}

		$ids = implode(',', $subject['partyIds']);
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_quote` WHERE `customer_party_id` IN (".$ids.") OR `author_party_id` IN (".$ids.") ORDER BY `id`");

		return array_map('intval', (array) $db->loadResultList());
	}

	public static function collectQuotes($subject) {

		$quoteIds = self::getQuoteIds($subject);

		if (!$quoteIds) {
			return array('rows' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` IN (".implode(',', $quoteIds).") ORDER BY `id`");
		$quotes = (array) $db->loadAssocList();

		foreach ($quotes as &$quote) {
			// What the store wrote for itself about the customer stays out of the customer's copy (Art. 15 (4)).
			unset($quote['internal_note'], $quote['internal_note_updated_by_user_id'], $quote['internal_note_in_back_office'], $quote['internal_note_updated_at']);
			$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quote['id']);
			$quote['lines'] = (array) self::loadAssocListSafely($db);
		}

		return array('rows' => $quotes);
	}

	/**
	 * The address snapshots, the customer's reference and note, the messages and the store's note. A quote that became an order keeps
	 * its numbers and lines; the order has its own copy of the addresses.
	 */
	public static function anonymiseQuotes($subject, $options) {

		$quoteIds = self::getQuoteIds($subject);

		if (!$quoteIds) {
			return array('changed' => 0);
		}

		$db = KenedoPlatform::getDb();
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_quote');
		$sets = array();
		foreach (array('billing_address_snapshot', 'shipping_address_snapshot', 'customer_reference', 'buyer_note', 'store_message', 'internal_note') as $name) {
			if (isset($columns[$name])) {
				$sets[] = "`".$name."` = NULL";
			}
		}

		$db->setQuery("UPDATE `#__cbx_quote` SET ".implode(', ', $sets)." WHERE `id` IN (".implode(',', $quoteIds).")");
		$db->query();
		$changed = (int) $db->getAffectedRows();

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote_revision', 'store_message')) {
			$db->setQuery("UPDATE `#__cbx_quote_revision` SET `store_message` = NULL WHERE `quote_id` IN (".implode(',', $quoteIds).")");
			$db->query();
		}

		return array('changed' => $changed);
	}

	// =================================================================================================================
	// Area: orders (#__cbx_order)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return array[] id, created_at
	 */
	protected static function getOrderRows($subject) {

		if (!$subject['partyIds']) {
			return array();
		}

		$ids = implode(',', $subject['partyIds']);
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `created_at` FROM `#__cbx_order` WHERE `customer_party_id` IN (".$ids.") OR `author_party_id` IN (".$ids.") ORDER BY `id`");

		return (array) $db->loadAssocList();
	}

	public static function collectOrders($subject) {

		$orders = self::getOrderRows($subject);

		if (!$orders) {
			return array('rows' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` IN (".implode(',', array_map('intval', array_column($orders, 'id'))).") ORDER BY `id`");
		$rows = (array) $db->loadAssocList();

		foreach ($rows as &$row) {
			unset($row['internal_note'], $row['internal_note_updated_by_user_id'], $row['internal_note_in_back_office'], $row['internal_note_updated_at']);
			$db->setQuery("SELECT * FROM `#__cbx_order_line` WHERE `order_id` = ".(int) $row['id']);
			$row['lines'] = (array) self::loadAssocListSafely($db);
			if (ConfigboxUpdateHelper::tableExists('#__cbx_shipments')) {
				$db->setQuery("SELECT `carrier`, `tracking_number`, `status`, `created_at` FROM `#__cbx_shipments` WHERE `order_id` = ".(int) $row['id']);
				$row['shipments'] = (array) self::loadAssocListSafely($db);
			}
		}

		return array('rows' => $rows);
	}

	/**
	 * Orders are business records: within the retention period (order_retention_years) they stay as they are. Older
	 * ones lose the address snapshots, the customer's reference and note; numbers, amounts and taxes stay.
	 */
	public static function anonymiseOrders($subject, $options) {

		$orders = self::getOrderRows($subject);
		$cutoff = (string) $options['retentionCutoff'];

		$old = array();
		$kept = 0;

		foreach ($orders as $order) {
			if ($cutoff !== '' && $order['created_at'] !== null && $order['created_at'] < $cutoff) {
				$old[] = (int) $order['id'];
			}
			else {
				$kept++;
			}
		}

		if ($old) {
			$db = KenedoPlatform::getDb();
			$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_order');
			$sets = array();
			foreach (array('billing_address_snapshot', 'shipping_address_snapshot', 'customer_reference', 'buyer_note', 'internal_note') as $name) {
				if (isset($columns[$name])) {
					$sets[] = "`".$name."` = NULL";
				}
			}
			$db->setQuery("UPDATE `#__cbx_order` SET ".implode(', ', $sets)." WHERE `id` IN (".implode(',', $old).")");
			$db->query();
			if (ConfigboxUpdateHelper::tableExists('#__cbx_packages')) {
				\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelKeeping::class)->forget($old);
			}
		}

		return array(
			'changed' => count($old),
			'kept'    => $kept,
			'note'    => $kept ? KText::_('PRIVACY_ORDERS_KEPT_NOTE', 'Kept for the statutory retention period of business records') : '',
		);
	}

	// =================================================================================================================
	// Area: orders of the classic checkout (#__cbx_classic_order_records / _users)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return array[] id, created_on
	 */
	protected static function getClassicOrderRows($subject) {

		if (!$subject['cbUserIds'] || ConfigboxUpdateHelper::tableExists('#__cbx_classic_order_records') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `created_on`, `status` FROM `#__cbx_classic_order_records` WHERE `user_id` IN (".implode(',', $subject['cbUserIds']).") ORDER BY `id`");

		return (array) $db->loadAssocList();
	}

	public static function collectClassicOrders($subject) {

		$orders = self::getClassicOrderRows($subject);
		$rows = array();
		$db = KenedoPlatform::getDb();

		foreach ($orders as $order) {
			$db->setQuery("SELECT * FROM `#__cbx_classic_order_users` WHERE `order_id` = ".(int) $order['id']);
			$customer = $db->loadAssoc();
			if ($customer) {
				unset($customer['password']);
			}
			$db->setQuery("SELECT `id`, `created_on`, `paid`, `paid_on`, `status`, `comment` FROM `#__cbx_classic_order_records` WHERE `id` = ".(int) $order['id']);
			$row = (array) $db->loadAssoc();
			$row['customer'] = $customer;
			$rows[] = $row;
		}

		return array('rows' => $rows);
	}

	/**
	 * The same rule as for orders: within the retention period they stay; an older one's customer copy is
	 * anonymised. An order that was never placed (still in the checkout) is anonymised whatever its age.
	 */
	public static function anonymiseClassicOrders($subject, $options) {

		$orders = self::getClassicOrderRows($subject);

		if (!$orders) {
			return array('changed' => 0);
		}

		$cutoff = (string) $options['retentionCutoff'];
		$placedStatuses = self::getClassicPlacedStatuses();

		$db = KenedoPlatform::getDb();
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_classic_order_users');
		$changed = 0;
		$kept = 0;

		foreach ($orders as $order) {

			$isPlaced = in_array((int) $order['status'], $placedStatuses, true);
			$isOld = ($cutoff !== '' && $order['created_on'] !== null && $order['created_on'] < $cutoff);

			if ($isPlaced && !$isOld) {
				$kept++;
				continue;
			}

			$sets = array();
			foreach ($columns as $name => $info) {
				if (preg_match('/^(billing|shipping)_(company_name|first_name|last_name|address_line_1|address_line_2|postal_code|city|phone|email)$/', $name) || $name === 'vat_number' || $name === 'password') {
					$value = (strpos($name, 'email') !== false) ? self::getAnonymousEmail($order['id']) : ((strpos($name, 'first_name') !== false) ? self::ANONYMOUS_NAME : '');
					$sets[] = "`".$name."` = '".$db->getEscaped($value)."'";
				}
			}
			if ($sets) {
				$db->setQuery("UPDATE `#__cbx_classic_order_users` SET ".implode(', ', $sets)." WHERE `order_id` = ".(int) $order['id']);
				$db->query();
			}
			$db->setQuery("UPDATE `#__cbx_classic_order_records` SET `comment` = NULL, `ga_client_id` = '' WHERE `id` = ".(int) $order['id']);
			$db->query();
			$changed++;
		}

		return array(
			'changed' => $changed,
			'kept'    => $kept,
			'note'    => $kept ? KText::_('PRIVACY_ORDERS_KEPT_NOTE', 'Kept for the statutory retention period of business records') : '',
		);
	}

	/**
	 * @return int[] The classic checkout's statuses of an order that was placed (ordered and later)
	 */
	protected static function getClassicPlacedStatuses() {

		$statuses = array();
		foreach (array('ordered', 'paid', 'confirmed', 'shipped', 'cancelled', 'refunded') as $type) {
			try {
				$code = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array($type), true);
				if ($code !== null && $code !== '') {
					$statuses[] = (int) $code;
				}
			}
			catch (Throwable $e) {
				continue;
			}
		}

		return array_values(array_unique($statuses));
	}

	// =================================================================================================================
	// Area: carts (#__cbx_carts)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return array[] the subject's carts
	 */
	protected static function getCartRows($subject) {

		if (!$subject['cbUserIds']) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_carts` WHERE `user_id` IN (".implode(',', $subject['cbUserIds']).") ORDER BY `id`");

		return (array) $db->loadAssocList();
	}

	public static function collectCarts($subject) {

		$carts = self::getCartRows($subject);
		$db = KenedoPlatform::getDb();

		foreach ($carts as &$cart) {
			$db->setQuery("SELECT * FROM `#__cbx_cart_positions` WHERE `cart_id` = ".(int) $cart['id']);
			$cart['positions'] = (array) self::loadAssocListSafely($db);
		}

		return array('rows' => $carts);
	}

	/**
	 * Removes the subject's carts that did not become a classic order (a Commerce quote or order has its own copy of
	 * the lines). Positions and their configurations go with them (foreign keys); the files they named go in the
	 * uploads area, which runs first for that reason - see anonymiseUploads().
	 */
	public static function anonymiseCarts($subject, $options) {

		$carts = self::getCartRows($subject);

		if (!$carts) {
			return array('changed' => 0);
		}

		$db = KenedoPlatform::getDb();
		$inOrders = array();
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_classic_order_records', 'cart_id')) {
			$db->setQuery("SELECT DISTINCT `cart_id` FROM `#__cbx_classic_order_records` WHERE `cart_id` IN (".implode(',', array_map('intval', array_column($carts, 'id'))).")");
			$inOrders = array_map('intval', (array) $db->loadResultList());
		}

		$changed = 0;
		$kept = 0;

		foreach ($carts as $cart) {
			if (in_array((int) $cart['id'], $inOrders, true)) {
				$kept++;
				continue;
			}
			$db->setQuery("DELETE FROM `#__cbx_carts` WHERE `id` = ".(int) $cart['id']);
			$db->query();
			$changed++;
		}

		return array('changed' => $changed, 'kept' => $kept);
	}

	// =================================================================================================================
	// Area: uploaded files (question type "File upload")
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @param bool  $withOrders Also the files kept orders name
	 * @return array<string, string> stored name => path, of existing files
	 */
	protected static function getUploadFiles($subject, $withOrders) {

		$db = KenedoPlatform::getDb();
		$texts = array();

		if ($subject['cbUserIds']) {
			$db->setQuery("SELECT c.`selection` FROM `#__cbx_cart_position_configurations` AS c
				JOIN `#__cbx_cart_positions` AS p ON p.`id` = c.`cart_position_id`
				JOIN `#__cbx_carts` AS k ON k.`id` = p.`cart_id`
				WHERE k.`user_id` IN (".implode(',', $subject['cbUserIds']).") AND c.`selection` LIKE '%file%'");
			$texts = array_merge($texts, (array) self::loadResultListSafely($db));
		}

		$quoteIds = self::getQuoteIds($subject);
		if ($quoteIds && ConfigboxUpdateHelper::tableExists('#__cbx_quote_line_config')) {
			$db->setQuery("SELECT c.`value` FROM `#__cbx_quote_line_config` AS c JOIN `#__cbx_quote_line` AS l ON l.`id` = c.`line_id`
				WHERE l.`quote_id` IN (".implode(',', $quoteIds).") AND c.`value` LIKE '%file%'");
			$texts = array_merge($texts, (array) self::loadResultListSafely($db));
		}

		if ($withOrders) {
			$texts = array_merge($texts, self::getOrderUploadTexts($subject));
		}

		return self::resolveUploadFiles($texts);
	}

	/**
	 * @param array $subject
	 * @return string[] The selections of the subject's orders (Commerce and classic) that can name a file
	 */
	protected static function getOrderUploadTexts($subject) {

		$db = KenedoPlatform::getDb();
		$texts = array();

		$orderIds = array_map('intval', array_column(self::getOrderRows($subject), 'id'));
		if ($orderIds && ConfigboxUpdateHelper::tableExists('#__cbx_order_line_config')) {
			$db->setQuery("SELECT c.`value` FROM `#__cbx_order_line_config` AS c JOIN `#__cbx_order_line` AS l ON l.`id` = c.`line_id`
				WHERE l.`order_id` IN (".implode(',', $orderIds).") AND c.`value` LIKE '%file%'");
			$texts = array_merge($texts, (array) self::loadResultListSafely($db));
		}

		$classicIds = array_map('intval', array_column(self::getClassicOrderRows($subject), 'id'));
		if ($classicIds && ConfigboxUpdateHelper::tableExists('#__cbx_classic_order_configurations')) {
			$db->setQuery("SELECT c.`value` FROM `#__cbx_classic_order_configurations` AS c JOIN `#__cbx_classic_order_positions` AS p ON p.`id` = c.`position_id`
				WHERE p.`order_id` IN (".implode(',', $classicIds).") AND c.`value` LIKE '%file%'");
			$texts = array_merge($texts, (array) self::loadResultListSafely($db));
		}

		return $texts;
	}

	/**
	 * @param string[] $texts Stored selections
	 * @return array<string, string> stored name => path
	 */
	protected static function resolveUploadFiles($texts) {

		$files = array();

		foreach ($texts as $text) {
			$path = ConfigboxQuestionUpload::resolveStoredFile((string) $text);
			if ($path !== null) {
				$files[basename($path)] = $path;
			}
		}

		return $files;
	}

	public static function collectUploads($subject) {

		$files = self::getUploadFiles($subject, true);
		$rows = array();
		foreach ($files as $name => $path) {
			$rows[] = array('file' => $name, 'size' => filesize($path));
		}

		return array('rows' => $rows, 'files' => array_values($files));
	}

	/**
	 * Removes the files the subject's carts and quotes name, except those a kept order names too.
	 */
	public static function anonymiseUploads($subject, $options) {

		$files = self::getUploadFiles($subject, false);
		$keep = self::resolveUploadFiles(self::getOrderUploadTexts($subject));

		$changed = 0;
		$kept = 0;

		foreach ($files as $name => $path) {
			if (isset($keep[$name])) {
				$kept++;
				continue;
			}
			if (@unlink($path)) {
				$changed++;
			}
		}

		return array('changed' => $changed, 'kept' => $kept);
	}

	// =================================================================================================================
	// Area: conversations with the AI assistant
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return int[]
	 */
	protected static function getConversationIds($subject) {

		if (!$subject['cbUserIds'] || ConfigboxUpdateHelper::tableExists('#__cbx_chat_conversations') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_chat_conversations` WHERE `user_id` IN (".implode(',', $subject['cbUserIds']).") ORDER BY `id`");

		return array_map('intval', (array) $db->loadResultList());
	}

	public static function collectChat($subject) {

		$ids = self::getConversationIds($subject);

		if (!$ids) {
			return array('rows' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `reference`, `product_id`, `page_url`, `created_at`, `updated_at` FROM `#__cbx_chat_conversations` WHERE `id` IN (".implode(',', $ids).") ORDER BY `id`");
		$rows = (array) $db->loadAssocList();
		$documents = ConfigboxChatOutcomeHelper::getDocuments($ids);

		foreach ($rows as &$row) {
			$db->setQuery("SELECT * FROM `#__cbx_chat_turns` WHERE `conversation_id` = ".(int) $row['id']." ORDER BY `id`");
			$turns = (array) self::loadAssocListSafely($db);
			$row['messages'] = array();
			foreach ($turns as $turn) {
				$row['messages'][] = array(
					'at'        => isset($turn['created_at']) ? $turn['created_at'] : null,
					'visitor'   => isset($turn['visitor_message']) ? $turn['visitor_message'] : null,
					'assistant' => isset($turn['reply']) ? $turn['reply'] : null,
				);
			}
			$row['quotes_and_orders'] = isset($documents[(int) $row['id']]) ? $documents[(int) $row['id']] : array();
		}

		return array('rows' => $rows);
	}

	/**
	 * Deletes the conversations with their turns and events, and blanks quotes of them in recommendations (the
	 * recommendation itself is the store's and stays).
	 */
	public static function anonymiseChat($subject, $options) {

		$ids = self::getConversationIds($subject);

		if (!$ids) {
			return array('changed' => 0);
		}

		$list = implode(',', $ids);
		$db = KenedoPlatform::getDb();

		if (ConfigboxUpdateHelper::tableExists('#__cbx_chat_recommendation_evidence')) {
			$db->setQuery("UPDATE `#__cbx_chat_recommendation_evidence` SET `quote` = '', `redacted_at` = UTC_TIMESTAMP() WHERE `conversation_id` IN (".$list.")");
			$db->query();
		}

		if (ConfigboxUpdateHelper::tableExists('#__cbx_chat_events') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_chat_events', 'conversation_id')) {
			$db->setQuery("DELETE FROM `#__cbx_chat_events` WHERE `conversation_id` IN (".$list.")");
			$db->query();
		}

		$db->setQuery("DELETE FROM `#__cbx_chat_conversations` WHERE `id` IN (".$list.")");
		$db->query();

		return array('changed' => count($ids));
	}

	// =================================================================================================================
	// Area: AI agent activity (#__cbx_agent_log)
	// =================================================================================================================

	/**
	 * @param array $subject
	 * @return string SQL condition, '' when the subject has no ids
	 */
	protected static function getAgentLogCondition($subject) {

		$conditions = array();
		if ($subject['cbUserIds']) {
			$conditions[] = "`cb_user_id` IN (".implode(',', $subject['cbUserIds']).")";
		}
		if ($subject['partyIds']) {
			$conditions[] = "`party_id` IN (".implode(',', $subject['partyIds']).")";
		}

		return $conditions ? '('.implode(' OR ', $conditions).')' : '';
	}

	public static function collectAgentLog($subject) {

		$condition = self::getAgentLogCondition($subject);

		if ($condition === '' || ConfigboxUpdateHelper::tableExists('#__cbx_agent_log') == false) {
			return array('rows' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `occurred`, `connection_name`, `surface`, `tool`, `kind`, `outcome`, `summary`, `subject_type`, `subject_id`, `amount`, `currency` FROM `#__cbx_agent_log` WHERE ".$condition." ORDER BY `id`");

		return array('rows' => (array) $db->loadAssocList());
	}

	/**
	 * Keeps what happened (tool, outcome, amounts - the store's record of what agents did) and removes who it was.
	 */
	public static function anonymiseAgentLog($subject, $options) {

		$condition = self::getAgentLogCondition($subject);

		if ($condition === '' || ConfigboxUpdateHelper::tableExists('#__cbx_agent_log') == false) {
			return array('changed' => 0);
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_agent_log` SET `cb_user_id` = NULL, `party_id` = NULL, `user_name` = NULL, `summary` = '', `reason` = NULL,
			`subject_label` = NULL, `detail` = NULL, `agent_identity` = NULL WHERE ".$condition);
		$db->query();

		return array('changed' => (int) $db->getAffectedRows());
	}

	// =================================================================================================================
	// Area: sign-in, connections and sessions
	// =================================================================================================================

	/**
	 * The tables of access the subject has: table => array(column, ids key).
	 *
	 * @return array[]
	 */
	protected static function getAccessTables() {
		return array(
			'#__cbx_signin_factors'         => array('platform_user_id', 'platformUserId'),
			'#__cbx_signin_factor_use'      => array('platform_user_id', 'platformUserId'),
			'#__cbx_signin_security'        => array('user_id', 'cbUserIds'),
			'#__cbx_password_setup'               => array('user_id', 'cbUserIds'),
			'#__cbx_invitation'                   => array('cb_user_id', 'cbUserIds'),
			'#__cbx_staff_invitation'             => array('account_id', 'platformUserId'),
			'#__cbx_signin_help'                  => array('account_id', 'platformUserId'),
			'#__cbx_password_change'              => array('account_id', 'platformUserId'),
			'#__cbx_api_tokens'                   => array('cb_user_id', 'cbUserIds'),
			'#__cbx_oauth_auth_codes'       => array('cb_user_id', 'cbUserIds'),
			'#__cbx_oauth_refresh_tokens'   => array('cb_user_id', 'cbUserIds'),
			'#__cbx_agent_connection'             => array('cb_user_id', 'cbUserIds'),
			'#__cbx_agent_handoff'                => array('cb_user_id', 'cbUserIds'),
		);
	}

	/**
	 * @param array  $subject
	 * @param string $column
	 * @param string $key
	 * @return string '' when the subject has nothing for it
	 */
	protected static function getAccessCondition($subject, $column, $key) {

		$values = ($key === 'platformUserId') ? ($subject['platformUserId'] ? array($subject['platformUserId']) : array()) : $subject[$key];

		return $values ? "`".$column."` IN (".implode(',', array_map('intval', $values)).")" : '';
	}

	public static function collectAccess($subject) {

		$db = KenedoPlatform::getDb();
		$rows = array();

		foreach (self::getAccessTables() as $table => $spec) {
			$condition = self::getAccessCondition($subject, $spec[0], $spec[1]);
			if ($condition === '' || ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $spec[0]) == false) {
				continue;
			}
			$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE ".$condition);
			$count = (int) $db->loadResult();
			if ($count) {
				// Secrets are never part of the copy - only that they exist.
				// The kind is the table's name as the reports always had it: the old name of a renamed table
				$rows[] = array('kind' => Cbx::get(TableNames::class)->toOld(str_replace('#__', '', $table)), 'count' => $count);
			}
		}

		foreach ($subject['cbUserIds'] as $id) {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_session` WHERE `data` LIKE '".$db->getEscaped(self::getSessionPattern($id))."'");
			$count = (int) $db->loadResult();
			if ($count) {
				$rows[] = array('kind' => 'configbox_session', 'count' => $count);
			}
		}

		return array('rows' => $rows);
	}

	/**
	 * Removes second-step factors, password set-up links, invitations, API keys, AI agent connections and tokens, and every
	 * open session of the customer (they are signed out). The website account itself is the host's: it is not
	 * removed here.
	 */
	public static function anonymiseAccess($subject, $options) {

		$db = KenedoPlatform::getDb();
		$changed = 0;

		foreach (self::getAccessTables() as $table => $spec) {
			$condition = self::getAccessCondition($subject, $spec[0], $spec[1]);
			if ($condition === '' || ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $spec[0]) == false) {
				continue;
			}
			try {
				$db->setQuery("DELETE FROM `".$table."` WHERE ".$condition);
				$db->query();
				$changed += (int) $db->getAffectedRows();
			}
			catch (Throwable $e) {
				KLog::log('Anonymising: rows of '.$table.' could not be removed: '.$e->getMessage(), 'error');
			}
		}

		foreach ($subject['cbUserIds'] as $id) {
			$db->setQuery("DELETE FROM `#__cbx_session` WHERE `data` LIKE '".$db->getEscaped(self::getSessionPattern($id))."'");
			$db->query();
			$changed += (int) $db->getAffectedRows();
		}

		return array('changed' => $changed);
	}

	/**
	 * @param int $cbUserId
	 * @return string LIKE pattern of a session that is signed in as the customer
	 */
	protected static function getSessionPattern($cbUserId) {
		return '%s:7:"user_id";i:'.(int) $cbUserId.';%';
	}

	// =================================================================================================================
	// Helpers
	// =================================================================================================================

	/**
	 * @param object|array $record
	 * @return array
	 */
	protected static function toArray($record) {
		return json_decode(json_encode($record), true) ?: array();
	}

	/**
	 * A list query that may name a column an older schema lacks: an empty list instead of a failed export.
	 *
	 * @param KenedoDatabase $db
	 * @return array
	 */
	protected static function loadAssocListSafely($db) {
		try {
			return (array) $db->loadAssocList();
		}
		catch (Throwable $e) {
			KLog::log('Privacy: '.$e->getMessage(), 'error');
			return array();
		}
	}

	/**
	 * @param KenedoDatabase $db
	 * @return array
	 */
	protected static function loadResultListSafely($db) {
		try {
			return (array) $db->loadResultList();
		}
		catch (Throwable $e) {
			KLog::log('Privacy: '.$e->getMessage(), 'error');
			return array();
		}
	}

}
