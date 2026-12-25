<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One kept version of a legal text, read-only: which text, the language, when, who saved it, and the text as it read
 * then (ConfigboxLegalTextVersions). Versions are never changed - there is nothing to edit here.
 *
 * Parts (templates/adminlegaltextversion/<part>.php in the customization folder):
 *   default  the page: heading, facts, the text
 *   facts    the facts table
 */
class ConfigboxViewAdminlegaltextversion extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminlegaltextversion';

	/** @var object|null The version (with its content) */
	public $version = null;

	/** @var string The text's name */
	public $textLabel = '';

	/** @var string[] label => value */
	public $facts = array();

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('LEGAL_VERSION_PAGE_TITLE', 'Kept version of a legal text');
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();
		$this->version = ConfigboxLegalTextVersions::get(KRequest::getInt('id', 0));

		if (!$this->version) {
			return;
		}

		$labels = ConfigboxLegalTextVersions::getTextLabels();
		$this->textLabel = isset($labels[$this->version->text_key]) ? $labels[$this->version->text_key] : (string) $this->version->text_key;

		$this->facts = array(
			KText::_('LEGAL_VERSIONS_LANGUAGE', 'Language') => (string) $this->version->language_tag,
			KText::_('LEGAL_VERSIONS_DATE', 'Saved on')     => KenedoTimeHelper::getFormatted($this->version->created_at, ''),
			KText::_('LEGAL_VERSIONS_AUTHOR', 'By')         => ConfigboxLegalTextVersions::describeAuthor($this->version),
			KText::_('LEGAL_VERSION_NUMBER', 'Version')     => (string) (int) $this->version->version_number,
		);
	}

}
