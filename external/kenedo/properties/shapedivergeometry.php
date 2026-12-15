<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyShapedivergeometry extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/shapedivergeometry.css');
	}

	function getDataFromRequest(&$data) {
		$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '');
	}

}