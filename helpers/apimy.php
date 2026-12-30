<?php
defined('CB_VALID_ENTRY') or die();

/**
 * /cbx-api/v1/my - what one person sees of their own business, for a token bound to that person
 * with the party-side scopes (a customer API key, ConfigboxCustomerApiKeys, or a store-minted token
 * bound with --for-customer).
 *
 *   GET   my                          who the key acts as, what it may do, links           (any bound party-side token)
 *   GET   my/quotes[/{id}]            the person's and their company's quotes              account:view
 *   GET   my/orders[/{id}]            the same for orders                                  account:view
 *   GET   my/company                  their company                                        account:view
 *   GET   my/customers[/{id}]         a sales partner's customers                          partner:view
 *   POST  my/customers                add one                                              partner:manage
 *   PATCH my/customers/{id}           change one                                           partner:manage
 *
 * With partner:view, my/quotes and my/orders also list the documents of the partner's customers.
 *
 * Every read goes through ConfigboxApiRepresentation::filter() with the person as a PARTY viewer, the
 * same filter the storefront agents read through: another customer's document is not filtered down,
 * it is not there - 404, never 403, so a key cannot probe which ids exist.
 */
class ConfigboxApiMyHelper {

	const DEFAULT_LIMIT = 50;
	const MAX_LIMIT = 200;

	/**
	 * Whether a key reads the person's company as well: the company itself, and the quotes and orders of colleagues.
	 *
	 * @param object $token
	 * @return bool
	 */
	public static function seesCompany($token) {
		return ConfigboxApiTokenHelper::hasScope($token, self::scope(ConfigboxApiTokenHelper::AREA_COMPANY, ConfigboxApiTokenHelper::LEVEL_VIEW));
	}

	/**
	 * GET my.
	 *
	 * @param object $token
	 * @param int    $partyId
	 * @param string $baseUrl The /cbx-api/v1 URL
	 * @return array
	 */
	public static function getAccount($token, $partyId, $baseUrl) {

		$cbUserId = ConfigboxApiTokenHelper::getBoundUserId($token);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `billing_first_name`, `billing_last_name`, `billing_email`, `billing_company_name` FROM `#__cbx_users` WHERE `id` = :id", array('id' => $cbUserId));
		$user = $db->loadObject();

		$company = $partyId ? ConfigboxCommerce2Company::getCompanyForParty($partyId) : null;
		$partner = $partyId ? ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) : null;
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;
		$scopes = ConfigboxApiTokenHelper::getScopes($token);

		$links = array('self' => $baseUrl.'/my');
		if (ConfigboxApiTokenHelper::hasScope($token, self::scope(ConfigboxApiTokenHelper::AREA_ACCOUNT, ConfigboxApiTokenHelper::LEVEL_VIEW))) {
			$links['quotes'] = $baseUrl.'/my/quotes';
			$links['orders'] = $baseUrl.'/my/orders';
			$links['webhooks'] = $baseUrl.'/my/webhooks';
		}
		if (self::seesCompany($token)) {
			$links['company'] = $baseUrl.'/my/company';
		}
		if ($partner && ConfigboxApiTokenHelper::hasScope($token, self::scope(ConfigboxApiTokenHelper::AREA_PARTNER, ConfigboxApiTokenHelper::LEVEL_VIEW))) {
			$links['customers'] = $baseUrl.'/my/customers';
		}

