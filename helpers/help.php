<?php
/**
 * On-screen help, fed from the Admin Guide that ships with the installation (docs/admin-guide).
 *
 * The guide is authored in Markdown for Docusaurus (see docs/admin-guide/_authoring-standard.md).
 * This helper reads those files straight from the installed component - no network, no build step -
 * and renders them as HTML for the adminhelp view (the full guide browser) and the per-screen
 * help panel. The Markdown renderer intentionally covers only the constructs the authoring
 * standard allows (headings, paragraphs, lists with nested content, tables, blockquotes,
 * admonitions, fenced code, images, emphasis, inline code and relative links).
 */
class ConfigboxHelpHelper {

	/**
	 * @var array|null Memo for getGuideIndex()
	 */
	protected static $guideIndex = NULL;

	/**
	 * Folder name, under the customization directory, holding customization-supplied help.
	 */
	const CUSTOMIZATION_DIR_NAME = 'help';

	/**
	 * Folder name (and article path prefix) of the guide section customizations may populate
	 * freely with their own articles.
	 */
	const CUSTOMIZATION_SECTION = 'customizations';

	/**
	 * @var string|null URL base for images and asset links of the content being rendered.
	 *
	 * Core articles resolve images against the component; customization-supplied content
	 * resolves against the customization directory, because that is where its images live. The
	 * renderer is a deep call chain (renderMarkdown → renderBlocks → renderList → renderInline →
	 * renderImage), so threading a base through every signature would touch a dozen methods for
	 * the sake of one leaf. renderMarkdown() instead sets this for the duration of one render and
	 * restores the previous value after - save/restore, not plain assignment, so a nested render
	 * cannot leak its base into the content that contains it.
	 */
	protected static $currentUrlBase = NULL;

	/**
	 * Maps Kenedo admin controller names to the guide article that explains that screen
	 * (paths relative to docs/admin-guide). Screens without a good match stay unmapped -
	 * the help panel then offers the guide's landing page instead.
	 *
	 * @return string[] controllerName => article path
	 */
	public static function getScreenArticleMap() {
		return array(
			'admindashboard' 		=> 'getting-started/check-the-dashboard.md',
			'adminpostinstall' 		=> 'getting-started/run-the-setup-wizard.md',
			'adminsetupassistant' 	=> 'getting-started/setup-assistant-step-by-step.md',

			'adminproducttree' 		=> 'products/how-a-product-fits-together.md',
			'adminproducts' 		=> 'products/add-a-product.md',
			'adminpages' 			=> 'products/add-pages-and-questions.md',
			'adminquestions' 		=> 'products/add-pages-and-questions.md',
			'adminanswers' 			=> 'products/add-answers.md',
			'adminlists' 			=> 'products/manage-product-lists.md',
			'adminproductdetailpanes' => 'products/product-detail-panes.md',
			'adminproductmedia' 	=> 'products/product-media-gallery.md',
			'adminproducttransfer' 	=> 'products/move-products-between-sites.md',

			'adminruleeditor' 		=> 'rules/build-a-rule.md',

			'admincalculations' 	=> 'pricing/build-a-calculation.md',
			'admincalcformulas' 	=> 'pricing/build-a-calculation.md',
			'admincalcmatrices' 	=> 'pricing/price-with-a-matrix.md',
			'admincalccodes' 		=> 'pricing/write-a-code-expression.md',

			'admincustomergroups' 	=> 'commerce/set-up-customer-groups.md',
			'admincurrencies' 		=> 'commerce/manage-currencies.md',
			'admintaxclasses' 		=> 'commerce/set-up-taxes.md',
			'admineuvatrates' 		=> 'commerce/set-up-taxes.md',
			'admintaxexemptions' 	=> 'commerce/set-up-taxes.md',
			'adminossreport' 		=> 'commerce/set-up-taxes.md',
			'admincountries' 		=> 'commerce/set-up-taxes.md',
			'adminstates' 			=> 'commerce/set-up-taxes.md',
			'admincounties' 		=> 'commerce/set-up-taxes.md',
			'admincities' 			=> 'commerce/set-up-taxes.md',
			'adminshippers' 		=> 'commerce/set-up-shipping.md',
			'adminzones' 			=> 'commerce/set-up-shipping.md',
			'adminshippingmethods' 	=> 'commerce/set-up-shipping.md',
			'adminpaymentmethods' 	=> 'commerce/set-up-payment-methods.md',
			'adminpaymentproviders' => 'commerce/set-up-payment-methods.md',
			'adminpayments' 		=> 'orders/track-payments.md',
			'commercepayments' 		=> 'orders/track-payments.md',

			'adminorders' 			=> 'orders/process-an-order.md',
			'adminorderslip' 		=> 'orders/process-an-order.md',
			'admincustomers' 		=> 'orders/manage-customers.md',
			'adminreviews' 			=> 'orders/moderate-reviews.md',
			'adminnotifications' 	=> 'orders/set-up-order-emails.md',

			// Commerce 2 screens (their controller names carry no admin prefix)
			'quotes' 				=> 'orders/quotations-and-saved-carts.md',
			'salesorders' 			=> 'orders/process-an-order.md',
			'parties' 				=> 'orders/manage-customers.md',
			'addresses' 			=> 'orders/manage-customers.md',
			'partyrelationships' 	=> 'orders/manage-customers.md',
			'companies' 			=> 'commerce/work-with-sales-partners.md',
			'companyusers' 			=> 'commerce/work-with-sales-partners.md',
			'salespartnermap' 		=> 'commerce/work-with-sales-partners.md',
			'regionalsalesmanagers' => 'commerce/work-with-sales-partners.md',
			'admindealstages' 		=> 'commerce/set-up-deal-stages.md',
			'salespartnerproducts' 	=> 'commerce/work-with-sales-partners.md',
			'productgrouprates' 	=> 'commerce/work-with-sales-partners.md',
			'salespartnerterritories' => 'commerce/work-with-sales-partners.md',
			'machineaccesses' 		=> 'commerce/give-purchasing-systems-access.md',
			'punchoutadmin' 		=> 'commerce/set-up-punchout-accounts.md',
			'invitations' 			=> 'commerce/invite-a-sales-partners-employee-or-a-customer.md',
			'managerhome' 			=> 'commerce/give-a-regional-sales-manager-their-own-view.md',

			'adminbackendassistant'  => 'ai-assistant/work-from-your-own-claude-app.md',
			'adminbuilderassistant'  => 'products/build-a-product-in-the-shop.md',
			'adminshopassistant'     => 'ai-assistant/set-up-the-assistant.md',
			'agentactivity' 		=> 'ai-assistant/see-what-assistants-did.md',
			'adminchatconversations' => 'ai-assistant/read-the-conversation-journal.md',
			'adminchatrecommendations' => 'ai-assistant/send-recommendations-to-your-team.md',

			'adminconfig' 			=> 'settings/tour-the-settings-sections.md',
			'adminshopdata' 		=> 'settings/keep-store-information-current.md',
			'adminuserfields' 		=> 'settings/tailor-the-customer-fields.md',
			'adminapitokens' 		=> 'settings/manage-api-tokens.md',
			'adminwebhooks'          => 'settings/connect-webhooks.md',
			'adminwebhookdeliveries' => 'settings/connect-webhooks.md',
			'admincustomerwebhooks'  => 'settings/customer-webhooks.md',
			'adminstaffaudit'        => 'settings/data-protection-gdpr.md',
			'admintrackingevents'    => 'settings/follow-your-conversions.md',
			'admingooglesetup'       => 'settings/follow-your-conversions.md',

			'adminparts'             => 'materials/keep-the-parts-catalogue-in-sync.md',
			'adminpartsources'       => 'materials/keep-the-parts-catalogue-in-sync.md',
			'adminpartsyncruns'      => 'materials/keep-the-parts-catalogue-in-sync.md',
			'adminbomkits'           => 'materials/build-a-materials-list.md',
			'adminbomkititems'       => 'materials/build-a-materials-list.md',
			'adminbomgroups'         => 'materials/build-a-materials-list.md',
			'adminbomitems'          => 'materials/build-a-materials-list.md',
			'adminbomitemattributes' => 'materials/build-a-materials-list.md',
			'adminbomreferences'     => 'materials/check-a-materials-list.md',
			'adminbomchanges'        => 'materials/check-a-materials-list.md',
			'adminbompreview'        => 'materials/check-a-materials-list.md',
			'adminbomcheck'          => 'materials/check-a-materials-list.md',
		);
	}

