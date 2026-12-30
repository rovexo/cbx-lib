<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\Help\GuideArticles;
use Rovexo\CbxCore\Store\Help\GuideIndex;
use Rovexo\CbxCore\Store\Help\GuideMarkdown;
use Rovexo\CbxCore\Store\Help\GuidePaths;
use Rovexo\CbxCore\Store\Help\HelpLinks;
use Rovexo\CbxCore\Store\Help\HelpPanels;
use Rovexo\CbxCore\Store\Help\HelpScreens;
use Rovexo\CbxCore\Store\Help\ScreenNotes;

/**
 * ConfigboxHelpHelper - the name from before the namespaces: on-screen help, fed from the Admin Guide that ships
 * with the installation (docs/admin-guide). Every method forwards to a service; new code asks for that.
 *
 * The guide is authored in Markdown for Docusaurus (see docs/admin-guide/_authoring-standard.md). Its files are
 * read straight from the installed component - no network, no build step - and rendered as HTML for the adminhelp
 * view (the full guide browser) and the per-screen help panel.
 *
 * Rovexo\CbxCore\Store\Help:
 *   GuidePaths            where the guide and the customization's help folder are, their addresses, the file of
 *                         an article path
 *   HelpLinks             the address of the help area, the link that opens an article in the help drawer
 *   HelpScreens           which article explains which screen
 *   ScreenNotes           the note of a screen (docs/admin-guide/_screens), with the customization's
 *   GuideArticles         an article's front matter and title, an article rendered
 *   GuideIndex            the table of contents, the search index, the system of an article
 *   HelpPanels            the HTML of the help drawer
 *   GuideMarkdown         Markdown to HTML: the blocks
 *   GuideMarkdownInline   Markdown to HTML: what is inside a line; FrontMatter reads the block at a file's top
 *
 * Names and paths are taken as callers always passed them (any text, NULL for none).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxHelpHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** Folder name, under the customization directory, holding customization-supplied help. */
	const CUSTOMIZATION_DIR_NAME = GuidePaths::CUSTOMIZATION_DIR_NAME;

	/** Folder name (and article path prefix) of the guide section customizations may populate freely. */
	const CUSTOMIZATION_SECTION = GuidePaths::CUSTOMIZATION_SECTION;

	/** Opening line of an admonition: the fence (3+ colons), the type, then a title in brackets or after a space. */
	const ADMONITION_OPEN_PATTERN = GuideMarkdown::ADMONITION_OPEN_PATTERN;

	/**
	 * @return string[] controllerName => article path (relative to docs/admin-guide)
	 * @see HelpScreens::getArticleMap()
	 */
	public static function getScreenArticleMap() {
		return Cbx::get(HelpScreens::class)->getArticleMap();
	}

	/**
	 * The guide article for a given admin screen, or NULL if none is mapped.
	 *
	 * @param string $screenName controller or view name, e.g. 'adminproducts' or 'adminproduct'
	 * @return string|null article path relative to docs/admin-guide
	 * @see HelpScreens::getArticleOf()
	 */
	public static function getArticleForScreen($screenName) {
		return Cbx::get(HelpScreens::class)->getArticleOf((string) $screenName);
	}

	/**
	 * @param string $screenName controller or view name
	 * @return array|null title, article (path or ''), html - or NULL when no note exists
	 * @see ScreenNotes::getOf()
	 */
	public static function getScreenNote($screenName) {
		return Cbx::get(ScreenNotes::class)->getOf((string) $screenName);
	}

	/**
	 * @param string $articlePath
	 * @return string Label of the article's system, or '' when the path is outside a system folder
	 * @see GuideIndex::getSystemLabelOf()
	 */
	public static function getSystemLabelForArticle($articlePath) {
		return Cbx::get(GuideIndex::class)->getSystemLabelOf((string) $articlePath);
	}

	/**
	 * The HTML for the per-screen help panel (the drawer on the right of every admin screen).
	 *
	 * @param string $screenName controller or view name (see getArticleForScreen)
	 * @return string
	 * @see HelpPanels::renderOfScreen()
	 */
	public static function renderScreenPanel($screenName) {
		return Cbx::get(HelpPanels::class)->renderOfScreen((string) $screenName);
	}

	/**
	 * The HTML for the help drawer showing ONE guide article instead of the current screen's help.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return string Empty when the path names no article
	 * @see HelpPanels::renderOfArticle()
	 */
	public static function renderArticlePanel($articlePath) {
		return Cbx::get(HelpPanels::class)->renderOfArticle((string) $articlePath);
	}

	/**
	 * A link for use INSIDE an admin screen that opens one guide article in the help drawer. Where no
	 * address can be routed (a console command storing a record) the text stands alone.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @param string $text Link text, plain (escaped here)
	 * @param string $anchor The id of a heading in the article to open it at (its slug), or ''
	 * @return string
	 * @see HelpLinks::getArticleLinkHtml()
	 */
	public static function getArticleLinkHtml($articlePath, $text, $anchor = '') {
		return Cbx::get(HelpLinks::class)->getArticleLinkHtml((string) $articlePath, (string) $text, (string) $anchor);
	}

	/**
	 * @return string Absolute filesystem path to docs/admin-guide
	 * @see GuidePaths::getGuideDir()
	 */
	public static function getGuideDir() {
		return Cbx::get(GuidePaths::class)->getGuideDir();
	}

	/**
	 * @return string Absolute path of the customization layer's help folder (may not exist - callers check)
	 * @see GuidePaths::getCustomizationHelpDir()
	 */
	public static function getCustomizationHelpDir() {
		return Cbx::get(GuidePaths::class)->getCustomizationHelpDir();
	}

	/**
	 * @return string URL base for customization-supplied help assets
	 * @see GuidePaths::getCustomizationHelpUrlBase()
	 */
	public static function getCustomizationHelpUrlBase() {
		return Cbx::get(GuidePaths::class)->getCustomizationHelpUrlBase();
	}

	/**
	 * @param string $relPath
	 * @return string|null Absolute file path, or NULL when absent or out of bounds
	 * @see GuidePaths::getCustomizationHelpFile()
	 */
	public static function getCustomizationHelpFile($relPath) {
		return Cbx::get(GuidePaths::class)->getCustomizationHelpFile((string) $relPath);
	}

	/**
	 * @return string URL to docs/admin-guide within the installed component, for serving the co-located screenshots
	 * @see GuidePaths::getGuideUrlBase()
	 */
	public static function getGuideUrlBase() {
		return Cbx::get(GuidePaths::class)->getGuideUrlBase();
	}

	/**
	 * URL of the full-page help view for a given article.
	 *
	 * @param string|null $articlePath article path relative to docs/admin-guide, NULL for the landing page
	 * @param bool $encode
	 * @return string
	 * @see HelpLinks::getHelpUrl()
	 */
	public static function getHelpUrl($articlePath = NULL, $encode = true) {
		return Cbx::get(HelpLinks::class)->getHelpUrl(($articlePath === NULL) ? NULL : (string) $articlePath, (bool) $encode);
	}

	/**
	 * @return array readme (article info) and systems, each: dir, label, position, readme (article info), articles (article info[])
	 * @see GuideIndex::get()
	 */
	public static function getGuideIndex() {
		return Cbx::get(GuideIndex::class)->get();
	}

	/**
	 * @return array[] Entries: path, url, title, label, system, description, headings[]
	 * @see GuideIndex::getSearchIndex()
	 */
	public static function getSearchIndex() {
		return Cbx::get(GuideIndex::class)->getSearchIndex();
	}

	/**
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return array|null path, label, title, description, position - or NULL if the path is invalid
	 * @see GuideArticles::getInfo()
	 */
	public static function getArticleInfo($articlePath) {
		return Cbx::get(GuideArticles::class)->getInfo((string) $articlePath);
	}

	/**
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return array|null As getArticleInfo, plus 'html' and 'isCustomization' - or NULL if the path is invalid
	 * @see GuideArticles::render()
	 */
	public static function renderArticle($articlePath) {
		return Cbx::get(GuideArticles::class)->render((string) $articlePath);
	}

	/**
	 * The file an article path is served from - the customization's when it shadows core.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return string|null Absolute file path, or NULL if invalid
	 * @see GuidePaths::getArticleFile()
	 */
	public static function getArticleFilePath($articlePath) {
		return Cbx::get(GuidePaths::class)->getArticleFile((string) $articlePath);
	}

	/**
	 * @param string $articlePath
	 * @return bool Whether the customization layer serves the article
	 * @see GuidePaths::isCustomizationArticle()
	 */
	public static function isCustomizationArticle($articlePath) {
		return Cbx::get(GuidePaths::class)->isCustomizationArticle((string) $articlePath);
	}

	/**
	 * Renders guide Markdown to HTML. Only supports the constructs the authoring standard uses.
	 *
	 * @param string $md
	 * @param string $baseRelDir The article's folder relative to docs/admin-guide ('' for root)
	 * @param string|null $urlBase URL base for images/assets. NULL means the component's guide
	 * @return string
	 * @see GuideMarkdown::render()
	 */
	public static function renderMarkdown($md, $baseRelDir = '', $urlBase = NULL) {
		return Cbx::get(GuideMarkdown::class)->render((string) $md, (string) $baseRelDir, ($urlBase === NULL) ? NULL : (string) $urlBase);
	}

}
