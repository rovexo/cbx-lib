<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The pushed part source: the ERP side sends its parts in, through POST /cbx-api/v1/materials/parts.
 *
 * For the systems a web shop cannot pull from - an on-premise ERP behind a firewall, a middleware
 * flow, a nightly script - the other direction: they call the API with their item master, in
 * batches, and say when a batch is the last of a complete run. Nothing is fetched, so there is no
 * adapter logic here beyond declaring itself; the landing, the adoption and the obsoleting are the
 * same as for every other source.
 *
 * @see ConfigboxPartSyncHelper::landPushed
 */
class ConfigboxPartSourcePush extends ConfigboxPartSource {

	public function getKey() {
		return 'push';
	}

	public function getTitle() {
		return KText::_('Pushed in through the API');
	}

	public function getConfigFields() {
		return array(
			$this->infoField(KText::_('This source is filled from outside - a script or a middleware flow posts the parts to the API with an API key that carries the materials area. Nothing to configure here beyond saving the source - its ID is what the caller names.')),
		);
	}

	public function isConfigured($settings) {
		return true;
	}

	public function isPushed() {
		return true;
	}

	public function getReadyText($settings, $sourceId) {
		$endpoint = rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/v1/materials/parts';
		return KText::sprintf('Ready. The caller posts its parts to %s naming source ID %s, with an API key that may write in the materials area.', $endpoint, $sourceId ? $sourceId : '?');
	}

	public function testConnection($settings) {
		return KText::_('Nothing to reach - this source waits for the API to be called.');
	}

	public function fetchPage($settings, ConfigboxPartSyncState $state) {
		throw new Exception(KText::_('A pushed source is filled through the API, not imported.'));
	}

}
