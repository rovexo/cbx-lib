<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeMails;
use Rovexo\CbxCore\Customer\Partners\PartnerRequestMails;
use Rovexo\CbxCore\Customer\Partners\PartnerWelcomeMails;
use Rovexo\CbxCore\Customer\Partners\PartnerWelcomeTexts;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;
use Rovexo\CbxCore\Sales\Commerce\MailAddressLists;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * ConfigboxCommerce2PartnerMail - the name from before the namespaces: the e-mails around sales partners and
 * around a company's request to change its details. Every method forwards to a service; new code asks for that.
 *
 *   1. TO THE STORE, when somebody asks for a sales partner account: the people who decide these requests get
 *      what was said and a link to the list of requests.
 *   2. TO THE APPLICANT, when the request was filed: that it arrived, and that they will hear.
 *   3. TO THE COMPANY, when it is approved: the welcome e-mail, with the text the store wrote in the settings -
 *      per language, with placeholders. Sent automatically on approval when the store switched that on, and by
 *      hand from the partner record at any time.
 *   4. TO THE APPLICANT, when the request is declined: that it was, with what the store wrote.
 *   5. TO THE STORE and TO THE COMPANY, about a request to change the company's details.
 *
 * All are written as plain text and sent in the store's e-mail frame. A mail that cannot be sent never fails
 * the thing that triggered it; the failure is logged.
 *
 * Rovexo\CbxCore\Customer\Partners:
 *   PartnerRequestMails   1, 2 and 4, and who is told about a new request
 *   PartnerWelcomeTexts   the welcome text per language, its placeholders and what they stand for
 *   PartnerWelcomeMails   3: to the person just approved, to the whole company, and the draft
 * Rovexo\CbxCore\Customer\Companies\CompanyChangeMails - 5
 * Rovexo\CbxCore\Sales\Commerce:
 *   CommerceMailer        sends one plain-text mail in the store's frame, and keeps what went to the mailer
 *   MailLinks             the storefront and back-office addresses a mail names
 *   MailAddressLists      a list of addresses as somebody typed it
 *
 * $dispatched: the services keep what went to the mailer in CommerceMailer. Every method here that can send
 * adds what its call sent to $dispatched, so the test automation of every platform reads and empties it as
 * before; keepDispatched() does the same for a caller that used the services directly.
 *
 * The classes that extend this one (the mails about AI agents, account security and customer webhooks) keep
 * send(), getStorefrontUrl() and siteRoot(); their own MAIL_TYPE is what the observers get.
 *
 * Settings (the Commerce settings):
 *   partner_welcome_auto             1|0 - send the welcome e-mail on approval
 *   partner_welcome_subject_<tag>    per language tag, e.g. partner_welcome_subject_en-GB
 *   partner_welcome_body_<tag>
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see ConfigboxCommerce2Partner::apply(), ConfigboxCommerce2Partner::decideEmployee()
 */
class ConfigboxCommerce2PartnerMail {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'partner';

	/** Every mail of this request, for the test seam: array(to, cc, subject, body, html, text, sent, kind). */
	public static $dispatched = array();

	/**
	 * Adds what the services sent to the mailer since the last call to $dispatched. Every method here that can
	 * send does it; call it after using the services directly, before reading $dispatched.
	 *
	 * @see CommerceMailer::takeNew()
	 */
	public static function keepDispatched() {
		foreach (Cbx::get(CommerceMailer::class)->takeNew() as $entry) {
			self::$dispatched[] = $entry;
		}
	}

	/**
	 * @return string[] The addresses told about a new application. Empty = nobody is told.
	 * @see PartnerRequestMails::getStoreAddresses()
	 */
	public static function getNotifyAddresses() {
		return Cbx::get(PartnerRequestMails::class)->getStoreAddresses();
	}

	/**
	 * @param string $text Addresses separated by commas, semicolons, spaces or line breaks.
	 * @return string[] The valid ones, once each.
	 * @see MailAddressLists::parse()
	 */
	public static function parseAddresses($text) {
		return Cbx::get(MailAddressLists::class)->parse((string) $text);
	}

	/**
	 * @param string $text
	 * @return string[] What in the text is not an e-mail address - for telling the admin what was dropped.
	 * @see MailAddressLists::getInvalid()
	 */
	public static function invalidAddresses($text) {
		return Cbx::get(MailAddressLists::class)->getInvalid((string) $text);
	}

	/**
	 * @return bool Whether approving somebody sends the welcome e-mail by itself
	 * @see PartnerWelcomeTexts::isAutomatic()
	 */
	public static function welcomeIsAutomatic() {
		return Cbx::get(PartnerWelcomeTexts::class)->isAutomatic();
	}

	/**
	 * @return string[] The placeholders the welcome text may use, with what each one stands for.
	 * @see PartnerWelcomeTexts::getPlaceholders()
	 */
	public static function getPlaceholders() {
		return Cbx::get(PartnerWelcomeTexts::class)->getPlaceholders();
	}

	/**
	 * @return string
	 * @see PartnerWelcomeTexts::getDefaultSubject()
	 */
	public static function getDefaultWelcomeSubject() {
		return Cbx::get(PartnerWelcomeTexts::class)->getDefaultSubject();
	}

	/**
	 * @return string
	 * @see PartnerWelcomeTexts::getDefaultBody()
	 */
	public static function getDefaultWelcomeBody() {
		return Cbx::get(PartnerWelcomeTexts::class)->getDefaultBody();
	}

	/**
	 * @param string $languageTag
	 * @return string[] array(subject, body) for that language - the store's text, else the built-in default.
	 * @see PartnerWelcomeTexts::getOfLanguage()
	 */
	public static function getWelcomeText($languageTag) {
		return Cbx::get(PartnerWelcomeTexts::class)->getOfLanguage((string) $languageTag);
	}

