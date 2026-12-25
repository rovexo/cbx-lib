<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Google Analytics 4 directly, through the Measurement Protocol.
 *
 * Google answers 2xx to anything, also to nonsense: "sent" means received, not understood. The setting for the EU only
 * decides which of Google's servers takes the message.
 */
class ConfigboxTrackingDestinationGa4 extends ConfigboxTrackingDestination {

	const MAX_PARAMS = 25;

	public function getTitle() {
		return KText::_('TRACKING_DESTINATION_GA4', 'Google Analytics 4');
	}

	public function isConfigured() {
		return (ConfigboxTracking::getMeasurementId() !== '' && $this->getApiSecret() !== '');
	}

	/** @return string */
	protected function getApiSecret() {
		return trim((string) ConfigboxSecretStore::decrypt((string) CbSettings::getInstance()->get('tracking_api_secret', '')));
	}

	/** @return string Without the query, which carries the secret */
	protected function getEndpoint() {
		$host = (CbSettings::getInstance()->get('tracking_ga4_region', 'global') === 'eu') ? 'region1.google-analytics.com' : 'www.google-analytics.com';
		return 'https://'.$host.'/mp/collect';
	}

	public function send($row, array $params) {
		$url = $this->getEndpoint().'?measurement_id='.rawurlencode(ConfigboxTracking::getMeasurementId());
		if ($this->getApiSecret() !== '') {
			$url .= '&api_secret='.rawurlencode($this->getApiSecret());
		}
		$payload = $this->buildPayload($row, $params);
		// The event of the old observer, for stores that hooked in there
		KenedoObserver::triggerEvent('onConfigboxBeforeGaMeasurement', array(&$payload, (int) $row->document_id, (string) $row->event_name));
		return empty($payload) ? 'cancelled by an observer' : $this->postJson($url, $payload);
	}

	/**
	 * @param object $row
	 * @param array  $params
	 * @return array
	 */
	public function buildPayload($row, array $params) {

		if ($row->sales_channel) {
			$params['sales_channel'] = (string) $row->sales_channel;
		}

		// LinkedIn's id means nothing to Google
		if (isset($params['items']) && is_array($params['items'])) {
			foreach ($params['items'] as $i => $item) {
				if (is_array($item)) {
					unset($params['items'][$i]['linkedin_conversion_id']);
				}
			}
			$params['items'] = array_values($params['items']);
		}

		$params = array_slice($params, 0, self::MAX_PARAMS - 2, true);
		if ($row->ga_session_id) {
			$params['session_id'] = (string) $row->ga_session_id;
		}
		$params['engagement_time_msec'] = 1;

		$adConsent = $row->consent_marketing ? 'GRANTED' : 'DENIED';

		$payload = array(
			'client_id'        => (string) $row->client_id,
			'timestamp_micros' => (int) (strtotime($row->created_at.' UTC') * 1000000),
			'consent'          => array('ad_user_data' => $adConsent, 'ad_personalization' => $adConsent),
			'events'           => array(array('name' => (string) $row->event_name, 'params' => $params)),
		);

		if ($row->user_id) {
			$payload['user_id'] = (string) $row->user_id;
		}
		foreach (array('customer_group', 'buyer_role', 'buyer_type') as $property) {
			if ((string) $row->$property !== '') {
				$payload['user_properties'][$property] = array('value' => mb_substr((string) $row->$property, 0, 36));
			}
		}

		return $payload;
	}

}
