<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxHelpHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\Admin\HelpView as ConfigboxViewAdminhelp;

#[LegacyName('ConfigboxViewAdminhelp')]
class HelpView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminhelp';

	public $component = 'com_configbox';
	public $controllerName = 'adminhelp';

	/**
	 * @var array The guide's table of contents
	 * @see ConfigboxHelpHelper::getGuideIndex
	 */
	public $guideIndex;

	/**
	 * @var array|null The rendered article (title, description, html ..), NULL if the requested one does not exist
	 * @see ConfigboxHelpHelper::renderArticle
	 */
	public $article;

	/**
	 * @var string The requested article's path relative to docs/admin-guide
	 */
	public $articlePath;

	/**
	 * @var string Label of the system the article belongs to, '' on the landing page
	 */
	public $systemLabel;

	/**
	 * @var array|null Article info of the previous article in reading order
	 * @see ConfigboxHelpHelper::getArticleInfo
	 */
	public $prevArticle;

	/**
	 * @var array|null Article info of the next article in reading order
	 */
	public $nextArticle;

	/**
	 * @var bool The guide's landing page renders as a designed home (hero, search, system
	 *           cards) instead of an article
	 */
	public $isHome;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('Help');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/help.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/help::initHelpArea';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->pageTitle = $this->getPageTitle();

		$this->guideIndex = ConfigboxHelpHelper::getGuideIndex();

		$this->articlePath = KRequest::getString('article', 'README.md');
		$this->article = ConfigboxHelpHelper::renderArticle($this->articlePath);

		// An unknown article path falls back to the guide's landing page
		if (!$this->article) {
			$this->articlePath = 'README.md';
			$this->article = ConfigboxHelpHelper::renderArticle($this->articlePath);
		}

		$this->isHome = ($this->articlePath == 'README.md');

		// Breadcrumb and prev/next come from the guide's reading order (system order,
		// each system's overview first, then its articles)
		$this->systemLabel = '';
		$this->prevArticle = NULL;
		$this->nextArticle = NULL;

		$readingOrder = array();

		foreach ($this->guideIndex['systems'] as $system) {
			if ($system['readme']) {
				$readingOrder[] = array('system' => $system['label'], 'info' => $system['readme']);
			}
			foreach ($system['articles'] as $articleInfo) {
				$readingOrder[] = array('system' => $system['label'], 'info' => $articleInfo);
			}
		}

		foreach ($readingOrder as $position => $entry) {
			if ($entry['info']['path'] == $this->articlePath) {
				$this->systemLabel = $entry['system'];
				$this->prevArticle = (isset($readingOrder[$position - 1])) ? $readingOrder[$position - 1]['info'] : NULL;
				$this->nextArticle = (isset($readingOrder[$position + 1])) ? $readingOrder[$position + 1]['info'] : NULL;
				break;
			}
		}

	}

}
