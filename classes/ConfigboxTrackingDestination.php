<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTrackingDestination - a system the store's server reports events to.
 *
 *   classes/tracking_destinations/<key>.php                    ConfigboxTrackingDestination<Key>   the component
 *   <getDirCustomization()>/tracking_destinations/<key>.php    CustomTrackingDestination<Key>      a store
 *
 * The queue, the consent check and the repeats are ConfigboxTracking's; a destination only turns a row into its request.
 */
abstract class ConfigboxTrackingDestination {

	/** @return string As the settings show it */
	abstract public function getTitle();

	/** @return bool Whether the store entered everything it needs */
	abstract public function isConfigured();

	/**
	 * @param object $row    A row of #__configbox_tracking_events, with consent to statistics and a client id
	 * @param array  $params The event's parameters
	 * @return string '' when it was taken, else what went wrong - never a secret, the message is shown in the back office
	 */
	abstract public function send($row, array $params);

	/**
	 * @param string $url
	 * @param array  $payload
	 * @return string '' or the error
	 */
	protected function postJson($url, array $payload) {

		$request = curl_init($url);
		curl_setopt_array($request, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST => true,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
			CURLOPT_POSTFIELDS => json_encode($payload),
			CURLOPT_TIMEOUT => 5,
			CURLOPT_CONNECTTIMEOUT => 3,
		));
		$response = curl_exec($request);
		$status = (int) curl_getinfo($request, CURLINFO_HTTP_CODE);
		$error = curl_error($request);

		if ($response === false) {
			return 'connection: '.$error;
		}
		return ($status >= 200 && $status < 300) ? '' : 'HTTP '.$status;
	}

}
