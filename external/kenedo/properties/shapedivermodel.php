<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyShapedivermodel extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/shapedivermodel.css');
	}

	function getDataFromRequest(&$data) {
		$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '');
	}

	function check($data) {

		// Throws if the value is not acceptable, so there is no result to inspect.
		parent::check($data);

		if (empty($data->{$this->propertyName})) {
			return true;
		}

		if (!$this->applies($data)) {
			return true;
		}

		$modelData = json_decode($data->{$this->propertyName}, true);

		if (empty($modelData['ticket'])) {
			throw KenedoValidationException::forProperty($this, KText::_('The ShapeDiver Ticket ID must be entered'));
		}

		return true;
	}

}