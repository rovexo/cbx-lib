<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeFields;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeRequests;
use Rovexo\CbxCore\Customer\Companies\CompanyChanges;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;

/**
 * ConfigboxCommerce2CompanyChange - the name from before the namespaces: a company asks the store to change its
 * company details, and the store decides. Every method forwards to a service; new code asks for that.
 *
 * Two kinds of company ask: a sales partner (anybody who signs in for it, in the partner area or through their
 * AI agent with cbx_shop_request_company_change) and a direct customer's company account (its administrators, in
 * the customer area's Company tab). Either proposes new values for the company's profile fields or only writes a
 * message. The proposal waits in #__cbx_company_change_request; the company record stays as it is. The store then
 * either saves the company's form - that applies the request (ConfigboxControllerCompanies::afterStore()) - or
 * declines it with a note. One open request per company: asking again replaces what waits.
 *
 * Rovexo\CbxCore\Customer\Companies:
 *   CompanyChangeFields    the fields a change may be asked for per kind of company, a company's values of them,
 *                          the rules for proposed values, and a value as a person reads it
 *   CompanyChangeRequests  the requests as they are read: one, a company's newest, the one that waits, all that
 *                          wait, the names of the statuses, and what is said about a request (project())
 *   CompanyChanges         asking (file()), taking back (withdraw()), applying (markApplied()) and declining
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none); a request by its id or of a
 * company has its ids and switches as numbers, the rows of the list of what waits have them as text - as before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCommerce2CompanyChange {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const STATUS_PENDING   = CompanyChangeRequests::STATUS_PENDING;
	const STATUS_APPLIED   = CompanyChangeRequests::STATUS_APPLIED;
	const STATUS_DECLINED  = CompanyChangeRequests::STATUS_DECLINED;
	const STATUS_WITHDRAWN = CompanyChangeRequests::STATUS_WITHDRAWN;

	/** The kind in the Account requests screen (ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()) */
	const REQUEST_TYPE = CompanyChangeRequests::REQUEST_TYPE;

	/** The profile fields only a sales partner has - a direct customer's company is not asked for them. */
	const PARTNER_ONLY_FIELDS = CompanyChangeFields::PARTNER_ONLY;

	/**
	 * The company fields a change may be asked for.
	 *
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_* - the fields of that kind of company;
	 *                            '' for every field there is (to name a field whatever company it is of)
	 * @return array[] name => field as ConfigboxCommerce2Partner::getApplicationFields() gives it
	 * @see CompanyChangeFields::getFor()
	 */
	public static function getFields($companyType = '') {
		return Cbx::get(CompanyChangeFields::class)->getFor(is_string($companyType) ? $companyType : '');
	}

	/**
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_*
	 * @return bool Whether a company of this kind may ask for a change
	 * @see CompanyChangeFields::isPossibleFor()
	 */
	public static function isPossibleFor($companyType) {
		return Cbx::get(CompanyChangeFields::class)->isPossibleFor((string) $companyType);
	}

	/**
	 * @return string[] status => what it is called
	 * @see CompanyChangeRequests::getStatusLabels()
	 */
	public static function getStatusLabels() {
		return Cbx::get(CompanyChangeRequests::class)->getStatusLabels();
	}

	/**
	 * @param int $requestId
	 * @return object|null
	 * @see CompanyChangeRequests::get()
	 */
	public static function getRequest($requestId) {
		return Cbx::get(CompanyChangeRequests::class)->get((int) $requestId);
	}

	/**
	 * @param int $companyId
	 * @return object|null The request that waits for the store, if one does
	 * @see CompanyChangeRequests::getOpen()
	 */
	public static function getOpen($companyId) {
		return Cbx::get(CompanyChangeRequests::class)->getOpen((int) $companyId);
	}

	/**
	 * @param int $companyId
	 * @return object|null The company's newest request, whatever became of it
	 * @see CompanyChangeRequests::getLatest()
	 */
	public static function getLatest($companyId) {
		return Cbx::get(CompanyChangeRequests::class)->getLatest((int) $companyId);
	}

	/**
	 * The company's current values of the fields a change may be asked for.
	 *
	 * @param object $company #__cbx_company row
	 * @return string[] name => value ('' for none)
	 * @see CompanyChangeFields::getCurrentValues()
	 */
	public static function getCurrentValues($company) {
		return Cbx::get(CompanyChangeFields::class)->getCurrentValues(is_object($company) ? $company : new stdClass());
	}

	/**
	 * Checks proposed values: required fields stay filled, e-mail, country and website are what they say. Only
	 * the fields sent are looked at.
	 *
	 * @param array  $input       name => value
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_* - whose fields are looked at
	 * @return string[] name => cleaned value
	 * @throws KenedoValidationException with every problem, each on its field
	 * @see CompanyChangeFields::validate()
	 */
	public static function validate(array $input, $companyType = CompanyTypes::SALES_PARTNER) {
		return Cbx::get(CompanyChangeFields::class)->validate($input, is_string($companyType) ? $companyType : '');
	}

	/**
	 * A company asks for a change. Only fields whose value differs from the company's are kept as proposed; a
	 * request with no such field needs a message. An open request is replaced.
	 *
	 * @param int    $companyId The sales partner or the direct customer's company (#__cbx_company)
	 * @param int    $partyId   Who asks (a person who signs in for it)
	 * @param array  $values    name => proposed value (fields not sent stay as they are)
	 * @param string $message   What they want to tell the store
	 * @param bool   $viaAgent  Asked through an AI agent
	 * @return object The request
	 * @throws KenedoValidationException
	 * @see CompanyChanges::file()
	 */
	public static function file($companyId, $partyId, array $values, $message, $viaAgent = false) {
		try {
			return Cbx::get(CompanyChanges::class)->file((int) $companyId, (int) $partyId, $values, (is_scalar($message) || $message === null) ? (string) $message : '', (bool) $viaAgent);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

	/**
	 * The company takes back what waits.
	 *
	 * @param int $companyId
	 * @return object The request, withdrawn
	 * @throws KenedoValidationException when nothing waits
	 * @see CompanyChanges::withdraw()
	 */
	public static function withdraw($companyId) {
		return Cbx::get(CompanyChanges::class)->withdraw((int) $companyId);
	}

	/**
	 * The store saved the company's form with the request in it: the request is applied. What was saved (which
	 * may differ from the proposal) is kept, and the company is told.
	 *
	 * @param int $companyId
	 * @param int $staffUserId
	 * @return object|null The request, applied; null when none waited
	 * @see CompanyChanges::markApplied()
	 */
	public static function markApplied($companyId, $staffUserId) {
		try {
			return Cbx::get(CompanyChanges::class)->markApplied((int) $companyId, (int) $staffUserId);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

	/**
	 * The store declines: the company stays as it is, the company gets the note.
	 *
	 * @param int    $companyId
	 * @param string $note
	 * @param int    $staffUserId
	 * @return object The request, declined
	 * @throws KenedoValidationException
	 * @see CompanyChanges::decline()
	 */
	public static function decline($companyId, $note, $staffUserId) {
		try {
			return Cbx::get(CompanyChanges::class)->decline((int) $companyId, (is_scalar($note) || $note === null) ? (string) $note : '', (int) $staffUserId);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

	/**
	 * A field's value as a person reads it: a country by its name.
	 *
	 * @param string $name
	 * @param string $value
	 * @return string
	 * @see CompanyChangeFields::getDisplayValue()
	 */
	public static function displayValue($name, $value) {
		return Cbx::get(CompanyChangeFields::class)->getDisplayValue((is_scalar($name) || $name === null) ? (string) $name : '', (string) $value);
	}

	/**
	 * The requests that wait, for the Account requests screen and the dashboard - only the companies a regional
	 * sales manager looks after for them.
	 *
	 * @return object[] with request_type, display_name, company_name, created_at, info, similar
	 * @see CompanyChangeRequests::getWaiting()
	 */
	public static function getQueueRows() {
		return Cbx::get(CompanyChangeRequests::class)->getWaiting();
	}

	/**
	 * @return int How many wait (as getQueueRows() sees them)
	 * @see CompanyChangeRequests::countWaiting()
	 */
	public static function countPending() {
		return Cbx::get(CompanyChangeRequests::class)->countWaiting();
	}

	/**
	 * What the agent tool and the partner area say about a request.
	 *
	 * @param object|null $request
	 * @return array|null
	 * @see CompanyChangeRequests::project()
	 */
	public static function project($request) {
		// What is something but no record says as little as a record without anything, as it always did
		return Cbx::get(CompanyChangeRequests::class)->project($request ? (is_object($request) ? $request : new stdClass()) : null);
	}

}
