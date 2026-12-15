<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Who gets the recommendations from the conversations with the AI assistant: per audience (catalog
 * & marketing, product owner, developers, the whole team) a list of user accounts - picked like the
 * approvers (3.8.290). The software vendor is no audience of people: it is the Insights Hub relay.
 *
 * No column and no table of its own - kept by ConfigboxRecommendationWorkflow in the Commerce settings
 * (`recommendation_recipients`). Reuses the list of accounts of Settings › Approvals (tmpl/accountlist.php,
 * assets/javascript/properties/accountList.js).
 *
 * On a record the value is the map: audience => {users: [ids]}. An API write takes the same map and
 * replaces it as a whole; the form posts every audience it shows.
 *
 * @see ConfigboxRecommendationWorkflow
 */
class KenedoPropertyRecommendationrecipients extends KenedoProperty {

	function getJsInitCallsOnce() {
		return array('configbox/properties/accountList::initOnce');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'object',
			'description' => 'Audience => the accounts that get its recommendations. Audiences: catalog, product-owner, developers, team (the software vendor\'s go to the Insights Hub relay, not to people). `users`: platform user ids - any account of the site. Writing replaces the whole map.',
			'additionalProperties' => array(
				'type' => 'object',
				'properties' => array(
					'users' => array('type' => 'array', 'items' => array('type' => array('number', 'string'))),
				),
			),
		);
	}

	/**
	 * @return string[] audience => label, in the screen's order
	 */
	public static function getRows() {
		$labels = ConfigboxRecommendationWorkflow::getAudienceLabels();
		$rows = array();
		foreach (ConfigboxRecommendationWorkflow::AUDIENCES as $audience) {
			$rows[$audience] = isset($labels[$audience]) ? $labels[$audience] : $audience;
		}
		return $rows;
	}

	/**
	 * The form posts `<name>[<audience>][users][]` per account listed and `<name>[__sent]`. Nothing
	 * posted at all means "not part of this request".
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$posted = KRequest::getArray($this->propertyName, array());
		unset($posted['__sent']);

		$config = array();
		foreach (ConfigboxRecommendationWorkflow::AUDIENCES as $audience) {
			$config[$audience] = isset($posted[$audience]) ? $posted[$audience] : array('users' => array());
		}

		$data->{$this->propertyName} = $config;
	}

	/**
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException for an audience that does not exist or e-mail addresses
	 */
	function check($data) {

		$config = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if ($config === NULL) {
			return true;
		}

		if (is_object($config)) {
			$config = json_decode(json_encode($config), true);
		}

		if (!is_array($config)) {
			throw KenedoValidationException::forProperty($this, KText::_('RECOMMENDATION_RECIPIENTS_INVALID', 'The recipients could not be read.'));
		}

		foreach ($config as $audience => $entry) {
			if (!in_array((string) $audience, ConfigboxRecommendationWorkflow::AUDIENCES, true)) {
				throw KenedoValidationException::forProperty($this, sprintf(KText::_('RECOMMENDATION_RECIPIENTS_UNKNOWN_AUDIENCE', 'There is no group "%s". The software vendor gets its recommendations through the vendor relay, not through people.'), (string) $audience));
			}
			if (is_array($entry) && !empty($entry['emails'])) {
				throw KenedoValidationException::forProperty($this, KText::_('RECOMMENDATION_RECIPIENTS_ACCOUNTS_ONLY', 'Recommendations go to user accounts. Add the person\'s account instead of an e-mail address.'));
			}
		}

		return true;
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$config = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		if ($config === NULL) {
			return true;
		}

		if (is_object($config)) {
			$config = json_decode(json_encode($config), true);
		}

		$clean = array();
		foreach ((array) $config as $audience => $entry) {
			$clean[(string) $audience] = ConfigboxRecommendationWorkflow::cleanEntry($entry);
		}

		if (json_encode($clean) !== json_encode(ConfigboxRecommendationWorkflow::getRecipientConfig())) {
			ConfigboxRecommendationWorkflow::setRecipientConfig($clean);
		}

		return true;
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {
		$data->{$this->propertyName} = ConfigboxRecommendationWorkflow::getRecipientConfig();
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
