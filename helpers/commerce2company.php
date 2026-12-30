<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyCountries;
use Rovexo\CbxCore\Customer\Companies\CompanyCustomerGroups;
use Rovexo\CbxCore\Customer\Companies\CompanyMemory;
use Rovexo\CbxCore\Customer\Companies\CompanyProfiles;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Companies\CompanyUsers;
use Rovexo\CbxCore\Customer\Companies\NewCompanies;

/**
 * ConfigboxCommerce2Company - the name from before the namespaces: the companies people buy for and sell for.
 * Every method forwards to a service; new code asks for that.
 *
 * Whoever signs in is a person; the store deals with their COMPANY. A company is one `cbx_company` row (plus the
 * organization party that stands for it on documents), and its people are the person parties tied to that party
 * by a `works_at` relationship, each with a `cbx_company_user` row. A person belongs to one company.
 *
 * `company_type` says what the company is to the store: a sales_partner sells the store's products on
 * (ConfigboxCommerce2Partner reads everything a partner has), a direct_customer buys for itself and its people
 * carry a role and order limits (ConfigboxCommerce2Mandate).
 *
 * Rovexo\CbxCore\Customer\Companies:
 *   Companies              a company by its id, the company of a person and of a customer record
 *   CompanyTypes           the two kinds of company and their names
 *   CompanyCountries       the country of a two-letter code, and the code of a country
 *   CompanyCustomerGroups  the customer group a company gives its people, the store's default group and the
 *                          group a sales partner gets when nobody chose one
 *   CompanyProfiles        what a customer record says about the customer's company
 *   NewCompanies           creates a company, alone or from a customer record with the customer in it
 *   CompanyUsers           the records of a company's people, and their roles by the company's type
 *   CompanyMemory          forgets what the request read about companies (forget() is flushCache())
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none); a company is the row of
 * `cbx_company` with every value as text, as before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCommerce2Company {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const TYPE_SALES_PARTNER = CompanyTypes::SALES_PARTNER;
	const TYPE_DIRECT_CUSTOMER = CompanyTypes::DIRECT_CUSTOMER;

	/**
	 * @return string[] type => label
	 * @see CompanyTypes::getLabels()
	 */
	public static function getTypes() {
		return Cbx::get(CompanyTypes::class)->getLabels();
	}

	/**
	 * @param string|null $code Two-letter country code
	 * @return int|null The id of that country in the store's list, NULL when it has none
	 * @see CompanyCountries::getIdOfCode()
	 */
	public static function getCountryIdForCode($code) {
		return Cbx::get(CompanyCountries::class)->getIdOfCode((string) $code);
	}

	/**
	 * @param int|null $countryId
	 * @return string|null The country's two-letter code, NULL when there is no such country
	 * @see CompanyCountries::getCodeOfId()
	 */
	public static function getCountryCodeForId($countryId) {
		return Cbx::get(CompanyCountries::class)->getCodeOfId((int) $countryId);
	}

	/**
	 * @param int $companyId
	 * @return KenedoObject|null The cbx_company row.
	 * @see Companies::get()
	 */
	public static function getCompany($companyId) {
		return Cbx::get(Companies::class)->get((int) $companyId);
	}

	/**
	 * The company a person belongs to - of either type, whatever its status.
	 *
	 * @param int $personPartyId
	 * @return object|null The cbx_company row.
	 * @see Companies::getOfPerson()
	 */
	public static function getCompanyForParty($personPartyId) {
		return Cbx::get(Companies::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The cbx_company row of the shop account's company.
	 * @see Companies::getOfCustomer()
	 */
	public static function getCompanyForCbUser($cbUserId) {
		return Cbx::get(Companies::class)->getOfCustomer((int) $cbUserId);
	}

	/**
	 * The customer group a logged-in platform user gets from their company: the one place "group by company" is
	 * decided. A company that is suspended, or that names no group, decides nothing.
	 *
	 * @param int $platformUserId
	 * @return int|null
	 * @see CompanyCustomerGroups::getOfAccount()
	 */
	public static function getCustomerGroupIdForPlatformUser($platformUserId) {
		return Cbx::get(CompanyCustomerGroups::class)->getOfAccount((int) $platformUserId);
	}

	/**
	 * The store's default customer group: the setting, else the group with the lowest id.
	 *
	 * @return int|null
	 * @see CompanyCustomerGroups::getStoreDefault()
	 */
	public static function getStoreDefaultGroupId() {
		return Cbx::get(CompanyCustomerGroups::class)->getStoreDefault();
	}

	/**
	 * The customer group a sales partner gets when nobody chose one: the group most of the given people are in,
	 * else the store's default group.
	 *
	 * @param int[] $personPartyIds The people who sign in for the company, if any are known yet
	 * @return int|null
	 * @see CompanyCustomerGroups::getDefaultOfPartner()
	 */
	public static function getDefaultPartnerGroupId(array $personPartyIds = array()) {
		return Cbx::get(CompanyCustomerGroups::class)->getDefaultOfPartner(array_map('intval', $personPartyIds));
	}

	/**
	 * What a shop account's record says about its company - the starting point for a company record made from it.
	 *
	 * @param int $cbUserId
	 * @return object|null NULL when there is no such shop account
	 * @see CompanyProfiles::getOfCustomer()
	 */
	public static function getProfileFromCbUser($cbUserId) {
		return Cbx::get(CompanyProfiles::class)->getOfCustomer((int) $cbUserId);
	}

	/**
	 * Creates a company: approved, inheriting the store's prices, allowed to place orders.
	 *
	 * @param string $type    A TYPE_* constant
	 * @param object $profile Company columns by name; company_name is required. With party_id the company stands
	 *                        on an existing party.
	 * @return object The cbx_company row
	 * @throws KenedoValidationException
	 * @see NewCompanies::create()
	 */
	public static function create($type, $profile) {
		return Cbx::get(NewCompanies::class)->create((is_scalar($type) || $type === null) ? (string) $type : '', is_object($profile) ? $profile : new stdClass());
	}

	/**
	 * Makes a company from what a shop account's record says and puts the account's person in it.
	 *
	 * @param int    $cbUserId
	 * @param string $type A TYPE_* constant
	 * @return object The cbx_company row
	 * @throws KenedoValidationException
	 * @see NewCompanies::createForCustomer()
	 */
	public static function createForCbUser($cbUserId, $type = self::TYPE_DIRECT_CUSTOMER) {
		return Cbx::get(NewCompanies::class)->createForCustomer((int) $cbUserId, (is_scalar($type) || $type === null) ? (string) $type : '');
	}

	/**
	 * Records a person as a company's user (the works_at relationship is the fact, this row is its record).
	 *
	 * @param int $companyId
	 * @param int $personPartyId
	 * @see CompanyUsers::mark()
	 */
	public static function markUser($companyId, $personPartyId) {
		Cbx::get(CompanyUsers::class)->mark((int) $companyId, (int) $personPartyId);
	}

	/**
	 * Brings a company's people in line with its type: roles in a company that buys for itself, none (and no
	 * limits) at a sales partner.
	 *
	 * @param int $companyId
	 * @see CompanyUsers::applyType()
	 */
	public static function applyTypeToUsers($companyId) {
		Cbx::get(CompanyUsers::class)->applyType((int) $companyId);
	}

	/**
	 * Forgets that a person was a company's user (after their works_at relationship is gone).
	 *
	 * @param int $personPartyId
	 * @param int $companyPartyId
	 * @see CompanyUsers::unmark()
	 */
	public static function unmarkUser($personPartyId, $companyPartyId) {
		Cbx::get(CompanyUsers::class)->unmark((int) $personPartyId, (int) $companyPartyId);
	}

	/**
	 * After anything that changes who belongs where, or a company's group.
	 *
	 * @see CompanyMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(CompanyMemory::class)->forget();
	}

}
