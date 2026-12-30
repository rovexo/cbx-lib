<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxLegalTextVersions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\Views\Admin\LegalTextVersionsView as ConfigboxViewAdminlegaltextversions;

use function array_map;
use function count;
use function max;

/**
 * The version history of one legal text under its editor in Store information (property type `legaltextversions`):
 * "Version of 3 Dec 2026 · 2 earlier versions", folding open into a read-only list - language, date, who, and a link to
 * the version (ConfigboxViewAdminlegaltextversion). Every version is kept (ConfigboxLegalTextVersions); nothing here
 * changes one.
 *
 * Parts, each overridable alone in the customization folder (templates/adminlegaltextversions/<part>.php):
 *   default  the summary line and the fold
 *   list     the table of versions
 */
#[LegacyName('ConfigboxViewAdminlegaltextversions')]
class LegalTextVersionsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlegaltextversions';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var int */
	public $storeId = 0;

	/** @var string terms, privacy, withdrawal, withdrawalform, deliveryinfo */
	public $textKey = '';

	/** @var object[] Every version, newest first (ConfigboxLegalTextVersions::getHistory()), each with viewUrl, author, date, languageName, isCurrent (the one in force for its language), orderCount (orders and quotes that accepted it) */
	public $versions = array();

	/** @var object|null The newest version */
	public $current = null;

	/** @var int How many versions came before the newest */
	public $earlierCount = 0;

	/** @var string The text's name (ConfigboxLegalTextVersions::getTextLabels()) */
	public $textLabel = '';

	/** @var bool More than one language has versions: the list names the language of each */
	public $showLanguage = false;

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param int    $storeId
	 * @param string $textKey
	 * @return $this
	 */
	function setText($storeId, $textKey) {
		$this->storeId = (int) $storeId;
		$this->textKey = (string) $textKey;
		return $this;
	}

	function prepareTemplateVars() {

		$languages = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $tag => $language) {
			$languages[$tag] = KenedoLanguageHelper::getLabel($language);
		}

		$labels = ConfigboxLegalTextVersions::getTextLabels();
		$this->textLabel = isset($labels[$this->textKey]) ? $labels[$this->textKey] : $this->textKey;

		$this->versions = array();
		$currentPerLanguage = array();
		foreach (ConfigboxLegalTextVersions::getHistory($this->storeId, $this->textKey) as $version) {
			$version->viewUrl = ConfigboxLegalTextVersions::getBackOfficeUrl((int) $version->id);
			$version->author = ConfigboxLegalTextVersions::describeAuthor($version);
			$version->date = KenedoTimeHelper::getFormatted($version->created_at, '');
			$version->languageName = isset($languages[$version->language_tag]) ? $languages[$version->language_tag] : (string) $version->language_tag;
			// Newest first: the first of a language is the one in force
			$version->isCurrent = !isset($currentPerLanguage[$version->language_tag]);
			$currentPerLanguage[$version->language_tag] = true;
			$this->versions[] = $version;
		}

		$counts = ConfigboxLegalTextVersions::countAcceptances($this->textKey, array_map(function($version) { return $version->id; }, $this->versions));
		foreach ($this->versions as $version) {
			$version->orderCount = isset($counts[(int) $version->id]) ? $counts[(int) $version->id] : 0;
		}

		$this->showLanguage = (count($currentPerLanguage) > 1);
		$this->current = $this->versions ? $this->versions[0] : null;
		$this->earlierCount = max(0, count($this->versions) - 1);
	}

}
