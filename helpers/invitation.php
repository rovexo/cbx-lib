<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxInvitationHelper — the store invites a person to an account.
 *
 * WHO. An employee of a sales partner, somebody of a direct customer company (with a role: buyer,
 * approver, administrator), or a single direct customer who belongs to no company.
 *
 * HOW. Staff fill in the invitation in the back office (Invitations, or "Invite a person" on a
 * company). The person gets ONE e-mail, in their language, with one button. The link carries a random
 * 256-bit token; `#__cbx_invitation` keeps only its SHA-256. Opening the link (GET) shows the welcome
 * page and changes nothing that matters - mail scanners open links. Sending the page's form (POST)
 * with a password that meets ConfigboxPasswordRules accepts the invitation: the host account is made
 * (KenedoPlatform::createPlatformUser, `sendHostMail` false), the chosen password is set through the
 * host (KenedoPlatform::changeUserPassword, wrapped by setHostPassword()), the shop account is linked,
 * the person is put into the company with their role, the token is burnt, and they are signed in.
 *
 * A HOST THAT OWNS THE PASSWORD FLOW. Where createPlatformUser() answers `passwordSetByHost` (Magento:
 * a password is only ever set through the link in Magento's own welcome e-mail, which it sends whatever
 * `sendHostMail` says), no password is set here: the person is told that a second e-mail with the link
 * to choose their password is on its way. The store remembers that answer (setting
 * `invitation_password_by_host`), and from then on the welcome page asks for a confirmation instead of
 * a password. The branch is taken on what createPlatformUser() ANSWERS, never on the platform's name.
 *
 * SOMEBODY WHO HAS AN ACCOUNT ALREADY is not invited: they are added to the company right away and
 * get a plain "you were added" e-mail. The invitation is recorded as accepted, for the list.
 *
 * Status: sent, opened, accepted, expired, withdrawn. `expired` is also what an invitation counts as
 * once `expires_at` has passed, whatever was last written (getEffectiveStatus()).
 *
 * Settings: invitation_validity_days (Commerce settings store; default 7).
 * Rate limit: `invitation` (ConfigboxRateLimitHelper) on the landing page, per address.
 * Webhooks: invitation.sent, invitation.accepted.
 *
 * @see docs/technical/com_configbox_invitations.md
 */
class ConfigboxInvitationHelper {

	const STATUS_SENT      = 'sent';
	const STATUS_OPENED    = 'opened';
	const STATUS_ACCEPTED  = 'accepted';
	const STATUS_EXPIRED   = 'expired';
	const STATUS_WITHDRAWN = 'withdrawn';

	const KIND_SALES_PARTNER   = 'sales_partner';
	const KIND_DIRECT_CUSTOMER = 'direct_customer';

	const DEFAULT_VALIDITY_DAYS = 7;

	/** The word that stands for the landing page in its address - ConfigboxCommerce2Partner::PATH_WORDS holds the translations. */
	const PATH_KEY = 'invitation';

	/** Every mail of this request, for the test seam: array(to, subject, body, sent). */
	public static $dispatched = array();

	// ================================================================================================
	// Vocabulary and settings
	// ================================================================================================

	/**
	 * @return string[] status => label
	 */
	public static function getStatuses() {
		return array(
			self::STATUS_SENT      => KText::_('INVITATION_STATUS_SENT', 'Sent'),
			self::STATUS_OPENED    => KText::_('INVITATION_STATUS_OPENED', 'Opened'),
			self::STATUS_ACCEPTED  => KText::_('INVITATION_STATUS_ACCEPTED', 'Accepted'),
			self::STATUS_EXPIRED   => KText::_('INVITATION_STATUS_EXPIRED', 'Expired'),
			self::STATUS_WITHDRAWN => KText::_('INVITATION_STATUS_WITHDRAWN', 'Withdrawn'),
		);
	}

	/**
	 * @return string[] kind => label
	 */
	public static function getKinds() {
		return array(
			self::KIND_SALES_PARTNER   => KText::_('INVITATION_KIND_SALES_PARTNER', 'Employee of a sales partner'),
			self::KIND_DIRECT_CUSTOMER => KText::_('INVITATION_KIND_DIRECT_CUSTOMER', 'Direct customer'),
		);
	}

	/**
	 * @return int For how many days an invitation link can be used (1 to 90).
	 */
	public static function getValidityDays() {
		$days = (int) ConfigboxCommerce2Settings::get('invitation_validity_days', (string) self::DEFAULT_VALIDITY_DAYS);
		return max(1, min(90, $days ? $days : self::DEFAULT_VALIDITY_DAYS));
	}

	/**
	 * @return string[] language tag => name: the languages an invitation can be written in (the store's active ones)
	 */
	public static function getLanguages() {

		$languages = array();

		foreach (KenedoLanguageHelper::getActiveLanguages() as $tag => $language) {
			$languages[$tag] = !empty($language->label) ? (string) $language->label : (string) $tag;
		}

		if (!$languages) {
			$tag = (string) KText::getLanguageTag();
			$languages[$tag] = $tag;
		}

		return $languages;
	}

	/**
	 * @param string $token
	 * @return string What is kept of a token
	 */
	public static function hashToken($token) {
		return hash('sha256', (string) $token);
	}

	/**
	 * @return string[] array(token, its hash). 256 random bits, as 64 hex characters.
	 */
	protected static function newToken() {
		$token = bin2hex(random_bytes(32));
		return array($token, self::hashToken($token));
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * @param int $id
	 * @return object|null The row, plus company_name, company_type and effective_status
	 */
	public static function getInvitation($id) {
		$rows = self::load("i.`id` = :id", array('id' => (int) $id));
		return $rows ? $rows[0] : null;
	}

	/**
	 * The invitation a link belongs to - whatever its state. Nothing is found for a burnt token.
	 *
	 * @param string $token
	 * @return object|null
	 */
	public static function getByToken($token) {

		$token = trim((string) $token);

		if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
			return null;
		}

		$rows = self::load("i.`token_hash` = :hash", array('hash' => self::hashToken($token)));

		return $rows ? $rows[0] : null;
	}

	/**
	 * The list of the back office.
	 *
	 * @param array $filters status (an effective status), kind, company_id, search (name or address)
	 * @param int   $limit
	 * @return object[] newest first
	 */
	public static function getInvitations(array $filters = array(), $limit = 200) {

		// A regional sales manager sees the invitations into their own partners' companies.
		$where = array(ConfigboxCommerce2ManagerScope::getPartnerCondition('i.`company_id`'));
		$params = array();

		if (!empty($filters['kind']) && isset(self::getKinds()[$filters['kind']])) {
			$where[] = "i.`kind` = :kind";
			$params['kind'] = (string) $filters['kind'];
		}

		if (!empty($filters['company_id'])) {
			$where[] = "i.`company_id` = :company";
			$params['company'] = (int) $filters['company_id'];
		}

		if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
			$where[] = "(i.`email` LIKE :search OR CONCAT_WS(' ', i.`first_name`, i.`last_name`) LIKE :search2)";
			$like = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
			$params['search'] = $like;
			$params['search2'] = $like;
		}

