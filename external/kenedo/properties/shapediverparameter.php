<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyShapediverparameter extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/shapediverparameter.css');
	}

	function getDataFromRequest(&$data) {
		$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '');
	}

}