<?php
defined('CB_VALID_ENTRY') or die();

require_once(__DIR__.'/ga4.php');

/**
 * The store's own server-side Tag Manager container, which passes events on to Google, Meta, Pinterest and others. It
 * gets the same message as Google Analytics would; the container's Measurement Protocol client has to listen on the path
 * of the address entered. Google's API secret stays here - the container has its own.
 */
class ConfigboxTrackingDestinationServerGtm extends ConfigboxTrackingDestinationGa4 {

	public function getTitle() {
		return KText::_('TRACKING_DESTINATION_SERVER_GTM', 'Your server-side Tag Manager container');
	}

	public function isConfigured() {
		return (ConfigboxTracking::getMeasurementId() !== '' && $this->getEndpoint() !== '');
	}

	protected function getApiSecret() {
		return '';
	}

	protected function getEndpoint() {
		$url = trim((string) CbSettings::getInstance()->get('tracking_server_url', ''));
		return (preg_match('#^https://[^\s?\#]+$#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) ? $url : '';
	}

}