		$status = isset($filters['status']) ? (string) $filters['status'] : '';
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		// The status asked for is the one the list shows: an open invitation past its date is expired.
		if ($status === self::STATUS_EXPIRED) {
			$where[] = "(i.`status` = 'expired' OR (i.`status` IN ('sent', 'opened') AND i.`expires_at` < :now))";
			$params['now'] = $now;
		}
		elseif ($status === self::STATUS_SENT || $status === self::STATUS_OPENED) {
			$where[] = "i.`status` = :status AND i.`expires_at` >= :now";
			$params['status'] = $status;
			$params['now'] = $now;
		}
		elseif (isset(self::getStatuses()[$status])) {
			$where[] = "i.`status` = :status";
			$params['status'] = $status;
		}

		return self::load(implode(' AND ', $where)." ORDER BY i.`id` DESC LIMIT ".max(1, (int) $limit), $params);
	}

	/**
	 * @param string $where SQL after WHERE, on alias `i`
	 * @param array  $params
	 * @return object[]
	 */
	protected static function load($where, array $params) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT i.*, c.`company_name`, c.`company_type`, c.`status` AS `company_status`
			FROM `#__cbx_invitation` AS i
			LEFT JOIN `#__cbx_company` AS c ON c.`id` = i.`company_id`
			WHERE ".$where, $params);
		$rows = $db->loadObjectList();

		$rows = $rows ? array_values($rows) : array();

		foreach ($rows as $row) {
			$row->effective_status = self::getEffectiveStatus($row);
			$row->display_name = trim(trim((string) $row->first_name).' '.trim((string) $row->last_name));
		}

		return $rows;
	}

	/**
	 * @param object $invitation
	 * @return string The status that counts: an open invitation past its date is expired.
	 */
	public static function getEffectiveStatus($invitation) {

		$status = (string) $invitation->status;

		if (in_array($status, array(self::STATUS_SENT, self::STATUS_OPENED), true) && !empty($invitation->expires_at)) {
			if (strtotime((string) $invitation->expires_at.' UTC') < time()) {
				return self::STATUS_EXPIRED;
			}
		}

		return $status;
	}

	/**
	 * @param object|null $invitation
	 * @return bool Whether the invitation can still be accepted
	 */
	public static function isOpen($invitation) {
		return $invitation && !empty($invitation->token_hash)
			&& in_array(self::getEffectiveStatus($invitation), array(self::STATUS_SENT, self::STATUS_OPENED), true);
	}

	// ================================================================================================
	// Inviting
	// ================================================================================================

	/**
	 * Checks what the form sent and brings it into shape.
	 *
	 * Every problem is found in one go and each names the form field it belongs to (the input's
	 * `name`), so the dialog can mark them all at once - nobody sends it four times to learn of four
	 * problems. getMessage() is the first problem, as before.
	 *
	 * @param array $input email, first_name, last_name, language_tag, kind, company_id, role, note
	 * @return array The same keys, cleaned; plus `company` (the row, or null)
	 * @throws KenedoValidationException with what to correct, by field (getMessagesByField())
	 */
	public static function validate(array $input) {

		$issues = array();
		$addIssue = function($field, $message) use (&$issues) {
			$issues[] = array('field' => $field, 'label' => '', 'message' => $message);
		};

		$email = trim((string) ($input['email'] ?? ''));

		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
			$addIssue('email', KText::_('INVITATION_ERROR_EMAIL', 'Please enter the e-mail address of the person you are inviting.'));
		}

		$firstName = mb_substr(trim((string) ($input['first_name'] ?? '')), 0, 120);
		$lastName = mb_substr(trim((string) ($input['last_name'] ?? '')), 0, 120);

		if ($firstName === '') {
			$addIssue('first_name', KText::_('INVITATION_ERROR_FIRST_NAME', 'Please enter the first name of the person.'));
		}

		if ($lastName === '') {
			$addIssue('last_name', KText::_('INVITATION_ERROR_LAST_NAME', 'Please enter the last name of the person.'));
		}

		$languages = self::getLanguages();
		$languageTag = (string) ($input['language_tag'] ?? '');

		if (!isset($languages[$languageTag])) {
			$languageTag = (string) key($languages);
		}

		$kind = (string) ($input['kind'] ?? '');
		$kindIsKnown = isset(self::getKinds()[$kind]);

		if (!$kindIsKnown) {
			$addIssue('kind', KText::_('INVITATION_ERROR_KIND', 'Please choose whether you are inviting an employee of a sales partner or a direct customer.'));
		}

		$companyId = (int) ($input['company_id'] ?? 0);
		$company = $companyId ? ConfigboxCommerce2Company::getCompany($companyId) : null;

		if ($companyId && !$company) {
			$addIssue('company_id', KText::_('INVITATION_ERROR_COMPANY_GONE', 'That company does not exist any more. Please choose another one.'));
		}
		// A regional sales manager invites into their own partners' companies, and nowhere else.
		elseif (ConfigboxCommerce2ManagerScope::isRestricted() && (!$company || !ConfigboxCommerce2ManagerScope::isVisible('#__cbx_company', (int) $company->id))) {
			$addIssue('company_id', KText::_('INVITATION_ERROR_PARTNER_NEEDED', 'Please choose the sales partner the person works for.'));
		}
		elseif ($kind === self::KIND_SALES_PARTNER && (!$company || $company->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER)) {
			$addIssue('company_id', KText::_('INVITATION_ERROR_PARTNER_NEEDED', 'Please choose the sales partner the person works for.'));
		}
		elseif ($kind === self::KIND_DIRECT_CUSTOMER && $company && $company->company_type !== ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
			$addIssue('company_id', KText::_('INVITATION_ERROR_NOT_DIRECT', 'That company is a sales partner. Choose a direct customer company, or no company.'));
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		// A company that buys for itself has roles; a sales partner's people are employees or supervisors
		// (ConfigboxCommerce2PartnerTeam - an employee keeps no role here).
		$role = null;

		if ($kind === self::KIND_DIRECT_CUSTOMER && $company) {
			$role = (string) ($input['role'] ?? '');
			if (!isset(ConfigboxCommerce2Mandate::getRoles()[$role])) {
				$role = ConfigboxCommerce2Mandate::ROLE_BUYER;
			}
		}
		elseif ($kind === self::KIND_SALES_PARTNER && (string) ($input['role'] ?? '') === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR) {
			$role = ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR;
		}

		$note = trim(str_replace("\r\n", "\n", (string) ($input['note'] ?? '')));
		$note = ($note !== '') ? mb_substr($note, 0, 2000) : null;

		return array(
			'email'        => $email,
			'first_name'   => $firstName,
			'last_name'    => $lastName,
			'language_tag' => $languageTag,
			'kind'         => $kind,
			'company_id'   => $company ? (int) $company->id : null,
			'role'         => $role,
			'note'         => $note,
			'company'      => $company,
		);
	}

	/**
	 * Invites a person - or, when they have an account already, adds them to the company right away.
	 *
	 * @param array $input         See validate()
	 * A sales partner's supervisor invites too (ConfigboxCommerce2PartnerTeam::invite(), $inviterPartyId):
	 * then somebody who has an account already is NOT added right away - they get the link as well and
	 * join once they accept it, signed in with their account (acceptWithAccount()).
	 *
	 * @param int   $staffUserId   The host user who invites (0 for the console, or a supervisor)
	 * @param string $staffName    Their name, as the mail gives it ('' = the store's name)
	 * @param int   $inviterPartyId The sales partner's supervisor who invites (0: the store's staff)
	 * @return array invitation (object), outcome ('sent' | 'added'), message (string, for the staff)
	 * @throws KenedoValidationException when the input needs correcting, or nothing could be sent
	 */
	public static function invite(array $input, $staffUserId = 0, $staffName = '', $inviterPartyId = 0) {

		$data = self::validate($input);
		$company = $data['company'];
		unset($data['company']);

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		// One open invitation per address: a second one would leave two working links around.
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_invitation` WHERE `email` = :email AND `status` IN ('sent', 'opened') AND `expires_at` >= :now AND `token_hash` IS NOT NULL ORDER BY `id` DESC LIMIT 1",
			array('email' => $data['email'], 'now' => $now));

		if ((int) $db->loadResult()) {
			throw new KenedoValidationException(sprintf(KText::_('INVITATION_ERROR_OPEN_ONE', '%s has an invitation that is still open. Send that one again, or withdraw it first.'), $data['email']));
		}

		$row = new stdClass();
		$row->id = null;

		foreach ($data as $key => $value) {
			$row->$key = $value;
		}

		$row->invited_by_user_id = (int) $staffUserId ? (int) $staffUserId : null;
		$row->invited_by_name = (trim((string) $staffName) !== '') ? mb_substr(trim((string) $staffName), 0, 255) : null;
		$row->invited_by_party_id = (int) $inviterPartyId ? (int) $inviterPartyId : null;
		$row->resend_count = 0;
		$row->created_at = $now;
		$row->updated_at = $now;

		// A supervisor's invitation always goes out as a link: nobody is put into a company behind their back.
		$existingCbUserId = (int) $inviterPartyId ? 0 : self::findAccount($data['email']);

		// ---- Somebody with an account: no invitation, they are added (and told) -----------------------
		if ($existingCbUserId) {

			if (!$company) {
				throw new KenedoValidationException(sprintf(KText::_('INVITATION_ERROR_HAS_ACCOUNT', '%s has a customer account already - there is nothing to invite them to. To put them into a company, choose the company.'), $data['email']));
			}

			// Throws when they sign in for another sales partner - said to the staff as it is.
			ConfigboxCommerce2Partner::addPersonByCbUser((int) $company->id, $existingCbUserId);
			self::applyRole((int) $company->id, $existingCbUserId, $data['role']);

			$row->status = self::STATUS_ACCEPTED;
			$row->existing_account = 1;
			$row->cb_user_id = $existingCbUserId;
			$row->sent_at = $now;
			$row->accepted_at = $now;
			$row->token_hash = null;
			$row->expires_at = null;

			$db->insertObject('#__cbx_invitation', $row, 'id');

			$invitation = self::getInvitation((int) $row->id);
			$sent = self::sendAddedMail($invitation);

			self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_ACCEPTED, $invitation);

			$message = sprintf(KText::_('INVITATION_DONE_ADDED', '%1$s has an account already, so they were added to %2$s right away.'), $data['email'], $company->company_name)
				.' '.($sent
					? KText::_('INVITATION_DONE_ADDED_MAIL', 'An e-mail tells them so.')
					: KText::_('INVITATION_DONE_ADDED_NO_MAIL', 'The e-mail that tells them so could not be sent - please let them know yourself.'));

			return array('invitation' => $invitation, 'outcome' => 'added', 'message' => $message);
		}

		// ---- Somebody new: the invitation ------------------------------------------------------------
		list($token, $hash) = self::newToken();

		$row->status = self::STATUS_SENT;
		$row->existing_account = 0;
		$row->token_hash = $hash;
		$row->expires_at = self::expiryFromNow();
		$row->sent_at = $now;

		$db->insertObject('#__cbx_invitation', $row, 'id');

		$invitation = self::getInvitation((int) $row->id);

		if (!self::sendInvitationMail($invitation, $token)) {
			// Nothing went out: there is no invitation. The row would only be a link nobody has.
			$db->setPreparedQuery("DELETE FROM `#__cbx_invitation` WHERE `id` = :id", array('id' => (int) $row->id));
			$db->query();
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_MAIL', 'The invitation e-mail could not be sent, so nobody was invited. Please check that the site can send e-mail.'));
		}

		self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_SENT, $invitation);

		return array(
			'invitation' => $invitation,
			'outcome'    => 'sent',
			'message'    => sprintf(KText::_('INVITATION_DONE_SENT', 'The invitation went to %1$s. The link in it works for %2$s days.'), $data['email'], self::getValidityDays()),
		);
	}

	/**
	 * Sends an open or expired invitation again - with a new link and a new expiry. The old link stops working.
	 *
	 * @param int $id
	 * @return object The invitation
	 * @throws KenedoValidationException
	 */
	public static function resend($id) {

		$invitation = self::getInvitation($id);

		if (!$invitation) {
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_GONE', 'That invitation does not exist any more.'));
		}

		$status = self::getEffectiveStatus($invitation);

		if (!in_array($status, array(self::STATUS_SENT, self::STATUS_OPENED, self::STATUS_EXPIRED), true)) {
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_RESEND', 'Only an invitation that is still open or has expired can be sent again.'));
		}

		list($token, $hash) = self::newToken();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$previous = array('hash' => $invitation->token_hash, 'expires' => $invitation->expires_at, 'status' => $invitation->status);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = :hash, `expires_at` = :expires, `status` = 'sent', `sent_at` = :now, `opened_at` = NULL, `resend_count` = `resend_count` + 1, `updated_at` = :now2 WHERE `id` = :id",
			array('hash' => $hash, 'expires' => self::expiryFromNow(), 'now' => $now, 'now2' => $now, 'id' => (int) $invitation->id));
		$db->query();

		$invitation = self::getInvitation($id);

		if (!self::sendInvitationMail($invitation, $token)) {
			// The person still has the old mail: keep its link as it was.
			$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = :hash, `expires_at` = :expires, `status` = :status, `resend_count` = `resend_count` - 1 WHERE `id` = :id",
				array('hash' => $previous['hash'], 'expires' => $previous['expires'], 'status' => $previous['status'], 'id' => (int) $invitation->id));
			$db->query();
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_MAIL_AGAIN', 'The invitation e-mail could not be sent. The earlier invitation is unchanged.'));
		}

		self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_SENT, $invitation);

		return $invitation;
	}

	/**
	 * Takes an invitation back: its link stops working.
	 *
	 * @param int $id
	 * @return object The invitation
	 * @throws KenedoValidationException
	 */
	public static function withdraw($id) {

		$invitation = self::getInvitation($id);

		if (!$invitation) {
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_GONE', 'That invitation does not exist any more.'));
		}

		if (in_array((string) $invitation->status, array(self::STATUS_ACCEPTED, self::STATUS_WITHDRAWN), true)) {
			throw new KenedoValidationException(KText::_('INVITATION_ERROR_WITHDRAW', 'An invitation that was accepted or withdrawn cannot be withdrawn.'));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `status` = 'withdrawn', `token_hash` = NULL, `withdrawn_at` = :now, `updated_at` = :now2 WHERE `id` = :id",
			array('now' => $now, 'now2' => $now, 'id' => (int) $invitation->id));
		$db->query();

		$invitation = self::getInvitation($id);

		self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_WITHDRAWN, $invitation);

		return $invitation;
	}

	/**
	 * @return string The moment a link made now stops working (UTC, as the table keeps it)
	 */
	protected static function expiryFromNow() {
		return gmdate('Y-m-d H:i:s', time() + self::getValidityDays() * 86400);
	}

	/**
	 * The shop account (configbox_users id) of somebody who can sign in with an address - a full
	 * account, not a guest. A host account that has no shop account yet gets one, linked.
	 *
	 * @param string $email
	 * @return int 0 when nobody has an account with that address
	 */
	public static function findAccount($email) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `billing_email` = :email AND `is_temporary` = 0 AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 ORDER BY `id` LIMIT 1",
			array('email' => (string) $email));
		$cbUserId = (int) $db->loadResult();

		if ($cbUserId) {
			return $cbUserId;
		}

		$platformUserId = (int) KenedoPlatform::p()->getUserIdByUsername((string) $email);

		return $platformUserId ? self::linkShopAccount($platformUserId, '', '', (string) $email) : 0;
	}

	/**
	 * The shop account of a host account - found, or made and linked.
	 *
	 * @param int    $platformUserId
	 * @param string $firstName '' to take the host's name
	 * @param string $lastName
	 * @param string $email
	 * @param string $languageTag '' to leave the language alone
	 * @return int configbox_users id; 0 when none could be made
	 */
	protected static function linkShopAccount($platformUserId, $firstName, $lastName, $email, $languageTag = '') {

		$platform = KenedoPlatform::p();
		$cbUserId = (int) ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId);
		$isNew = false;

		if (!$cbUserId) {
			$cbUserId = (int) ConfigboxUserHelper::createNewUser();
			$isNew = true;
		}

		if (!$cbUserId) {
			return 0;
		}

		if ($firstName === '' && $lastName === '') {
			$parts = ConfigboxCommerce2Partner::splitName((string) $platform->getUserFullName($platformUserId));
			$firstName = isset($parts[0]) ? (string) $parts[0] : '';
			$lastName = isset($parts[1]) ? (string) $parts[1] : '';
		}

		if ($isNew || $firstName !== '' || $lastName !== '') {
			ConfigboxUserHelper::linkUserToPlatformUser($cbUserId, $platformUserId, $firstName, $lastName, $email, (string) $platform->getUserPasswordEncoded($platformUserId));
		}

		if ($languageTag !== '') {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `language_tag` = :tag WHERE `id` = :id", array('tag' => $languageTag, 'id' => $cbUserId));
			$db->query();
		}

		// The "Time zone" of the invitation form (preselected from the browser)
		ConfigboxTimeZoneHelper::storeFromRequest($cbUserId);

		ConfigboxUserHelper::resetUserCache($cbUserId);

		return $cbUserId;
	}

	/**
	 * Gives a person the role the invitation names, in a company that buys for itself.
	 *
	 * @param int         $companyId
	 * @param int         $cbUserId
	 * @param string|null $role
	 */
	protected static function applyRole($companyId, $cbUserId, $role) {

		$company = ConfigboxCommerce2Company::getCompany($companyId);
		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);

		// A sales partner's supervisor (an employee is the default and needs nothing written).
		if ($company && $partyId && $company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER && (string) $role === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `partner_role` = 'supervisor', `updated_at` = :now WHERE `from_party_id` = :person AND `to_party_id` = :company AND `relation` = 'works_at'",
				array('now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'person' => $partyId, 'company' => (int) $company->party_id));
			$db->query();
			ConfigboxCommerce2PartnerTeam::flushCache();
			return;
		}

		if (!$company || $company->company_type !== ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER || !isset(ConfigboxCommerce2Mandate::getRoles()[(string) $role])) {
			return;
		}

		if (!$partyId) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `role` = :role, `updated_at` = :now WHERE `from_party_id` = :person AND `to_party_id` = :company AND `relation` = 'works_at'",
			array('role' => (string) $role, 'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'person' => $partyId, 'company' => (int) $company->party_id));
		$db->query();

		ConfigboxCommerce2Mandate::flushCache();
		ConfigboxCommerce2Partner::flushCache();
	}

	/**
	 * Puts the person who accepted into the invitation's company with its role. A sales partner's
	 * invitation goes through ConfigboxCommerce2PartnerTeam::joinFromInvitation() - which leaves somebody
	 * a supervisor invited waiting for the store's approval where the store wants to decide.
	 *
	 * @param object $invitation
	 * @param int    $cbUserId
	 * @return string joined | pending
	 */
	protected static function joinCompany($invitation, $cbUserId) {

		if ((string) $invitation->kind === self::KIND_SALES_PARTNER) {
			return ConfigboxCommerce2PartnerTeam::joinFromInvitation($invitation, $cbUserId);
		}

		ConfigboxCommerce2Partner::addPersonByCbUser((int) $invitation->company_id, $cbUserId);
		self::applyRole((int) $invitation->company_id, $cbUserId, $invitation->role);

		return 'joined';
	}

	/**
	 * The shop account somebody signs in with at this address - without making or linking anything
	 * (findAccount() links a host account that has no shop account yet). A host account without a shop
	 * account counts as an account too: -1.
	 *
	 * @param string $email
	 * @return int configbox_users id, -1 for a host account only, 0 for nobody
	 */
	public static function findAccountWithoutLinking($email) {

		$email = trim((string) $email);

		if ($email === '') {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `billing_email` = :email AND `is_temporary` = 0 AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 ORDER BY `id` LIMIT 1",
			array('email' => $email));
		$cbUserId = (int) $db->loadResult();

		if ($cbUserId) {
			return $cbUserId;
		}

		return (int) KenedoPlatform::p()->getUserIdByUsername($email) ? -1 : 0;
	}

	/**
	 * The invitations into one company, newest first - a sales partner's Company tab lists the open ones.
	 *
	 * @param int $companyId
	 * @return object[]
	 */
	public static function getInvitationsOfCompany($companyId) {
		return self::load("i.`company_id` = :company ORDER BY i.`id` DESC LIMIT 100", array('company' => (int) $companyId));
	}

	/**
	 * Whether the landing page asks this person to accept with the account they have (a supervisor's
	 * invitation to somebody who has one) instead of choosing a password.
	 *
	 * @param object $invitation
	 * @return bool
	 */
	public static function acceptsWithAccount($invitation) {
		return $invitation && !empty($invitation->invited_by_party_id) && self::findAccountWithoutLinking((string) $invitation->email) !== 0;
	}

	/**
	 * Accepting an invitation with the account one has already - a supervisor invited somebody who has
	 * a shop account. They are signed in with the account the invitation went to; the link is burnt and
	 * they join the company (or wait for the store, see joinCompany()).
	 *
	 * @param string $token
	 * @return array ok (bool), outcome ('joined' | 'pending' | 'sign_in' | 'wrong_account' | 'dead' | 'failed'), message, invitation
	 */
	public static function acceptWithAccount($token) {

		$result = array('ok' => false, 'outcome' => 'dead', 'message' => '', 'invitation' => null);
		$invitation = self::getByToken($token);

		if (!self::isOpen($invitation)) {
			return $result;
		}

		$result['invitation'] = $invitation;

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$result['outcome'] = 'sign_in';
			return $result;
		}

		$cbUserId = (int) ConfigboxUserHelper::getUserId();
		$accountId = self::findAccount((string) $invitation->email);

		if (!$accountId || $accountId !== $cbUserId) {
			$result['outcome'] = 'wrong_account';
			return $result;
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$hash = (string) $invitation->token_hash;

		// The link works once: whoever gets this row first has it.
		$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = NULL, `status` = 'accepted', `accepted_at` = :now, `cb_user_id` = :cb, `existing_account` = 1, `updated_at` = :now2
			WHERE `id` = :id AND `token_hash` = :hash AND `status` IN ('sent', 'opened')",
			array('now' => $now, 'cb' => $cbUserId, 'now2' => $now, 'id' => (int) $invitation->id, 'hash' => $hash));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			$result['invitation'] = null;
			return $result;
		}

		try {
			$result['outcome'] = self::joinCompany($invitation, $cbUserId);
		}
		catch (\Throwable $e) {
			// Hand the link back: nothing happened.
			$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = :hash, `status` = :status, `accepted_at` = NULL WHERE `id` = :id",
				array('hash' => $hash, 'status' => (string) $invitation->status, 'id' => (int) $invitation->id));
			$db->query();
			$result['outcome'] = 'failed';
			$result['message'] = ($e instanceof KenedoValidationException) ? $e->getMessage() : KText::_('INVITATION_ACCEPT_FAILED', 'Your account could not be set up just now. Please try again in a moment, or ask the shop for help.');
			KLog::log('Accepting invitation '.(int) $invitation->id.' with an existing account failed: '.$e->getMessage(), 'error');
			return $result;
		}

		$invitation = self::getInvitation((int) $invitation->id);
		self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_ACCEPTED, $invitation);

		$result['ok'] = true;
		$result['invitation'] = $invitation;

		return $result;
	}

	// ================================================================================================
	// The landing page
	// ================================================================================================

	/**
	 * Whether the HOST lets the person set their password (its own mail with a set-password link)
	 * instead of ConfigBox's page. Not asked of the platform by name: it is what createPlatformUser()
	 * answered (`passwordSetByHost`) the last time an invitation made an account, remembered in the
	 * Commerce settings store. Until the first account is made the answer is no - the page then asks
	 * for a password, and accept() still follows what the host answers.
	 *
	 * A platform that knows up front says so with the optional method hostSetsPasswords() (not part
	 * of the interface), so the very first invitation already asks for a confirmation only.
	 *
	 * @return bool
	 */
	public static function hostSetsPassword() {

		$platform = KenedoPlatform::p();

		if (method_exists($platform, 'hostSetsPasswords')) {
			return (bool) $platform->hostSetsPasswords();
		}

		return ConfigboxCommerce2Settings::get('invitation_password_by_host', '0') === '1';
	}

	/**
	 * Sets the password a person chose, through the host: KenedoPlatform::changeUserPassword(), made
	 * safe to call. That method answers true or false and may throw; some hosts answer true without
	 * storing anything (standalone, Magento). So the outcome is checked against what the host then
	 * holds, and reported as a result.
	 *
	 * The password RULES are not checked here (ConfigboxPasswordRules did that). The clear text is
	 * handed to the host's own hashing and is never stored, logged or returned.
	 *
	 * @param int    $platformUserId
	 * @param string $password Clear text
	 * @return array ok (bool), code ('' | user_not_found | refused_by_host | not_applied), message (string)
	 */
	public static function setHostPassword($platformUserId, $password) {

		$result = array('ok' => false, 'code' => '', 'message' => '');
		$platformUserId = (int) $platformUserId;
		$password = (string) $password;

		try {

			$platform = KenedoPlatform::p();

			if ($platformUserId <= 0 || (string) $platform->getUserName($platformUserId) === '') {
				$result['code'] = 'user_not_found';
				return $result;
			}

			if ($password === '' || !$platform->changeUserPassword($platformUserId, $password)) {
				$result['code'] = 'refused_by_host';
				return $result;
			}

			$hash = (string) $platform->getUserPasswordEncoded($platformUserId);

			if ($hash === '' || $hash === $password || !$platform->passwordsMatch($password, $hash)) {
				// The host said yes and kept something else: it does not take passwords from us.
				$result['code'] = 'not_applied';
				return $result;
			}

			$result['ok'] = true;
		}
		catch (\Throwable $e) {
			KLog::log('The host did not store a password for user '.$platformUserId.': '.$e->getMessage(), 'error');
			$result['code'] = 'refused_by_host';
		}

		return $result;
	}

	/**
	 * Notes that the link was opened - for the list. Does not touch the token: opening is not accepting.
	 *
	 * @param object $invitation
	 */
	public static function markOpened($invitation) {

		if (!self::isOpen($invitation) || (string) $invitation->status !== self::STATUS_SENT) {
			return;
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `status` = 'opened', `opened_at` = :now, `updated_at` = :now2 WHERE `id` = :id AND `status` = 'sent'",
			array('now' => $now, 'now2' => $now, 'id' => (int) $invitation->id));
		$db->query();
	}

	/**
	 * Accepts an invitation: the account, the password, the company, the sign-in.
	 *
	 * @param string $token
	 * @param string $password  What the person chose ('' where the host sets the password)
	 * @param string $password2 The same, typed again
	 * @return array ok (bool), outcome ('signed_in' | 'host_mail' | 'existing_account' | 'reset_needed' | 'dead' | 'invalid' | 'failed'),
	 *               errors (string[] rule key => text, for 'invalid'), message (string), invitation (object|null)
	 */
	public static function accept($token, $password = '', $password2 = '') {

		$result = array('ok' => false, 'outcome' => 'dead', 'errors' => array(), 'message' => '', 'invitation' => null);

		$invitation = self::getByToken($token);

		if (!self::isOpen($invitation)) {
			return $result;
		}

		$result['invitation'] = $invitation;
		$hostSetsPassword = self::hostSetsPassword();

		if (!$hostSetsPassword) {

			$errors = ConfigboxPasswordRules::check($password, $invitation->email);

			if (!$errors && (string) $password !== (string) $password2) {
				$errors['repeat'] = KText::_('INVITATION_PASSWORD_REPEAT_MISMATCH', 'The two passwords are not the same.');
			}

			if ($errors) {
				$result['outcome'] = 'invalid';
				$result['errors'] = $errors;
				return $result;
			}
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$hash = (string) $invitation->token_hash;

		// The link works once: whoever gets this row first has it. Everything after either completes,
		// or hands the link back (release()).
		$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = NULL, `status` = 'accepted', `accepted_at` = :now, `updated_at` = :now2 WHERE `id` = :id AND `token_hash` = :hash AND `status` IN ('sent', 'opened')",
			array('now' => $now, 'now2' => $now, 'id' => (int) $invitation->id, 'hash' => $hash));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			$result['invitation'] = null;
			return $result;
		}

		$release = function() use ($db, $invitation, $hash) {
			$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `token_hash` = :hash, `status` = :status, `accepted_at` = NULL WHERE `id` = :id",
				array('hash' => $hash, 'status' => (string) $invitation->status, 'id' => (int) $invitation->id));
			$db->query();
		};

		$failed = function($message) use (&$result, $release) {
			$release();
			$result['outcome'] = 'failed';
			$result['message'] = KText::_('INVITATION_ACCEPT_FAILED', 'Your account could not be set up just now. Please try again in a moment, or ask the shop for help.');
			KLog::log('Accepting invitation failed: '.$message, 'error');
			return $result;
		};

		try {

			$platform = KenedoPlatform::p();

			$created = (array) $platform->createPlatformUser(array(
				'email'        => (string) $invitation->email,
				'firstname'    => (string) $invitation->first_name,
				'lastname'     => (string) $invitation->last_name,
				'locale'       => (string) $invitation->language_tag,
				// The invitation was the mail. A host that owns the password flow sends its set-password
				// mail all the same, and says so with passwordSetByHost.
				'sendHostMail' => false,
			), 'invitation');

			$platformUserId = (int) ($created['platformUserId'] ?? 0);
			$code = (string) ($created['code'] ?? '');
			$isOurs = !empty($created['ok']);

			// An earlier try of this very invitation made the account and then stopped (the host refused
			// the password): it is still this person's new account.
			if (!$isOurs && $code === 'email_taken' && $platformUserId && (int) $invitation->platform_user_id === $platformUserId) {
				$isOurs = true;
			}

			if (!$isOurs && !($code === 'email_taken' && $platformUserId)) {
				return $failed('the host did not create an account for invitation '.(int) $invitation->id.' ('.$code.': '.(string) ($created['message'] ?? '').')');
			}

			$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `platform_user_id` = :pid WHERE `id` = :id", array('pid' => $platformUserId, 'id' => (int) $invitation->id));
			$db->query();

			$cbUserId = $isOurs
				? self::linkShopAccount($platformUserId, (string) $invitation->first_name, (string) $invitation->last_name, (string) $invitation->email, (string) $invitation->language_tag)
				: self::linkShopAccount($platformUserId, '', '', (string) $invitation->email);

			if (!$cbUserId) {
				return $failed('no shop account could be linked to host user '.$platformUserId.' for invitation '.(int) $invitation->id);
			}

			$outcome = 'existing_account';
			$passwordByHost = 0;

			if (!empty($created['ok'])) {
				// What the page asks next time: a password, or only a confirmation.
				$byHost = !empty($created['passwordSetByHost']) ? '1' : '0';
				if (ConfigboxCommerce2Settings::get('invitation_password_by_host', '0') !== $byHost) {
					ConfigboxCommerce2Settings::set('invitation_password_by_host', $byHost);
				}
			}

			if ($isOurs) {

				// The host's own mail carries the way to a password: nothing is set here, also when the
				// page still asked for one (the first invitation on such a host).
				$hostMail = (!empty($created['passwordSetByHost']) || (string) $password === '');

				$set = $hostMail
					? array('ok' => false, 'code' => 'not_applied', 'message' => '')
					: self::setHostPassword($platformUserId, (string) $password);

				if (!empty($set['ok'])) {
					// The shop account keeps a copy of the host's hash, as everywhere else.
					$db->setPreparedQuery("UPDATE `#__configbox_users` SET `password` = :hash WHERE `id` = :id",
						array('hash' => (string) $platform->getUserPasswordEncoded($platformUserId), 'id' => $cbUserId));
					$db->query();
					ConfigboxUserHelper::resetUserCache($cbUserId);
					$outcome = 'signed_in';
				}
				elseif ((string) ($set['code'] ?? '') === 'not_applied') {
					// The host sets passwords itself. Its mail carries the link when it said so; otherwise
					// its "forgot your password" page is the way in.
					$passwordByHost = 1;
					$outcome = !empty($created['passwordSetByHost']) ? 'host_mail' : 'reset_needed';
				}
				else {
					// The host has a rule of its own that the password does not meet. The account stays
					// (remembered on the invitation) and the person chooses another password.
					$release();
					$result['outcome'] = 'invalid';
					$result['errors'] = array('host' => (trim((string) ($set['message'] ?? '')) !== '')
						? trim((string) $set['message'])
						: KText::_('INVITATION_PASSWORD_REFUSED', 'This password was not accepted. Please choose another one.'));
					return $result;
				}
			}

			// The company and the role.
			if (!empty($invitation->company_id) && ConfigboxCommerce2Company::getCompany((int) $invitation->company_id)) {
				try {
					self::joinCompany($invitation, $cbUserId);
				}
				catch (KenedoValidationException $e) {
					// They sign in for another sales partner meanwhile: the account stands, the store sorts out the company.
					KLog::log('Invitation '.(int) $invitation->id.' was accepted, but the person could not be added to company '.(int) $invitation->company_id.': '.$e->getMessage(), 'warning');
				}
			}
			else {
				// Known to quotes and orders from the start.
				ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);
			}

			$db->setPreparedQuery("UPDATE `#__cbx_invitation` SET `cb_user_id` = :cb, `password_by_host` = :byhost, `existing_account` = :existing, `updated_at` = :now WHERE `id` = :id",
				array('cb' => $cbUserId, 'byhost' => $passwordByHost, 'existing' => $isOurs ? 0 : 1, 'now' => $now, 'id' => (int) $invitation->id));
			$db->query();

			if ($outcome === 'signed_in') {
				if (!ConfigboxUserHelper::loginUser($cbUserId)) {
					// The account is ready and the password is theirs - they sign in themselves.
					KLog::log('Invitation '.(int) $invitation->id.' was accepted, but signing the person in did not work.', 'warning');
					$outcome = 'existing_account';
				}
			}

			$invitation = self::getInvitation((int) $invitation->id);

			self::dispatchEvent(ConfigboxWebhookEvents::INVITATION_ACCEPTED, $invitation);

			$result['ok'] = true;
			$result['outcome'] = $outcome;
			$result['invitation'] = $invitation;

			return $result;

		}
		catch (\Throwable $e) {
			return $failed($e->getMessage());
		}
	}

	/**
	 * Where somebody goes after accepting: the partner area for a sales partner's employee, the
	 * company account for somebody of a direct customer company, the customer account otherwise.
	 *
	 * @param object $invitation
	 * @return string A link before routing
	 */
	public static function getLandingLink($invitation) {

		if ((string) $invitation->kind === self::KIND_SALES_PARTNER) {
			return ConfigboxCommerce2Partner::getAreaLink();
		}

		if (!empty($invitation->company_id)) {
			return 'index.php?option=com_configbox&view=commerce2company';
		}

		return 'index.php?option=com_configbox&view=user';
	}

	/**
	 * @param string $token       '' for the page's address without a token (the form posts the token)
	 * @return string The landing page's link, before routing
	 */
	public static function getPageLink($token = '') {
		return 'index.php?option=com_configbox&view=invitation'.(((string) $token !== '') ? '&token='.rawurlencode((string) $token) : '');
	}

	/**
	 * The address that goes into the mail: the storefront's, readable, in the person's language.
	 * Routing in the back office (and on the console) yields back-office addresses, so the storefront's
	 * address is asked of the host where it can route for the site from anywhere (Joomla), and built
	 * plainly otherwise.
	 *
	 * @param string $token
	 * @param string $languageTag
	 * @return string An absolute URL
	 */
	public static function getAcceptUrl($token, $languageTag = '') {
		return self::getStorefrontUrl(self::getPageLink($token), $languageTag);
	}

	/**
	 * @param string $link        A storefront link before routing
	 * @param string $languageTag
	 * @return string An absolute storefront URL
	 */
	public static function getStorefrontUrl($link, $languageTag = '') {

		$platform = KenedoPlatform::p();
		$root = preg_replace('#/administrator$#', '', rtrim((string) $platform->getUrlBase(), '/'));
		$origin = preg_replace('#^(https?://[^/]+).*$#i', '$1', $root);

		$absolute = function($url) use ($origin, $root) {
			if (preg_match('#^https?://#i', $url)) {
				return $url;
			}
			return (strpos($url, '/') === 0) ? $origin.$url : $root.'/'.$url;
		};

		$onStorefront = (!$platform->isAdminArea() && PHP_SAPI !== 'cli');

		if ($onStorefront && ($languageTag === '' || $languageTag === KText::getLanguageTag())) {
			return $absolute((string) KLink::getShareableRoute($link));
		}

		if (method_exists($platform, 'getStorefrontRoute')) {
			try {
				$routed = (string) $platform->getStorefrontRoute($link, $languageTag);
				if ($routed !== '') {
					return $absolute($routed);
				}
			}
			catch (\Throwable $e) {
				KLog::log('Could not build the storefront address of "'.$link.'": '.$e->getMessage(), 'warning');
			}
		}

		return $root.'/'.$link;
	}

	// ================================================================================================
	// Mail
	// ================================================================================================

	/**
	 * @return string The store's name, as the mails and pages give it
	 */
	public static function getStoreName() {
		$store = ConfigboxStoreHelper::getStoreRecord();
		return ($store && !empty($store->shopname)) ? (string) $store->shopname : (string) KenedoPlatform::p()->getMailerFromName();
	}

	/**
	 * Runs something in another language (the invitee's) and comes back to the current one.
	 *
	 * @param string   $languageTag
	 * @param callable $callback
	 * @return mixed What the callback returned
	 */
	protected static function inLanguage($languageTag, $callback) {

		$current = (string) KText::getLanguageTag();
		$languageTag = (string) $languageTag;

		if ($languageTag === '' || $languageTag === $current) {
			return $callback();
		}

		KText::setLanguage($languageTag);

		try {
			return $callback();
		}
		finally {
			KText::setLanguage($current);
		}
	}

	/**
	 * What the invitation is for, as one sentence in the current language.
	 *
	 * @param object $invitation
	 * @param string $inviter
	 * @param string $storeName
	 * @return string
	 */
	public static function getPurposeText($invitation, $inviter, $storeName) {

		if ((string) $invitation->kind === self::KIND_SALES_PARTNER) {
			return sprintf(KText::_('INVITATION_MAIL_PURPOSE_PARTNER', '%1$s invites you to the partner area of %3$s, where you sign in for %2$s.'), $inviter, (string) $invitation->company_name, $storeName);
		}

		if (!empty($invitation->company_id)) {
			$roles = ConfigboxCommerce2Mandate::getRoles();
			$role = isset($roles[(string) $invitation->role]) ? $roles[(string) $invitation->role] : '';
			return sprintf(KText::_('INVITATION_MAIL_PURPOSE_COMPANY', '%1$s invites you to the customer account of %2$s at %3$s. Your role there: %4$s.'), $inviter, (string) $invitation->company_name, $storeName, $role);
		}

		return sprintf(KText::_('INVITATION_MAIL_PURPOSE_SINGLE', '%1$s invites you to a customer account at %2$s.'), $inviter, $storeName);
	}

	/**
	 * The invitation e-mail: who invites, what for, the button, how long the link works, the link.
	 *
	 * @param object $invitation
	 * @param string $token
	 * @return bool Whether the mailer took it
	 */
	public static function sendInvitationMail($invitation, $token) {

		return self::inLanguage((string) $invitation->language_tag, function() use ($invitation, $token) {

			$storeName = self::getStoreName();
			$inviter = (trim((string) $invitation->invited_by_name) !== '') ? trim((string) $invitation->invited_by_name) : $storeName;
			$url = self::getAcceptUrl($token, (string) $invitation->language_tag);
			$days = max(1, (int) round((strtotime((string) $invitation->expires_at.' UTC') - time()) / 86400));
			// The invitee's day, not the inviter's (the store's zone for somebody without an account yet)
			$until = KenedoTimeHelper::getFormattedIn((string) $invitation->expires_at, 'date', ConfigboxTimeZoneHelper::getZoneForEmail((string) $invitation->email));

			$subject = sprintf(KText::_('INVITATION_MAIL_SUBJECT', 'Your invitation to %s'), $storeName);

			$expiry = ($days === 1)
				? sprintf(KText::_('INVITATION_MAIL_EXPIRY_ONE', 'The link works once and for one day, until %s.'), $until)
				: sprintf(KText::_('INVITATION_MAIL_EXPIRY', 'The link works once and for %1$s days, until %2$s.'), $days, $until);

			$html = self::mailParagraph(sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), trim((string) $invitation->first_name.' '.(string) $invitation->last_name)))
				.self::mailParagraph(self::getPurposeText($invitation, $inviter, $storeName));

			if (trim((string) $invitation->note) !== '') {
				$html .= '<blockquote class="invitation-note" style="margin:0 0 16px 0;padding:8px 12px;border-left:3px solid #cccccc;">'.nl2br(hsc(trim((string) $invitation->note))).'</blockquote>';
			}

			// Somebody with an account already (a supervisor's invitation) accepts with it - no new password.
			$hasAccount = !empty($invitation->invited_by_party_id) && self::findAccountWithoutLinking((string) $invitation->email) !== 0;

			$html .= ($hasAccount
					? self::mailParagraph(KText::_('INVITATION_MAIL_HOW_ACCOUNT', 'You have an account in our shop with this address already. Open the page behind this button, sign in with it if you are asked to, and accept:'))
						.self::mailButton($url, KText::_('INVITATION_MAIL_BUTTON_ACCOUNT', 'Accept the invitation'))
					: self::mailParagraph(KText::_('INVITATION_MAIL_HOW', 'Choose your password on the page behind this button - that is all it takes:'))
						.self::mailButton($url, KText::_('INVITATION_MAIL_BUTTON', 'Set your password and sign in')))
				.self::mailParagraph($expiry)
				.self::mailParagraph(KText::_('INVITATION_MAIL_PLAIN_LINK', 'If the button does not work, copy this address into your browser:'))
				.'<p class="invitation-link" style="margin:0 0 16px 0;word-break:break-all;"><a href="'.hsc($url).'">'.hsc($url).'</a></p>'
				.self::mailParagraph(KText::_('INVITATION_MAIL_IGNORE', 'If you did not expect this invitation, you can ignore this e-mail. Nothing happens unless you use the link.'));

			return self::send((string) $invitation->email, $subject, $html);
		});
	}

	/**
	 * The mail to somebody who had an account already: they were added, here is where to sign in.
	 *
	 * @param object $invitation
	 * @return bool
	 */
	public static function sendAddedMail($invitation) {

		return self::inLanguage((string) $invitation->language_tag, function() use ($invitation) {

			$storeName = self::getStoreName();
			$inviter = (trim((string) $invitation->invited_by_name) !== '') ? trim((string) $invitation->invited_by_name) : $storeName;
			$url = self::getStorefrontUrl(self::getLandingLink($invitation), (string) $invitation->language_tag);

			$subject = sprintf(KText::_('INVITATION_ADDED_MAIL_SUBJECT', 'You were added to %1$s at %2$s'), (string) $invitation->company_name, $storeName);

			if ((string) $invitation->kind === self::KIND_SALES_PARTNER) {
				$what = sprintf(KText::_('INVITATION_ADDED_MAIL_PARTNER', '%1$s added you to %2$s. From now on you sign in for %2$s in the partner area of %3$s - with the account and the password you have already.'), $inviter, (string) $invitation->company_name, $storeName);
			}
			else {
				$roles = ConfigboxCommerce2Mandate::getRoles();
				$role = isset($roles[(string) $invitation->role]) ? $roles[(string) $invitation->role] : '';
				$what = sprintf(KText::_('INVITATION_ADDED_MAIL_COMPANY', '%1$s added you to the customer account of %2$s at %3$s - with the account and the password you have already. Your role there: %4$s.'), $inviter, (string) $invitation->company_name, $storeName, $role);
			}

			$html = self::mailParagraph(sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), trim((string) $invitation->first_name.' '.(string) $invitation->last_name)))
				.self::mailParagraph($what);

			if (trim((string) $invitation->note) !== '') {
				$html .= '<blockquote class="invitation-note" style="margin:0 0 16px 0;padding:8px 12px;border-left:3px solid #cccccc;">'.nl2br(hsc(trim((string) $invitation->note))).'</blockquote>';
			}

			$html .= self::mailButton($url, KText::_('INVITATION_ADDED_MAIL_BUTTON', 'Sign in'))
				.self::mailParagraph(KText::_('INVITATION_MAIL_PLAIN_LINK', 'If the button does not work, copy this address into your browser:'))
				.'<p class="invitation-link" style="margin:0 0 16px 0;word-break:break-all;"><a href="'.hsc($url).'">'.hsc($url).'</a></p>'
				.self::mailParagraph(KText::_('INVITATION_ADDED_MAIL_QUESTIONS', 'If this was not meant for you, please tell us - just answer this e-mail.'));

			return self::send((string) $invitation->email, $subject, $html);
		});
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function mailParagraph($text) {
		return '<p style="margin:0 0 16px 0;font-size:14px;line-height:1.5;">'.hsc($text).'</p>';
	}

	/**
	 * A button that survives mail clients: a table cell with a background, the link inside.
	 *
	 * @param string $url
	 * @param string $label
	 * @return string
	 */
	protected static function mailButton($url, $label) {
		return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin:0 0 20px 0;"><tr>'
			.'<td class="invitation-button" bgcolor="#1d4ed8" style="border-radius:4px;background:#1d4ed8;">'
			.'<a href="'.hsc($url).'" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">'.hsc($label).'</a>'
			.'</td></tr></table>';
	}

	/**
	 * Sends one mail in the store's e-mail layout (the same frame the registration and invoice mails
	 * have: logo on top, the store's data below).
	 *
	 * @param string $to
	 * @param string $subject
	 * @param string $html The content, without the frame
	 * @return bool
	 */
	protected static function send($to, $subject, $html) {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$from = ($store && !empty($store->shopemailsales)) ? $store->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = ($store && !empty($store->shopname)) ? $store->shopname : KenedoPlatform::p()->getMailerFromName();

		$sent = false;
		$body = $html;

		try {

			$frame = KenedoView::getView('ConfigboxViewEmailtemplate');
			$frame->prepareTemplateVars();
			$frame->emailContent = $html;
			$body = $frame->getViewOutput('default');

			if (empty($from)) {
				KLog::log('This site has no sender address configured - the invitation e-mail "'.$subject.'" was not sent.', 'error');
			}
			else {
				$sent = (bool) KenedoPlatform::p()->sendEmail($from, $fromName, $to, $subject, $body, true);
			}
		}
		catch (\Throwable $e) {
			KLog::log('The invitation e-mail "'.$subject.'" could not be sent: '.$e->getMessage(), 'error');
		}

		// The body holds the link with the token: kept for this request's test seam only, never logged.
		self::$dispatched[] = array('to' => $to, 'subject' => $subject, 'body' => $body, 'sent' => $sent);

		return $sent;
	}

	// ================================================================================================
	// Webhooks
	// ================================================================================================

	/**
	 * @param string $event
	 * @param object $invitation
	 */
	protected static function dispatchEvent($event, $invitation) {

		ConfigboxWebhookEvents::emit($event, (int) $invitation->id, array(), array(), (string) (int) $invitation->resend_count);
	}

}