		return array(
			'person' => array(
				'partyId'   => $partyId ?: null,
				'name'      => $user ? trim($user->billing_first_name.' '.$user->billing_last_name) : '',
				'email'     => $user ? (string) $user->billing_email : '',
			),
			'company' => $company ? array('id' => (int) $company->id, 'name' => (string) (isset($company->name) ? $company->name : $user->billing_company_name), 'role' => $membership ? (string) $membership->role : null) : null,
			'salesPartner' => $partner ? array('id' => (int) $partner->id) : null,
			// The currency the person sees prices and new quotes in: the company's preferred one, else
			// the account's own, else the store's default (null) - enabled currencies only.
			'preferredCurrency' => self::preferredCurrency($cbUserId),
			'key' => array(
				'id'      => (int) $token->id,
				'name'    => (string) $token->name,
				'preset'  => isset($token->level) && $token->level !== '' ? (string) $token->level : null,
				'scopes'  => $scopes,
				'expires' => ConfigboxApiRepresentation::dateTime($token->expires),
				'customerKey' => ConfigboxCustomerApiKeys::isCustomerKey($token),
			),
			'links' => $links,
		);
	}

	/**
	 * @param int $cbUserId
	 * @return array|null id, code - null when the store's default currency applies
	 */
	protected static function preferredCurrency($cbUserId) {
		try {
			$currency = $cbUserId ? ConfigboxDocumentCurrency::getPreferredForCbUser((int) $cbUserId) : null;
		}
		catch (Exception $e) {
			$currency = null;
		}
		return $currency ? array('id' => (int) $currency->id, 'code' => (string) $currency->code) : null;
	}

	/**
	 * The ids of the quotes or orders a person may list.
	 *
	 * @param string $type          quote|order
	 * @param int    $partyId
	 * @param bool   $withPartner   Include the documents of the sales partner's customers
	 * @param int    $limit
	 * @param int    $offset
	 * @return array{ids: int[], total: int, limit: int, offset: int}
	 */
	public static function listDocumentIds($type, $partyId, $withPartner, $limit, $offset, $withCompany = true) {

		$table = ($type === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$limit = max(1, min(self::MAX_LIMIT, (int) $limit ?: self::DEFAULT_LIMIT));
		$offset = max(0, (int) $offset);

		$where = self::documentCondition($partyId, $withPartner, ($type === 'quote') ? 'quote' : 'order', $withCompany);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE ".$where);
		$total = (int) $db->loadResult();

		$db->setQuery("SELECT `id` FROM `".$table."` WHERE ".$where." ORDER BY `id` DESC LIMIT ".$offset.", ".$limit);
		$ids = $db->loadResultList();

		return array('ids' => $ids ? array_map('intval', $ids) : array(), 'total' => $total, 'limit' => $limit, 'offset' => $offset);
	}

	/**
	 * Whether a person may read one quote or order.
	 *
	 * @param string $type
	 * @param int    $id
	 * @param int    $partyId
	 * @param bool   $withPartner
	 * @return bool
	 */
	public static function mayReadDocument($type, $id, $partyId, $withPartner, $withCompany = true) {
		$table = ($type === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE `id` = ".(int) $id." AND ".self::documentCondition($partyId, $withPartner, ($type === 'quote') ? 'quote' : 'order', $withCompany));
		return ((int) $db->loadResult()) > 0;
	}

	/**
	 * The SQL condition for "documents of this person". Without the partner scope it is the person,
	 * and with the company their organizations and colleagues - what the customer area lists. With it, the full
	 * visibility of the person (Commerce2QuoteService::visibilityCondition()), which adds the
	 * customers a sales partner keeps and the partner's documents.
	 *
	 * @param int    $partyId
	 * @param bool   $withPartner
	 * @param string $document quote | order
	 * @param bool   $withCompany The documents of the person's organization and colleagues as well
	 * @return string
	 */
	protected static function documentCondition($partyId, $withPartner, $document = '', $withCompany = true) {

		$partyId = (int) $partyId;

		if ($partyId <= 0) {
			return '0';
		}

		if ($withPartner) {
			return Commerce2QuoteService::visibilityCondition($partyId, '', $document);
		}

		$acting = !$withCompany ? array($partyId) : array_values(array_unique(array_map('intval', array_merge(
			ConfigboxCommerce2Party::getActingPartyIds($partyId),
			ConfigboxCommerce2Mandate::getColleagueIds($partyId)
		))));

		if (!$acting) {
			return '0';
		}

		$in = implode(',', $acting);

		$condition = "(`author_party_id` IN (".$in.") OR `customer_party_id` IN (".$in."))";

		// An order that waits for its online payment is nobody's yet (ConfigboxCommerce2Provisional)
		return ($document === 'order') ? "(".$condition." AND ".ConfigboxCommerce2Provisional::sqlVisible().")" : $condition;
	}

	/**
	 * A sales partner person's customers, as party representations.
	 *
	 * @param int $partyId
	 * @return array[]
	 */
	public static function listCustomers($partyId) {

		$viewer = ConfigboxApiViewer::party($partyId);
		$items = array();

		foreach (ConfigboxCommerce2Party::listCustomersForAgent($partyId) as $row) {
			$representation = ConfigboxApiRepresentation::filter('party', ConfigboxApiRepresentation::get('party', (int) $row->id), $viewer);
			if ($representation !== null) {
				$items[] = $representation;
			}
		}

		return $items;
	}

	/**
	 * The fields a partner may send for a customer, in the API's camelCase, mapped to the columns
	 * ConfigboxCommerce2Party::saveCustomerForAgent() takes.
	 *
	 * @param array $body
	 * @return array
	 * @throws KenedoValidationException on an unknown field
	 */
	public static function mapCustomerFields(array $body) {

		$map = array(
			'kind' => 'kind', 'displayName' => 'display_name', 'firstName' => 'first_name', 'lastName' => 'last_name',
			'email' => 'email', 'phone' => 'phone', 'taxId' => 'tax_id', 'isAnonymous' => 'is_anonymous',
		);

		$fields = array();

		foreach ($body as $key => $value) {
			if (!isset($map[$key])) {
				throw new KenedoValidationException('Unknown field "'.$key.'". A customer takes: '.implode(', ', array_keys($map)).'.');
			}
			$fields[$map[$key]] = $value;
		}

		return $fields;
	}

	/**
	 * @param string $area
	 * @param string $level
	 * @return string
	 */
	public static function scope($area, $level) {
		return ConfigboxApiTokenHelper::scope($area, $level);
	}

}