	/**
	 * Tells the people who decide these requests that somebody asked for a sales partner account.
	 *
	 * @param int $employeeId The request (cbx_company_user).
	 * @return int How many were told.
	 * @see PartnerRequestMails::tellStore()
	 */
	public static function notifyStoreOfApplication($employeeId) {
		try {
			return Cbx::get(PartnerRequestMails::class)->tellStore((int) $employeeId);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Tells the people who decide these requests that a company asks for a change of its company details: who,
	 * what (was -> proposed), their message, and where to decide.
	 *
	 * @param object $request ConfigboxCommerce2CompanyChange::getRequest()
	 * @param object $company #__cbx_company row
	 * @return int How many it went out to
	 * @see CompanyChangeMails::tellStore()
	 */
	public static function notifyStoreOfChangeRequest($request, $company) {
		try {
			return Cbx::get(CompanyChangeMails::class)->tellStore(is_object($request) ? $request : null, is_object($company) ? $company : new stdClass());
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Tells the company (whoever asked, else the company's address) what became of their change request.
	 *
	 * @param object $request ConfigboxCommerce2CompanyChange::getRequest(), decided
	 * @param object $company #__cbx_company row
	 * @return bool Whether it went out
	 * @see CompanyChangeMails::tellCompany()
	 */
	public static function notifyPartnerOfChangeDecision($request, $company) {
		try {
			return Cbx::get(CompanyChangeMails::class)->tellCompany(is_object($request) ? $request : new stdClass(), is_object($company) ? $company : new stdClass());
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Tells the applicant that the request arrived.
	 *
	 * @param int $employeeId The request (cbx_company_user).
	 * @return bool Whether it went out.
	 * @see PartnerRequestMails::confirmToApplicant()
	 */
	public static function confirmApplicationToApplicant($employeeId) {
		try {
			return Cbx::get(PartnerRequestMails::class)->confirmToApplicant((int) $employeeId);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Tells the applicant that the request was declined, with the store's message to them when it wrote one.
	 *
	 * @param int $employeeId The request (cbx_company_user), already set to rejected.
	 * @return bool Whether it went out.
	 * @see PartnerRequestMails::tellOfDecline()
	 */
	public static function sendDeclineToApplicant($employeeId) {
		try {
			return Cbx::get(PartnerRequestMails::class)->tellOfDecline((int) $employeeId);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Sends the welcome e-mail to one person - the one the store just approved.
	 *
	 * @param int $employeeId
	 * @return string[] The address it went to. Empty when they have none or no company, or the mailer failed.
	 * @see PartnerWelcomeMails::sendToEmployee()
	 */
	public static function sendWelcomeToEmployee($employeeId) {
		try {
			return Cbx::get(PartnerWelcomeMails::class)->sendToEmployee((int) $employeeId);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Sends the welcome e-mail to the whole company (the back office's "send it again").
	 *
	 * @param int         $partnerId
	 * @param string|null $subject What the store wrote for this one mail instead of the prepared subject.
	 * @param string|null $body    The same for the text.
	 * @param string[]    $cc      Addresses that get a copy. The copy travels with the first e-mail.
	 * @return string[] The addresses it went to. Empty when there was nobody to send it to, or the mailer failed.
	 * @see PartnerWelcomeMails::sendToCompany()
	 */
	public static function sendWelcome($partnerId, $subject = null, $body = null, array $cc = array()) {
		try {
			return Cbx::get(PartnerWelcomeMails::class)->sendToCompany((int) $partnerId, ($subject === null) ? null : (string) $subject, ($body === null) ? null : (string) $body, $cc);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * The welcome e-mail as it would go to a company right now: who gets it, and the prepared subject and text
	 * with the placeholders filled in.
	 *
	 * @param int $partnerId
	 * @return array recipients (string[]), subject, body
	 * @see PartnerWelcomeMails::getDraft()
	 */
	public static function getWelcomeDraft($partnerId) {
		return Cbx::get(PartnerWelcomeMails::class)->getDraft((int) $partnerId);
	}

	/**
	 * @param object $partner Partner row as ConfigboxCommerce2Partner::getPartner() returns it.
	 * @return string[] placeholder => value
	 * @see PartnerWelcomeTexts::getValues()
	 */
	public static function getPlaceholderValues($partner) {
		return Cbx::get(PartnerWelcomeTexts::class)->getValues(is_object($partner) ? $partner : new stdClass());
	}

	/**
	 * A storefront page's address, for a mail - wherever the mail is sent from. It is in the language the mail
	 * is written in: a German mail leads to the German page.
	 *
	 * @param string $link The page's link before routing.
	 * @return string
	 * @see MailLinks::getStorefrontUrl()
	 */
	protected static function getStorefrontUrl($link) {
		return Cbx::get(MailLinks::class)->getStorefrontUrl((string) $link);
	}

	/**
	 * Sends one mail of the kind the class says it sends (MAIL_TYPE).
	 *
	 * @param string   $to
	 * @param string   $subject
	 * @param string   $body
	 * @param string[] $cc
	 * @param array    $button The mail's main action: array(url, label) - a button with the address below it; empty: the text as it is
	 * @return bool
	 * @see CommerceMailer::send()
	 */
	protected static function send($to, $subject, $body, array $cc = array(), array $button = array()) {
		try {
			return Cbx::get(CommerceMailer::class)->send((string) static::MAIL_TYPE, (string) $to, (string) $subject, (string) $body, $cc, $button);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * @return string The site's address, without a trailing slash and without the back office's own path.
	 * @see MailLinks::getSiteRoot()
	 */
	protected static function siteRoot() {
		return Cbx::get(MailLinks::class)->getSiteRoot();
	}

}
