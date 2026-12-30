<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Parties\AgentCustomers;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Parties\PartyMemberships;
use Rovexo\CbxCore\Customer\Parties\PartyRecords;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Customer\Parties\SalesAgents;

/**
 * ConfigboxCommerce2Party - the name from before the namespaces: the parties of Commerce (who a quote or an order
 * is for), from the person who is signed in to the customers an agent keeps. Every method forwards to a service;
 * new code asks for that.
 *
 * Rovexo\CbxCore\Customer\Parties:
 *   RequestParty      the party of the person who is signed in (getId(), getOrCreateId())
 *   Parties           the party of an account and of a customer record, the account of a party, the address to
 *                     reach a person at, the customer records behind a party
 *   PartyMemberships  the organizations a person works at, the people of an organization, whom a person acts as
 *   SalesAgents       who is a sales agent or staff, and who owns what an agent creates
 *   AgentCustomers    the customers an agent keeps: listFor(), get(), save(), create(), isOwnedBy()
 *   PartyRecords      a party's record before it is stored (blank()), and the storing of a person's party
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none) and results are what they were:
 * the account of a party is a text ('' for none), a customer in a list has its ids as numbers.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCommerce2Party {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** What a list of an agent's customers carries of each */
	const CUSTOMER_COLUMNS = AgentCustomers::COLUMNS;

	/**
	 * The party of the person who is signed in. Does not create one: for a page that only shows something.
	 *
	 * @return int|null Null if nobody is signed in or the person has no party yet
	 * @see RequestParty::getId()
	 */
	public static function getCurrentPartyId() {
		return Cbx::get(RequestParty::class)->getId();
	}

	/**
	 * The party of the person who is signed in, made at the first use: for a task that stores something for the
	 * person, and for the checkout.
	 *
	 * @return int
	 * @throws Exception when nobody is signed in
	 * @see RequestParty::getOrCreateId()
	 */
	public static function resolveOrCreateCurrentParty() {
		return Cbx::get(RequestParty::class)->getOrCreateId();
	}

	/**
	 * @param int|string $platformUserId The host's id of a website account
	 * @return int|null
	 * @see Parties::getIdOfAccount()
	 */
	public static function getPartyIdByPlatformUserId($platformUserId) {
		// A fraction and TRUE are asked about as the text PHP makes of them; a list and an object are nobody
		if (!is_int($platformUserId) && !is_string($platformUserId)) {
			$platformUserId = is_scalar($platformUserId) ? (string) $platformUserId : null;
		}
		return Cbx::get(Parties::class)->getIdOfAccount($platformUserId);
	}

	/**
	 * @param int $partyId
	 * @return string The host's id of the party's account, '' for a party without one
	 * @see Parties::getAccountId()
	 */
	public static function getPlatformUserIdOfParty($partyId) {
		$accountId = Cbx::get(Parties::class)->getAccountId((int) $partyId);
		return ($accountId === 0) ? '' : (string) $accountId;
	}

	/**
	 * The e-mail address to reach a person at: the party's own, else the one of the customer record of the same
	 * account.
	 *
	 * @param int $partyId
	 * @return string '' when neither has one
	 * @see Parties::getContactEmail()
	 */
	public static function getContactEmail($partyId) {
		return Cbx::get(Parties::class)->getContactEmail((int) $partyId);
	}

	/**
	 * The party of a customer record (#__cbx_users), for a caller without a session of the host.
	 *
	 * @param int  $cbUserId
	 * @param bool $create Create the party when the customer has an account but no party yet
	 * @return int|null
	 * @see Parties::getIdOfCustomer()
	 */
	public static function getPartyIdForCbUser($cbUserId, $create = true) {
		return Cbx::get(Parties::class)->getIdOfCustomer((int) $cbUserId, (bool) $create);
	}

	/**
	 * @param int $partyId
	 * @return int[] The customer records of the party's account
	 * @see Parties::getCustomerIds()
	 */
	public static function getCbUserIdsForParty($partyId) {
		return Cbx::get(Parties::class)->getCustomerIds((int) $partyId);
	}

	/**
	 * @param int $partyId
	 * @return int[] The organizations a person works at
	 * @see PartyMemberships::getOrganizationIds()
	 */
	public static function getOrganizationIds($partyId) {
		return Cbx::get(PartyMemberships::class)->getOrganizationIds((int) $partyId);
	}

	/**
	 * @param int $organizationPartyId
	 * @return int[] The people of an organization
	 * @see PartyMemberships::getMemberIds()
	 */
	public static function getMemberIds($organizationPartyId) {
		return Cbx::get(PartyMemberships::class)->getMemberIds((int) $organizationPartyId);
	}

	/**
	 * @param int $partyId
	 * @return int[] Every party a person may act as: itself and the organizations it works at
	 * @see PartyMemberships::getActingPartyIds()
	 */
	public static function getActingPartyIds($partyId) {
		return Cbx::get(PartyMemberships::class)->getActingPartyIds((int) $partyId);
	}

	/**
	 * @param int $partyId
	 * @return bool Whether the party belongs to an approved sales partner or is staff
	 * @see SalesAgents::isAgent()
	 */
	public static function isAgent($partyId) {
		return Cbx::get(SalesAgents::class)->isAgent((int) $partyId);
	}

	/**
	 * @param int $partyId
	 * @return bool Whether the party's account decides the store's approvals or prices quotes
	 * @see SalesAgents::isStaff()
	 */
	public static function isStaffParty($partyId) {
		return Cbx::get(SalesAgents::class)->isStaff((int) $partyId);
	}

	/**
	 * @param int    $agentPartyId
	 * @param string $term  Only those whose name or e-mail address has every word of it; '' for all
	 * @param int    $limit The most to return; 0 for all
	 * @return object[] The customers an agent may work for: its own and its company's
	 * @see AgentCustomers::listFor()
	 */
	public static function listCustomersForAgent($agentPartyId, $term = '', $limit = 0) {
		return Cbx::get(AgentCustomers::class)->listFor((int) $agentPartyId, (string) $term, (int) $limit);
	}

	/**
	 * @param int $customerPartyId
	 * @param int $agentPartyId
	 * @return object|null The customer as listCustomersForAgent() has it - null when it is not the agent's
	 * @see AgentCustomers::get()
	 */
	public static function getCustomerOfAgent($customerPartyId, $agentPartyId) {
		return Cbx::get(AgentCustomers::class)->get((int) $customerPartyId, (int) $agentPartyId);
	}

	/**
	 * @param int $agentPartyId
	 * @return int The party that owns a customer an agent creates: its approved sales company, else the agent
	 * @see SalesAgents::getOwnerPartyId()
	 */
	public static function getOwnerPartyIdForAgent($agentPartyId) {
		return Cbx::get(SalesAgents::class)->getOwnerPartyId((int) $agentPartyId);
	}

	/**
	 * Create a customer for an agent, or change one it owns.
	 *
	 * @param int   $agentPartyId
	 * @param array $fields   display_name, kind (person|organization), first_name, last_name, email, phone, tax_id,
	 *                        is_anonymous, preferred_currency_id
	 * @param int   $customerPartyId 0 to create
	 * @return int the customer's party id
	 * @throws KenedoValidationException when the data is refused or the customer is not the agent's
	 * @see AgentCustomers::save()
	 */
	public static function saveCustomerForAgent($agentPartyId, array $fields, $customerPartyId = 0) {
		return Cbx::get(AgentCustomers::class)->save((int) $agentPartyId, $fields, (int) $customerPartyId);
	}

	/**
	 * The older, narrower way in, kept for the storefront picker.
	 *
	 * @param int         $agentPartyId
	 * @param string      $displayName
	 * @param string|null $email
	 * @param bool        $isAnonymous
	 * @return int the new party id
	 * @throws Exception on a storage failure
	 * @see AgentCustomers::create()
	 */
	public static function createCustomerForAgent($agentPartyId, $displayName, $email = null, $isAnonymous = false) {
		return Cbx::get(AgentCustomers::class)->create(
			(int) $agentPartyId,
			is_scalar($displayName) ? (string) $displayName : (is_array($displayName) ? 'Array' : ''),
			($email === null) ? null : (is_scalar($email) ? (string) $email : (is_array($email) ? 'Array' : '')),
			(bool) $isAnonymous
		);
	}

	/**
	 * @param int $customerPartyId
	 * @param int $agentPartyId
	 * @return bool Whether a customer is the agent's - its own or its company's
	 * @see AgentCustomers::isOwnedBy()
	 */
	public static function agentOwnsCustomer($customerPartyId, $agentPartyId) {
		return Cbx::get(AgentCustomers::class)->isOwnedBy((int) $customerPartyId, (int) $agentPartyId);
	}

	/**
	 * @param KenedoModel $model The parties' model
	 * @return object A record with every stored property present, at its default
	 * @see PartyRecords::blank()
	 */
	public static function emptyPartyRecord($model) {
		return Cbx::get(PartyRecords::class)->blank($model);
	}

}