	/**
	 * The guide article for a given admin screen, or NULL if none is mapped.
	 *
	 * The screen key can be a controller name (full page loads use the request's controller var)
	 * or a view name (the AJAX shell refreshes the panel with the injected view's data-view-id,
	 * e.g. 'adminproduct' for the form of controller 'adminproducts'). View names resolve through
	 * the view class's controllerName property.
	 *
	 * @param string $screenName controller or view name, e.g. 'adminproducts' or 'adminproduct'
	 * @return string|null article path relative to docs/admin-guide
	 */
	public static function getArticleForScreen($screenName) {

		$screenName = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string)$screenName));

		if (!$screenName) {
			return NULL;
		}

		$map = self::getScreenArticleMap();

		if (isset($map[$screenName])) {
			return $map[$screenName];
		}

		// Try the screen name as a view name and look up its controller
		$className = 'ConfigboxView'.ucfirst($screenName);

		try {
			if (class_exists($className)) {
				$defaults = get_class_vars($className);
				if (!empty($defaults['controllerName']) && isset($map[$defaults['controllerName']])) {
					return $map[$defaults['controllerName']];
				}
			}
		}
		catch (Throwable $e) {
			KLog::log('Could not resolve view class for help screen key "'.$screenName.'": '.$e->getMessage(), 'debug');
		}

		return NULL;
	}

	/**
	 * Per-screen notes: one short markdown file per admin list/form, in the guide's `_screens/`
	 * folder. The underscore keeps them out of the published guide (they are not task articles),
	 * while the help drawer gets a note for every screen - including the many small managers no
	 * guide article covers. Front matter: `title` (the screen's name) and optional `article`
	 * (the guide article that goes deeper).
	 *
	 * @param string $screenName controller or view name
	 * @return array|null title, article (path or ''), html - or NULL when no note exists
	 */
	public static function getScreenNote($screenName) {

		$screenName = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string)$screenName));

		if (!$screenName) {
			return NULL;
		}

		$file = self::getGuideDir().'/_screens/'.$screenName.'.md';
		$noteName = $screenName;

		// A form view (adminproduct) shares its controller's note (adminproducts)
		if (!is_file($file)) {

			$controllerName = self::getControllerForView($screenName);
			$file = ($controllerName) ? self::getGuideDir().'/_screens/'.$controllerName.'.md' : '';
			$noteName = $controllerName;

			if (!$file || !is_file($file)) {
				$file = '';
			}
		}

		// The customization's note is looked up under BOTH names too, so it can amend a form view
		// specifically or the whole controller, exactly like core notes.
		$custom = self::getCustomizationScreenNote($screenName);
		if (!$custom && $noteName && $noteName != $screenName) {
			$custom = self::getCustomizationScreenNote($noteName);
		}
		if (!$custom && $screenName) {
			$controllerName = self::getControllerForView($screenName);
			if ($controllerName) {
				$custom = self::getCustomizationScreenNote($controllerName);
			}
		}

		// A customization may document a screen core says nothing about - then its note stands alone.
		if (!$file && !$custom) {
			return NULL;
		}

		$frontMatter = array();
		$html = '';

		if ($file) {
			$md = file_get_contents($file);
			$frontMatter = self::parseFrontMatter($md);
			$html = self::renderMarkdown(self::stripFrontMatter($md), '_screens');
		}

		if ($custom) {
			// mode: replace drops core's note entirely; the default appends, because the common
			// case is "core's note is right, we added fields" - and a customizer who had to
			// restate the shipped screen would be maintaining a copy that rots against core.
			if ($custom['mode'] == 'replace') {
				$html = $custom['html'];
			}
			else {
				$html .= $custom['html'];
			}

			// The customization's own front matter wins where it says anything, so it can retitle
			// a screen it has reworked, or point at its own article.
			$frontMatter = array_merge($frontMatter, array_filter($custom['frontMatter'], 'strlen'));
		}

		return array(
			'title' => (isset($frontMatter['title'])) ? $frontMatter['title'] : $screenName,
			'article' => (isset($frontMatter['article'])) ? $frontMatter['article'] : '',
			'html' => $html,
		);
	}

	/**
	 * The customization layer's note for a screen, if it ships one.
	 *
	 * @param string $screenName Already sanitised controller or view name
	 * @return array|null mode ('append'|'replace'), html, frontMatter - or NULL when absent
	 */
	protected static function getCustomizationScreenNote($screenName) {

		$file = self::getCustomizationHelpFile('_screens/'.$screenName.'.md');

		if (!$file) {
			return NULL;
		}

		$md = file_get_contents($file);
		$frontMatter = self::parseFrontMatter($md);
		$mode = (isset($frontMatter['mode']) && strtolower(trim($frontMatter['mode'])) == 'replace') ? 'replace' : 'append';

		// Wrapped and rendered against the customization's own URL base, so its images resolve and
		// a site can style (or hide) what the customization layer contributed.
		$html = '<div class="cb-help-note-customization">'
			.self::renderMarkdown(self::stripFrontMatter($md), '_screens', self::getCustomizationHelpUrlBase())
			.'</div>';

		return array('mode' => $mode, 'html' => $html, 'frontMatter' => $frontMatter);
	}

	/**
	 * Resolves a view name to its controller through the view class's controllerName property
	 * (e.g. 'adminproduct' - the product form - belongs to controller 'adminproducts').
	 *
	 * @param string $viewName
	 * @return string|null
	 */
	protected static function getControllerForView($viewName) {

		$className = 'ConfigboxView'.ucfirst($viewName);

		try {
			if (class_exists($className)) {
				$defaults = get_class_vars($className);
				if (!empty($defaults['controllerName'])) {
					return $defaults['controllerName'];
				}
			}
		}
		catch (Throwable $e) {
			KLog::log('Could not resolve view class "'.$viewName.'" for help: '.$e->getMessage(), 'debug');
		}

		return NULL;
	}

	/**
	 * The system a guide article belongs to, for the drawer's eyebrow.
	 *
	 * @param string $articlePath
	 * @return string Label, or '' when the path is outside a system folder
	 */
	public static function getSystemLabelForArticle($articlePath) {

		if (strpos($articlePath, '/') === false) {
			return '';
		}

		$dir = substr($articlePath, 0, strpos($articlePath, '/'));

		foreach (self::getGuideIndex()['systems'] as $system) {
			if ($system['dir'] == $dir) {
				return $system['label'];
			}
		}

		return '';
	}

	/**
	 * The HTML for the per-screen help panel (the drawer on the right of every admin screen):
	 * the screen's own note, and the guide article that goes deeper where there is one.
	 *
	 * @param string $screenName controller or view name (see getArticleForScreen)
	 * @return string
	 */
	public static function renderScreenPanel($screenName) {

		// The help area itself needs no help panel
		if ($screenName == 'adminhelp') {
			return '';
		}

		$note = self::getScreenNote($screenName);

		// The note names its own article; otherwise fall back to the controller map
		$articlePath = ($note && $note['article']) ? $note['article'] : self::getArticleForScreen($screenName);
		$article = ($articlePath) ? self::renderArticle($articlePath) : NULL;

		ob_start();
		$panelNote = $note;
		$panelArticle = $article;
		$panelSystemLabel = ($article) ? self::getSystemLabelForArticle($article['path']) : '';
		$panelScreenName = $screenName;
		include KenedoView::findPartPath('com_configbox', 'adminhelp', 'panel_content');
		return ob_get_clean();
	}

	/**
	 * The HTML for the help drawer showing ONE guide article instead of the current screen's help.
	 * This is what an in-screen help link opens (see getArticleLinkHtml): the article in the drawer,
	 * beside the form the user is filling in, instead of a navigation away from it.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return string Empty when the path names no article
	 */
	public static function renderArticlePanel($articlePath) {

		$article = self::renderArticle($articlePath);

		if (!$article) {
			return '';
		}

		ob_start();
		$panelNote = NULL;
		$panelArticle = $article;
		$panelSystemLabel = self::getSystemLabelForArticle($article['path']);
		$panelScreenName = '';
		include KenedoView::findPartPath('com_configbox', 'adminhelp', 'panel_content');
		return ob_get_clean();
	}

	/**
	 * A link for use INSIDE an admin screen (a group's notes, the text under a list's title) that
	 * opens one guide article in the help drawer - see help.js, which answers clicks on
	 * .cb-help-article-link. The href is the article in the guide browser: what a modified click
	 * opens in a new tab, and the fallback where the drawer is not on the page.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @param string $text Link text, plain (escaped here)
	 * @param string $anchor The id of a heading in the article to open it at (its slug), or ''
	 * @return string
	 */
	public static function getArticleLinkHtml($articlePath, $text, $anchor = '') {
		// Property definitions carry such links in their notes, and they are also read where no
		// address can be routed (a console command storing a record) - there the text stands alone.
		try {
			$url = self::getHelpUrl($articlePath, false);
		}
		catch (Throwable $e) {
			return hsc($text);
		}

		// The router may also answer with nothing there instead of failing
		if ((string) $url === '') {
			return hsc($text);
		}

		$anchor = preg_replace('/[^a-z0-9-]/', '', (string) $anchor);

		// getRoute() may answer with &amp; already
		return '<a class="cb-help-article-link" href="'.hsc(htmlspecialchars_decode($url)).($anchor !== '' ? '#'.$anchor : '').'" data-help-article="'.hsc($articlePath).'"'
			.($anchor !== '' ? ' data-help-anchor="'.$anchor.'"' : '').'>'
			.'<i class="fa fa-question-circle" aria-hidden="true"></i> '.hsc($text).'</a>';
	}

	/**
	 * @return string Absolute filesystem path to docs/admin-guide
	 */
	public static function getGuideDir() {
		return KenedoPlatform::p()->getComponentDir('com_configbox').'/docs/admin-guide';
	}

	/**
	 * Filesystem path to the customization layer's help folder. Its layout mirrors the guide's,
	 * so a customizer moving between the two never has to learn a second convention:
	 *
	 *   <customization>/help/_screens/<controller>.md   amends or replaces a screen note
	 *   <customization>/help/customizations/*.md        articles in the "Customizations" section
	 *   <customization>/help/<system>/<article>.md      shadows a core article of the same path
	 *   <customization>/help/**\/img/*                  images, resolved against the customization URL
	 *
	 * @return string Absolute path (may not exist - callers check)
	 */
	public static function getCustomizationHelpDir() {
		return KenedoPlatform::p()->getDirCustomization().'/'.self::CUSTOMIZATION_DIR_NAME;
	}

	/**
	 * URL base for customization-supplied help assets. Every platform implements
	 * getUrlCustomization(); without this a customization's screenshots would resolve against the
	 * component and 404, which for "we added fields to this form" is most of the value lost.
	 *
	 * @return string
	 */
	public static function getCustomizationHelpUrlBase() {
		return rtrim(KenedoPlatform::p()->getUrlCustomization(), '/').'/'.self::CUSTOMIZATION_DIR_NAME;
	}

	/**
	 * Resolves a help path (article path, or `_screens/<name>.md`) inside the customization help
	 * folder, rejecting anything that escapes it - these paths reach us from request vars.
	 *
	 * @param string $relPath
	 * @return string|null Absolute file path, or NULL when absent or out of bounds
	 */
	public static function getCustomizationHelpFile($relPath) {

		if (!$relPath || substr($relPath, -3) != '.md') {
			return NULL;
		}

		$baseDir = realpath(self::getCustomizationHelpDir());

		if (!$baseDir) {
			return NULL;
		}

		$file = realpath($baseDir.'/'.$relPath);

		if (!$file || strpos($file, $baseDir.DIRECTORY_SEPARATOR) !== 0) {
			return NULL;
		}

		return $file;
	}

	/**
	 * URL to docs/admin-guide within the installed component, for serving the co-located
	 * screenshots.
	 *
	 * The default derives it from the assets URL — that works wherever the component dir
	 * itself is web-served (Joomla, WordPress). It CANNOT work on Magento 2: there the
	 * assets URL points into the published static tree, and Magento only publishes files
	 * under a module's view/<area>/web/ — docs/ lives in the PHP lib package and never
	 * gets a URL, so every guide image 404s. A platform that needs its own mapping
	 * declares getUrlAdminGuide() (the magento2 platform publishes the guide as
	 * lib-docs/admin-guide next to lib-assets) and it wins here.
	 *
	 * @return string
	 */
	public static function getGuideUrlBase() {
		$platform = KenedoPlatform::p();
		if (method_exists($platform, 'getUrlAdminGuide')) {
			return $platform->getUrlAdminGuide();
		}
		return dirname($platform->getUrlAssets()).'/docs/admin-guide';
	}

	/**
	 * URL of the full-page help view for a given article.
	 *
	 * @param string|null $articlePath article path relative to docs/admin-guide, NULL for the landing page
	 * @return string
	 */
	public static function getHelpUrl($articlePath = NULL, $encode = true) {
		$url = 'index.php?option=com_configbox&controller=adminhelp';
		if ($articlePath) {
			$url .= '&article='.urlencode($articlePath);
		}
		return KLink::getRoute($url, $encode);
	}

	/**
	 * The guide's table of contents, built from the folder structure the way Docusaurus builds
	 * its sidebar: each system folder's _category_.json gives label and position, each article's
	 * front matter gives label, position and description.
	 *
	 * @return array systems, each: dir, label, position, readme (article info), articles (article info[])
	 */
	public static function getGuideIndex() {

		if (self::$guideIndex !== NULL) {
			return self::$guideIndex;
		}

		$guideDir = self::getGuideDir();
		$customDir = self::getCustomizationHelpDir();
		$systems = array();

		// Section folders from core, plus any the customization layer adds - "customizations" is
		// simply the one it is expected to use, not a special case in the code.
		$sectionDirs = array();
		foreach (array($guideDir, $customDir) as $root) {
			foreach ((is_dir($root)) ? scandir($root) : array() as $entry) {
				if ($entry[0] == '.' || $entry[0] == '_' || !is_dir($root.'/'.$entry)) {
					continue;
				}
				$sectionDirs[$entry] = TRUE;
			}
		}

		foreach (array_keys($sectionDirs) as $entry) {

			// The customization's _category_.json wins, so it can relabel or reorder a core
			// section as well as describe its own.
			$category = NULL;
			foreach (array($guideDir.'/'.$entry.'/_category_.json', $customDir.'/'.$entry.'/_category_.json') as $categoryFile) {
				if (is_file($categoryFile)) {
					$decoded = json_decode(file_get_contents($categoryFile), true);
					if (is_array($decoded)) {
						$category = ($category) ? array_merge($category, $decoded) : $decoded;
					}
				}
			}

			$system = array(
				'dir' => $entry,
				'label' => (!empty($category['label'])) ? $category['label'] : ucfirst($entry),
				// Unpositioned customization sections sort after the shipped ones rather than
				// interleaving with them by accident.
				'position' => (isset($category['position'])) ? (int)$category['position'] : 99,
				'readme' => NULL,
				'articles' => array(),
			);

			// Core files first, then the customization's - a shadowing file has the same path, so
			// keying by filename means it replaces rather than duplicates the entry.
			$files = array();
			foreach (array($guideDir.'/'.$entry, $customDir.'/'.$entry) as $dir) {
				foreach ((is_dir($dir)) ? scandir($dir) : array() as $file) {
					if ($file[0] == '.' || $file[0] == '_' || substr($file, -3) != '.md') {
						continue;
					}
					$files[$file] = TRUE;
				}
			}

			foreach (array_keys($files) as $file) {

				$info = self::getArticleInfo($entry.'/'.$file);

				if (!$info) {
					continue;
				}

				if (strtolower($file) == 'readme.md') {
					$system['readme'] = $info;
				}
				else {
					$system['articles'][] = $info;
				}
			}

			usort($system['articles'], function($a, $b) {
				return $a['position'] <=> $b['position'];
			});

			$systems[] = $system;
		}

		usort($systems, function($a, $b) {
			return $a['position'] <=> $b['position'];
		});

		self::$guideIndex = array(
			'readme' => self::getArticleInfo('README.md'),
			'systems' => $systems,
		);

		return self::$guideIndex;
	}

	/**
	 * The guide's search index for the help area's search box: one entry per article with
	 * everything the client-side matcher scores on. Small enough (titles, headings,
	 * descriptions - no body text) to ship whole and filter instantly in the browser.
	 *
	 * @return array[] Entries: path, url, title, label, system, description, headings[]
	 */
	public static function getSearchIndex() {

		$index = array();

		foreach (self::getGuideIndex()['systems'] as $system) {

			$articles = $system['articles'];
			if ($system['readme']) {
				array_unshift($articles, $system['readme']);
			}

			foreach ($articles as $info) {

				// Through getArticleFile(), so a shadowed or customizations-section article is
				// indexed from the file actually served rather than a core file that may not exist.
				$file = self::getArticleFile($info['path']);

				if (!$file) {
					continue;
				}

				$headings = array();
				$md = self::stripFrontMatter(file_get_contents($file));

				if (preg_match_all('/^#{2,3}\s+(.+)$/m', $md, $matches)) {
					foreach ($matches[1] as $heading) {
						$headings[] = trim(str_replace(array('**', '`', '*'), '', $heading));
					}
				}

				$index[] = array(
					'path' => $info['path'],
					// Decoded on purpose: this URL is JSON for the search box, which assigns it to
					// href from JavaScript. KLink::getRoute() escapes ampersands for HTML attributes,
					// and that escaping ends up literal in the address bar when JS sets the link.
					'url' => html_entity_decode(self::getHelpUrl($info['path']), ENT_QUOTES, 'UTF-8'),
					'title' => $info['title'],
					'label' => $info['label'],
					'system' => $system['label'],
					'description' => $info['description'],
					'headings' => $headings,
				);
			}
		}

		return $index;
	}

	/**
	 * Front matter and title of one article, without rendering its body.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return array|null path, label, title, description, position - or NULL if the path is invalid
	 */
	public static function getArticleInfo($articlePath) {

		$file = self::getArticleFile($articlePath);

		if (!$file) {
			return NULL;
		}

		$md = file_get_contents($file);
		$frontMatter = self::parseFrontMatter($md);

		$title = '';
		if (preg_match('/^#\s+(.+)$/m', $md, $matches)) {
			$title = trim($matches[1]);
		}

		return array(
			'path' => $articlePath,
			'title' => ($title) ? $title : (isset($frontMatter['sidebar_label']) ? $frontMatter['sidebar_label'] : $articlePath),
			'label' => (isset($frontMatter['sidebar_label'])) ? $frontMatter['sidebar_label'] : $title,
			'description' => (isset($frontMatter['description'])) ? $frontMatter['description'] : '',
			'position' => (isset($frontMatter['sidebar_position'])) ? (float)$frontMatter['sidebar_position'] : 99,
		);
	}

	/**
	 * Renders one guide article to HTML.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return array|null As getArticleInfo, plus 'html' - or NULL if the path is invalid
	 */
	public static function renderArticle($articlePath) {

		$info = self::getArticleInfo($articlePath);

		if (!$info) {
			return NULL;
		}

		$md = file_get_contents(self::getArticleFile($articlePath));
		$md = self::stripFrontMatter($md);

		$baseRelDir = (strpos($articlePath, '/') !== false) ? dirname($articlePath) : '';

		// A shadowing or customizations-section article keeps its images in the customization dir.
		$urlBase = (self::isCustomizationArticle($articlePath)) ? self::getCustomizationHelpUrlBase() : NULL;

		$info['html'] = self::renderMarkdown($md, $baseRelDir, $urlBase);
		$info['isCustomization'] = ($urlBase !== NULL);

		return $info;
	}

	/**
	 * Resolves an article path to its file, rejecting anything that escapes the guide directory
	 * (the path typically comes straight from a request var).
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return string|null Absolute file path, or NULL if invalid
	 */
	protected static function getArticleFile($articlePath) {

		if (!$articlePath || substr($articlePath, -3) != '.md') {
			return NULL;
		}

		// The customization layer wins: a file at the same path SHADOWS the core article, and the
		// "customizations" section exists only there. This is the same precedence the payment
		// provider registry and the template chain already use - customization ahead of core.
		$customFile = self::getCustomizationHelpFile($articlePath);

		if ($customFile) {
			return $customFile;
		}

		$guideDir = realpath(self::getGuideDir());
		$file = realpath(self::getGuideDir().'/'.$articlePath);

		if (!$guideDir || !$file || strpos($file, $guideDir.DIRECTORY_SEPARATOR) !== 0 && $file != $guideDir) {
			return NULL;
		}

		return $file;
	}

	/**
	 * The file an article path is served from - the customization's when it shadows core. For readers
	 * outside the help screens (ConfigboxDocsLibrary), with the same bounds check.
	 *
	 * @param string $articlePath article path relative to docs/admin-guide
	 * @return string|null Absolute file path, or NULL if invalid
	 */
	public static function getArticleFilePath($articlePath) {
		return self::getArticleFile($articlePath);
	}

	/**
	 * Is this article path served by the customization layer (shadowing core, or a
	 * "customizations" section article)? Decides which URL base its images resolve against.
	 *
	 * @param string $articlePath
	 * @return bool
	 */
	public static function isCustomizationArticle($articlePath) {
		return self::getCustomizationHelpFile($articlePath) !== NULL;
	}

	/**
	 * @param string $md
	 * @return string[] Front matter key/value pairs
	 */
	protected static function parseFrontMatter($md) {

		$frontMatter = array();

		if (preg_match('/^---\r?\n(.*?)\r?\n---\r?\n/s', $md, $matches)) {
			foreach (preg_split('/\r\n|\r|\n/', $matches[1]) as $line) {
				if (preg_match('/^([a-z_]+):\s*(.*)$/i', trim($line), $pair)) {
					$frontMatter[$pair[1]] = trim($pair[2]);
				}
			}
		}

		return $frontMatter;
	}

	/**
	 * @param string $md
	 * @return string Markdown without the front matter block
	 */
	protected static function stripFrontMatter($md) {
		return preg_replace('/^---\r?\n.*?\r?\n---\r?\n/s', '', $md, 1);
	}

	/**
	 * Renders guide Markdown to HTML. Only supports the constructs the authoring standard uses.
	 *
	 * @param string $md
	 * @param string $baseRelDir The article's folder relative to docs/admin-guide ('' for root),
	 *                           for resolving relative links and image paths
	 * @param string|null $urlBase URL base for images/assets. NULL means the component's guide;
	 *                             customization-supplied content passes its own (see $currentUrlBase).
	 * @return string
	 */
	public static function renderMarkdown($md, $baseRelDir = '', $urlBase = NULL) {

		// Save/restore: a nested render must not leak its base to the content around it.
		$previousUrlBase = self::$currentUrlBase;
		self::$currentUrlBase = $urlBase;

		try {
			return self::renderMarkdownInner($md, $baseRelDir);
		}
		finally {
			self::$currentUrlBase = $previousUrlBase;
		}
	}

	/**
	 * @return string The URL base images and asset links resolve against right now.
	 */
	protected static function getCurrentUrlBase() {
		return (self::$currentUrlBase !== NULL) ? self::$currentUrlBase : self::getGuideUrlBase();
	}

	/**
	 * @param string $md
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderMarkdownInner($md, $baseRelDir = '') {
		// Mind: not \R - without the u modifier it matches the lone byte 0x85, which also occurs
		// INSIDE multi-byte UTF-8 sequences (e.g. in ✅), and splitting there mangles the text
		$lines = preg_split('/\r\n|\r|\n/', $md);
		return self::renderBlocks($lines, $baseRelDir);
	}

	/**
	 * @param string[] $lines
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderBlocks($lines, $baseRelDir) {

		$html = '';
		$count = count($lines);
		$i = 0;

		while ($i < $count) {

			$line = $lines[$i];

			if (trim($line) === '') {
				$i++;
				continue;
			}

			// Fenced code block
			if (preg_match('/^\s*```/', $line)) {
				$code = array();
				$i++;
				while ($i < $count && !preg_match('/^\s*```/', $lines[$i])) {
					$code[] = $lines[$i];
					$i++;
				}
				$i++;
				$html .= '<pre class="cb-help-code"><code>'.htmlspecialchars(implode("\n", $code), ENT_QUOTES, 'UTF-8').'</code></pre>'."\n";
				continue;
			}

			// Admonition (Docusaurus): ":::warning Optional title" ... ":::"
			if (preg_match(self::ADMONITION_OPEN_PATTERN, $line, $matches)) {
				$html .= self::renderAdmonition($lines, $i, $matches, $baseRelDir);
				continue;
			}

			// A closing fence without its opening one: dropped, not shown as text
			if (preg_match('/^\s*:{3,}\s*$/', $line)) {
				$i++;
				continue;
			}

			// Heading
			if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $matches)) {
				$level = strlen($matches[1]);
				$text = trim($matches[2]);
				$id = self::slugify($text);
				$html .= '<h'.$level.' id="'.$id.'">'.self::renderInline($text, $baseRelDir).'</h'.$level.'>'."\n";
				$i++;
				continue;
			}

			// Horizontal rule
			if (preg_match('/^\s*(-{3,}|\*{3,})\s*$/', $line)) {
				$html .= '<hr>'."\n";
				$i++;
				continue;
			}

			// Blockquote
			if (preg_match('/^\s*>/', $line)) {
				$quoteLines = array();
				while ($i < $count && (preg_match('/^\s*>/', $lines[$i]) || (trim($lines[$i]) !== '' && !empty($quoteLines)))) {
					// Lazy continuation lines (no > marker) belong to the quote until a blank line
					if (!preg_match('/^\s*>/', $lines[$i]) && trim($lines[$i]) === '') {
						break;
					}
					$quoteLines[] = preg_replace('/^\s*>\s?/', '', $lines[$i]);
					$i++;
				}
				$html .= '<blockquote class="cb-help-note">'."\n".self::renderBlocks($quoteLines, $baseRelDir).'</blockquote>'."\n";
				continue;
			}

			// Table
			if (self::isTableStart($lines, $i)) {
				$tableLines = array();
				while ($i < $count && strpos(trim($lines[$i]), '|') === 0) {
					$tableLines[] = trim($lines[$i]);
					$i++;
				}
				$html .= self::renderTable($tableLines, $baseRelDir);
				continue;
			}

			// List (ordered or unordered)
			if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line)) {
				$html .= self::renderList($lines, $i, $baseRelDir);
				continue;
			}

			// Standalone image on its own line gets a figure treatment
			if (preg_match('/^\s*!\[([^\]]*)\]\(([^)\s]+)\)\s*$/', $line, $matches)) {
				$html .= self::renderImage($matches[1], $matches[2], $baseRelDir)."\n";
				$i++;
				continue;
			}

			// Paragraph: gather until a blank line or the start of another block
			$paragraph = array();
			while ($i < $count && trim($lines[$i]) !== ''
				&& !preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i])
				&& !preg_match('/^#{1,6}\s+/', $lines[$i])
				&& !preg_match('/^\s*(>|```|:::)/', $lines[$i])
				&& strpos(trim($lines[$i]), '|') !== 0) {
				$paragraph[] = trim($lines[$i]);
				$i++;
			}

			// A line no branch consumes (e.g. a lone | line that is not a table start) must
			// still advance, otherwise the loop would never end
			if (!$paragraph) {
				$paragraph[] = trim($lines[$i]);
				$i++;
			}

			$html .= '<p>'.self::renderInline(implode(' ', $paragraph), $baseRelDir).'</p>'."\n";
		}

		return $html;
	}

	/**
	 * Renders a Docusaurus admonition as a box: ":::note Title" (or ":::note[Title]") opens it, a line of the same
	 * number of colons closes it. The body is Markdown of its own, so an admonition may hold lists, code or another
	 * admonition fenced with more colons. Without a closing fence the box runs to the end of the content, as in
	 * Docusaurus.
	 *
	 * Output: <aside class="cb-help-admonition cb-help-admonition--{type}"> with an optional
	 * <p class="cb-help-admonition-title"> - help.css styles it per type through --cb-help-admonition-* tokens.
	 *
	 * @param string[] $lines
	 * @param int $i Index of the opening line; left at the line after the closing fence
	 * @param string[] $matches The match of ADMONITION_OPEN_PATTERN on the opening line
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderAdmonition($lines, &$i, $matches, $baseRelDir) {

		$fence = $matches[1];
		$type = strtolower($matches[2]);
		$type = isset(self::$admonitionTypes[$type]) ? self::$admonitionTypes[$type] : 'note';
		// preg_match leaves out groups that took no part at the end of the match
		$title = (isset($matches[3]) && $matches[3] !== '') ? $matches[3] : (isset($matches[4]) ? $matches[4] : '');
		$title = trim($title);

		$body = array();
		$count = count($lines);
		$i++;
		while ($i < $count && !preg_match('/^\s*'.preg_quote($fence, '/').'\s*$/', $lines[$i])) {
			$body[] = $lines[$i];
			$i++;
		}
		$i++;

		$html = '<aside class="cb-help-admonition cb-help-admonition--'.$type.'" role="note">'."\n";
		if ($title !== '') {
			$html .= '<p class="cb-help-admonition-title">'.self::renderInline($title, $baseRelDir).'</p>'."\n";
		}
		$html .= self::renderBlocks($body, $baseRelDir);
		$html .= '</aside>'."\n";

		return $html;
	}

	/**
	 * Opening line of an admonition: the fence (3+ colons), the type, then a title in brackets or after a space.
	 */
	const ADMONITION_OPEN_PATTERN = '/^\s*(:{3,})([a-z]+)(?:\[([^\]]*)\])?(?:\s+(.*))?\s*$/i';

	/**
	 * @var string[] Admonition types Docusaurus knows => the box drawn (class suffix). Unknown types draw a note.
	 */
	protected static $admonitionTypes = array(
		'note' => 'note',
		'tip' => 'tip',
		'info' => 'info',
		'warning' => 'warning',
		'caution' => 'warning',
		'danger' => 'danger',
	);

	/**
	 * A table starts with a | line followed by a |---|---| separator line.
	 *
	 * @param string[] $lines
	 * @param int $i
	 * @return bool
	 */
	protected static function isTableStart($lines, $i) {
		if (strpos(trim($lines[$i]), '|') !== 0) {
			return false;
		}
		return (isset($lines[$i + 1]) && preg_match('/^\s*\|?[\s:|-]+\|?\s*$/', $lines[$i + 1]) && strpos($lines[$i + 1], '-') !== false);
	}

	/**
	 * @param string[] $tableLines Trimmed lines, each starting with |
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderTable($tableLines, $baseRelDir) {

		$html = '<div class="cb-help-table-wrap"><table class="cb-help-table">'."\n";

		foreach ($tableLines as $rowNumber => $rowLine) {

			// The |---|---| separator row
			if ($rowNumber == 1) {
				continue;
			}

			$cells = explode('|', trim($rowLine, '|'));
			$tag = ($rowNumber == 0) ? 'th' : 'td';

			if ($rowNumber == 0) {
				$html .= '<thead>';
			}
			elseif ($rowNumber == 2) {
				$html .= '<tbody>';
			}

			$html .= '<tr>';
			foreach ($cells as $cell) {
				$html .= '<'.$tag.'>'.self::renderInline(trim($cell), $baseRelDir).'</'.$tag.'>';
			}
			$html .= '</tr>';

			if ($rowNumber == 0) {
				$html .= '</thead>'."\n";
			}
		}

		$html .= '</tbody></table></div>'."\n";

		return $html;
	}

	/**
	 * Renders one list (with nested lists, and block content like images or tables inside items).
	 * Advances $i past the list.
	 *
	 * @param string[] $lines All lines of the current block scope
	 * @param int $i Current position, must be a list item start. Passed by reference.
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderList($lines, &$i, $baseRelDir) {

		$count = count($lines);

		preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i], $matches);
		$itemIndent = strlen($matches[1]);
		$ordered = (bool)preg_match('/^\d+\.$/', $matches[2]);

		$markerPattern = ($ordered) ? '/^(\s*)(\d+)\.\s+(.*)$/' : '/^(\s*)[-*]\s+(.*)$/';

		$items = array();
		$currentItem = NULL;
		$contentIndent = $itemIndent + (($ordered) ? 3 : 2);

		while ($i < $count) {

			$line = $lines[$i];

			if (trim($line) === '') {

				// A blank line ends the list unless what follows still belongs to it: deeper-indented
				// content (loose item content), or the next sibling item after a blank separator
				$j = $i + 1;
				while ($j < $count && trim($lines[$j]) === '') {
					$j++;
				}

				if ($j >= $count) {
					break;
				}

				$nextIndent = strlen($lines[$j]) - strlen(ltrim($lines[$j]));

				if ($nextIndent >= $contentIndent && $currentItem !== NULL) {
					$currentItem[] = '';
					$i++;
					continue;
				}

				if ($nextIndent == $itemIndent && preg_match($markerPattern, $lines[$j])) {
					$i = $j;
					continue;
				}

				break;
			}

			$lineIndent = strlen($line) - strlen(ltrim($line));

			if ($lineIndent == $itemIndent && preg_match($markerPattern, $line, $matches)) {
				if ($currentItem !== NULL) {
					$items[] = $currentItem;
				}
				$currentItem = array(($ordered) ? $matches[3] : $matches[2]);
			}
			elseif ($lineIndent > $itemIndent && $currentItem !== NULL) {
				$currentItem[] = substr($line, min($contentIndent, $lineIndent));
			}
			else {
				break;
			}

			$i++;
		}

		if ($currentItem !== NULL) {
			$items[] = $currentItem;
		}

		$tag = ($ordered) ? 'ol' : 'ul';
		$html = '<'.$tag.'>'."\n";

		foreach ($items as $itemLines) {
			$html .= '<li>'.self::renderListItemContent($itemLines, $baseRelDir).'</li>'."\n";
		}

		$html .= '</'.$tag.'>'."\n";

		return $html;
	}

	/**
	 * An item that is a single plain paragraph renders inline (tight list). Anything more -
	 * nested lists, images, tables, multiple paragraphs - goes through the block renderer.
	 *
	 * @param string[] $itemLines Dedented content lines of one list item
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderListItemContent($itemLines, $baseRelDir) {

		$hasBlockContent = false;

		foreach ($itemLines as $index => $line) {
			if ($index == 0) {
				continue;
			}
			if (trim($line) === ''
				|| preg_match('/^\s*([-*]|\d+\.)\s+/', $line)
				|| preg_match('/^\s*!\[/', $line)
				|| strpos(trim($line), '|') === 0
				|| preg_match('/^\s*```/', $line)) {
				$hasBlockContent = true;
				break;
			}
		}

		if (!$hasBlockContent) {
			return self::renderInline(implode(' ', array_map('trim', $itemLines)), $baseRelDir);
		}

		// First line is the item's lead paragraph, the rest gets block treatment
		$leadLines = array();
		$restLines = array();
		$inLead = true;

		foreach ($itemLines as $index => $line) {
			if ($inLead && trim($line) !== ''
				&& !preg_match('/^\s*([-*]|\d+\.)\s+/', $line)
				&& !preg_match('/^\s*!\[/', $line)
				&& strpos(trim($line), '|') !== 0
				&& !preg_match('/^\s*```/', $line)) {
				$leadLines[] = trim($line);
			}
			else {
				$inLead = false;
				$restLines[] = $line;
			}
		}

		$html = '';
		if ($leadLines) {
			$html .= '<p>'.self::renderInline(implode(' ', $leadLines), $baseRelDir).'</p>'."\n";
		}
		$html .= self::renderBlocks($restLines, $baseRelDir);

		return $html;
	}

	/**
	 * Inline Markdown: code spans, images, links, bold, italic. Text is HTML-escaped first,
	 * code span contents are protected from the other transforms.
	 *
	 * @param string $text
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderInline($text, $baseRelDir) {

		$text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

		// Protect code spans
		$codeSpans = array();
		$text = preg_replace_callback('/`([^`]+)`/', function($matches) use (&$codeSpans) {
			$token = "\x1A".count($codeSpans)."\x1A";
			$codeSpans[$token] = '<code>'.$matches[1].'</code>';
			return $token;
		}, $text);

		// Images
		$text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function($matches) use ($baseRelDir) {
			return self::renderImage($matches[1], $matches[2], $baseRelDir);
		}, $text);

		// Links
		$text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function($matches) use ($baseRelDir) {
			return self::renderLink($matches[1], $matches[2], $baseRelDir);
		}, $text);

		// Bold, then italic
		$text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text);
		$text = preg_replace('/(?<![\w*])\*([^*\s][^*]*)\*(?![\w*])/', '<em>$1</em>', $text);

		// Restore code spans
		if ($codeSpans) {
			$text = strtr($text, $codeSpans);
		}

		return $text;
	}

	/**
	 * @param string $altEscaped Already HTML-escaped alt text (may still hold markdown emphasis, which is dropped)
	 * @param string $src As written in the article (relative to the article's folder)
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderImage($altEscaped, $src, $baseRelDir) {

		$alt = trim(str_replace(array('**', '*'), '', $altEscaped));

		if (preg_match('#^https?://#', $src)) {
			$url = $src;
		}
		else {
			$url = self::getCurrentUrlBase().'/'.self::resolveRelPath($src, $baseRelDir);
		}

		return '<img class="cb-help-img" src="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" alt="'.$alt.'" loading="lazy">';
	}

	/**
	 * Relative .md links become adminhelp view links, anything external opens in a new tab.
	 *
	 * @param string $textEscaped Already HTML-escaped link text (may hold further inline markdown)
	 * @param string $href As written in the article
	 * @param string $baseRelDir
	 * @return string
	 */
	protected static function renderLink($textEscaped, $href, $baseRelDir) {

		$text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $textEscaped);

		if (preg_match('#^https?://#', $href)) {
			return '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'" target="_blank" rel="noopener">'.$text.'</a>';
		}

		if (strpos($href, '#') === 0) {
			return '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
		}

		// Split off an optional #anchor
		$anchor = '';
		if (strpos($href, '#') !== false) {
			list($href, $anchor) = explode('#', $href, 2);
			$anchor = '#'.$anchor;
		}

		if (substr($href, -3) == '.md') {
			$articlePath = self::resolveRelPath($href, $baseRelDir);
			// ajax-target-link keeps the navigation inside the admin shell (see kenedo.js)
			return '<a class="ajax-target-link" href="'.self::getHelpUrl($articlePath).htmlspecialchars($anchor, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
		}

		// Relative non-md link (does not occur in the guide, kept working just in case)
		$url = self::getCurrentUrlBase().'/'.self::resolveRelPath($href, $baseRelDir);
		return '<a href="'.htmlspecialchars($url.$anchor, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
	}

	/**
	 * Resolves ./ and ../ segments of a link target against the article's folder.
	 *
	 * @param string $relPath As written in the article
	 * @param string $baseRelDir The article's folder relative to docs/admin-guide ('' for root)
	 * @return string Normalized path relative to docs/admin-guide
	 */
	protected static function resolveRelPath($relPath, $baseRelDir) {

		$combined = ($baseRelDir !== '') ? $baseRelDir.'/'.$relPath : $relPath;

		$parts = array();
		foreach (explode('/', $combined) as $part) {
			if ($part === '' || $part === '.') {
				continue;
			}
			if ($part === '..') {
				array_pop($parts);
				continue;
			}
			$parts[] = $part;
		}

		return implode('/', $parts);
	}

	/**
	 * @param string $text Heading text (may still hold inline markdown)
	 * @return string Anchor id, the way Docusaurus/GitHub slugify headings
	 */
	protected static function slugify($text) {
		$text = strtolower(trim(strip_tags(str_replace(array('**', '`', '*'), '', $text))));
		$text = preg_replace('/[^a-z0-9\s-]/', '', $text);
		$text = preg_replace('/[\s-]+/', '-', $text);
		return trim($text, '-');
	}

}
