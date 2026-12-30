<?php
use Rovexo\CbxCore\Cbx;

class ConfigboxViewHelper {

	protected static $gotAdded = false;
	protected static $memoCacheBusterValue = NULL;


	/**
	 * Gives you a string to be used as cache buster value for static assets.
	 * @return string
	 */
	static function getCacheBusterValue() {

		if (self::$memoCacheBusterValue === NULL) {

			// Prepare a value that we later use as GET parameter value for cache busting
			self::$memoCacheBusterValue = KenedoPlatform::p()->getApplicationVersion();

			// If you define a function called 'getReleaseNumber' you can make your own custom files 'cache-safe'
			$releaseNumber = function_exists('getReleaseNumber') ? (string) getReleaseNumber() : '';

			if ($releaseNumber !== '') {
				self::$memoCacheBusterValue .= '-'. $releaseNumber;
			}

		}

		return self::$memoCacheBusterValue;

	}

	/**
	 * The script libraries that come as ES modules: the name scripts import them by => the file under the
	 * assets folder, without '.js' ('.min' is added where minified scripts are served). The files are made
	 * from the vendored libraries by build/vendor-esm.php.
	 *
	 * @return string[]
	 */
	static function getVendorScriptModules() {
		return array(
			'cbj'         => 'kenedo/external/jquery-3.7.1/jquery.esm',
			// Scripts import 'bootstrap', which is assets/javascript/bootstrap.js: the library within the component's scope
			'bootstrap.library' => 'kenedo/external/bootstrap-5.3.8/js/bootstrap.bundle.esm',
			'tomselect'   => 'kenedo/external/tom-select-2.6.2/js/tom-select.complete.esm',
			'modelviewer' => 'kenedo/external/model-viewer-4.4.0/model-viewer-umd.esm.min',
		);
	}

	/**
	 * The page's import map: every ES module by the name scripts import it by ('configbox/questions', 'cbj')
	 * => its URL, with '.min' and the cache buster as the settings say. One module has one URL on a page -
	 * that is what makes it exist once - so every import goes through these names, never through a path.
	 *
	 * In it (made by the service Framework\Assets\ScriptModules, which a store can replace):
	 * - the loader, assets/main.js, as 'configbox/main'
	 * - the component's modules: assets/javascript/<path>.js as 'configbox/<path>', and 'kenedo'
	 * - the libraries of getVendorScriptModules()
	 * - the store's modules: <customization>/assets/javascript/<path>.js as 'configbox/custom/<path>'
	 * - what the store's function cbGetCustomScriptModules() gives (name => URL), which also replaces an
	 *   entry of the same name
	 *
	 * Scripts in the AMD format (define(...)) are not in it: main.js loads those with RequireJS.
	 *
	 * @return string[] Name => URL
	 */
	static function getScriptModules() {

		static $memo = null;

		if ($memo !== null) {
			return $memo;
		}

		$platform = KenedoPlatform::p();

		$modules = Cbx::get(\Rovexo\CbxCore\Framework\Assets\ScriptModules::class)->getMap(
			new \Rovexo\CbxCore\Framework\Assets\ScriptModuleSource($platform->getDirAssets(), $platform->getUrlAssets()),
			new \Rovexo\CbxCore\Framework\Assets\ScriptModuleSource($platform->getDirCustomizationAssets(), $platform->getUrlCustomizationAssets()),
			self::getVendorScriptModules(),
			// Names that differ from the file's: the two editors, the Bootstrap 4 style jQuery plugins and Bootstrap
			array('configbox/ruleEditor' => 'configbox/rule-editor', 'configbox/calcEditor' => 'configbox/calc-editor', 'cbj.bootstrap' => 'configbox/cbj.bootstrap', 'bootstrap' => 'configbox/bootstrap'),
			(bool) CbSettings::getInstance()->get('use_minified_js'),
			CbSettings::getInstance()->get('use_assets_cache_buster') ? '?version='.self::getCacheBusterValue() : ''
		);

		if (function_exists('cbGetCustomScriptModules')) {
			foreach ((array) cbGetCustomScriptModules() as $name => $url) {
				$modules[(string) $name] = (string) $url;
			}
		}

		$memo = $modules;

		return $memo;
	}

	/**
	 * Puts the import map alone on the page, through the platform: for a page that has none of ConfigBox's
	 * scripts yet and may load them later (the product advisor on the website's pages). A browser takes an
	 * import map only before the page's first ES module is asked for - Firefox to this day - and Joomla's
	 * and WordPress's own pages load modules, so a map that comes with the scripts would come too late.
	 *
	 * @return bool Whether the map will be on the page. FALSE: the platform has no way for it; the loader
	 *              then writes the map when it comes, which works where the page loaded no module before
	 */
	static function addScriptModuleMap() {

		$platform = KenedoPlatform::p();

		$placed = method_exists($platform, 'addScriptModules') ? (array) $platform->addScriptModules(self::getScriptModules(), '') : array();

		return !empty($placed['map']);
	}

	/**
	 * Puts the script loader on the page: the import map (getScriptModules()), the settings for the scripts
	 * (a JSON element with the id cb-app-config; module configbox/server has them as `config`) and main.js
	 * as a module.
	 *
	 * By design that method gets called in the KenedoView's renderView method (Through KenedoView::addAssets).
	 *
	 * The import map goes where the platform puts it (KenedoPlatform addScriptModules(), optional: Joomla
	 * and WordPress add the names to the import map they write themselves, since a page can rely on one
	 * map only in older browsers). Where a platform has no such method, or it is too late for it, the
	 * inline script writes the map into the page itself.
	 *
	 * Scripts get a module with `import x from 'configbox/x'`, with cbimport('configbox/x') (a promise) or
	 * with cbrequire(['configbox/x'], function(x) {}), which also loads a store's AMD modules.
	 */
	static function addAmdLoader() {

		self::$gotAdded = true;

		$js = self::getAmdLoaderJs();

		// Now let the platform put that JS in a new JS tag in the HTML doc's body
		KenedoPlatform::p()->addScriptDeclaration($js, true, true);

	}

	static function amdLoaderWasAdded() {
		return self::$gotAdded;
	}

	/**
	 * Returns the JS code that creates the requireJS script tag
	 * @return string
	 */
	/**
	 * The rich-text editor's interface language for the person's language: the code TinyMCE names
	 * its language pack by and, when the pack is not the vendored copy's own, where to load it from.
	 * Empty when there is none - the editor then stays English (it always was: no language was set).
	 *
	 * Looks in the vendored TinyMCE first, then where Joomla has its own (the same major version, with the
	 * packs of every installed language).
	 *
	 * @return array{code: string, url: string}|array{}
	 */
	static function getTinyMceLanguage() {

		$tag = (string) KText::getLanguageTag();
		if ($tag === '' || stripos($tag, 'en') === 0) {
			return array();
		}

		$candidates = array_unique(array(str_replace('-', '_', $tag), substr($tag, 0, 2)));

		foreach ($candidates as $code) {
			if (is_file(KenedoPlatform::p()->getDirAssets().'/kenedo/external/tinymce-6.8.6/langs/'.$code.'.js')) {
				return array('code' => $code, 'url' => '');
			}
		}

		$folder = rtrim(KenedoPlatform::p()->getRootDirectory(), '/').'/media/vendor/tinymce/langs/';

		foreach ($candidates as $code) {
			if (is_file($folder.$code.'.js')) {
				return array('code' => $code, 'url' => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/media/vendor/tinymce/langs/'.$code.'.js');
			}
		}

		return array();
	}

	/**
	 * @return bool Whether the platform says this page may be served to other visitors from a full-page
	 *              cache (KenedoPlatform isPageSharedByCache(), optional; only Magento has one today).
	 */
	static function pageIsSharedByCache() {
		$platform = KenedoPlatform::p();
		return method_exists($platform, 'isPageSharedByCache') && $platform->isPageSharedByCache();
	}

	/**
	 * Always false. Whether a page asks for the minified scripts is decided by the setting use_minified_js
	 * alone; the look at the files and their dates is gone. The method stays for site templates that call it
	 * to choose which script to preload: without it every storefront page of such a store stopped.
	 *
	 * @deprecated Ask the setting: CbSettings::getInstance()->get('use_minified_js')
	 * @return bool
	 */
	static function minifiedJsBuildIsStale() {
		return false;
	}

	/**
	 * @param bool $pageHasLoaded The script runs on a page that has finished loading: it must not wait for the
	 *                            load event (setting add_requirejs_onload), which is over
	 */
	static function getAmdLoaderJs($pageHasLoaded = false) {

		// Prepare a value that we later use as GET parameter value for cache busting
		$cacheVar = self::getCacheBusterValue();

		$useCacheBuster = (bool) CbSettings::getInstance()->get('use_assets_cache_buster');
		$useMinifiedCss = (bool) CbSettings::getInstance()->get('use_minified_css');
		$useMinifiedJs  = (bool) CbSettings::getInstance()->get('use_minified_js');

		// The settings decide, nothing else: no look at the files or their dates. The .min files are made when a
		// release package is built; a developer checkout has none, so a dev site switches both settings off
		// (with use_minified_js on, main.js asks for a .min.js of every module).

		$queryStringPart = ($useCacheBuster) ? '?version=' . $cacheVar : '';

		// RequireJS: main.js loads it when a script in the AMD format is asked for
		$urlRequireJs = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/requirejs-2.3.6/require'.($useMinifiedJs ? '.min' : '').'.js';

		// The import map and the loader: by the platform where it can, else by the inline script below
		$importMap = array('imports' => self::getScriptModules());
		$urlMainJs = $importMap['imports']['configbox/main'];
		$platform = KenedoPlatform::p();
		$placed = array('map' => false, 'entry' => false);

		if (!$pageHasLoaded && method_exists($platform, 'addScriptModules')) {
			$placed = array_merge($placed, (array) $platform->addScriptModules($importMap['imports'], 'configbox/main'));
		}

		$requireCustomJs = file_exists(KenedoPlatform::p()->getDirCustomizationAssets().'/javascript/custom.js');
		$requireCustomQuestionJs = file_exists(KenedoPlatform::p()->getDirCustomizationAssets().'/javascript/custom_questions.js');

		// A whole lot of settings for the scripts, as JSON in the element #cb-app-config: main.js reads them,
		// and the module configbox/server has them as `config`
		$appConfig = array(
			// By name: for the statistics of the dashboard and for a store's scripts
			'platformName'      => KenedoPlatform::getName(),
			'urlSystemAssets'   => KenedoPlatform::p()->getUrlAssets(),
			'urlCustomAssets'   => KenedoPlatform::p()->getUrlCustomizationAssets(),
			'urlBase'           => KenedoPlatform::p()->getUrlBase(),
			'urlRequireJs'      => $urlRequireJs,
			'urlTinyMceBase'    => KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tinymce-6.8.6/',
			'tinyMceLanguage'   => self::getTinyMceLanguage(),
			'languageCode'      => KText::getLanguageCode(),
			'languageTag'      	=> KText::getLanguageTag(),
			'decimalSymbol'     => KText::_('DECIMAL_MARK', '.'),
			'thousandsSeparator'=> KText::_('DIGIT_GROUPING_SYMBOL', ','),
			'cacheVar'			=> $cacheVar,
			'urlXhr'            => KLink::getRoute('index.php?option=com_configbox&output_mode=view_only', false),
			// Generic API endpoint URL template. The JS server module replaces the __CONTROLLER__
			// and __TASK__ placeholders with the actual controller/task names. The platform layer
			// owns the URL shape (e.g. /cbx-api/[controller]/[task] on Joomla with SEF on, or a
			// query-string URL when SEF is off), so the JS stays platform-agnostic.
			'urlEndpointBase'   => KLink::getEndpointUrl('__CONTROLLER__', '__TASK__', false),
			'useMinifiedJs'		=> $useMinifiedJs,
			'useMinifiedCss'	=> $useMinifiedCss,
			'useAssetsCacheBuster' 		=> $useCacheBuster,
			'requireCustomJs'			=> $requireCustomJs,
			'requireCustomQuestionJs'	=> $requireCustomQuestionJs,
			// The session's form token, which every task that changes something asks for - configbox/server
			// sends it with each request and puts it into the page's POST forms (ConfigboxFormTokenHelper).
			// Not on a page a full-page cache may give to other visitors (Magento's product pages): the
			// first request then gets the session's token from its 403 and is sent once more. Nor on a page drawn on a
			// provisional session (KSession::isProvisional(), the configurator page of a new visitor): the token would be
			// nobody's - configbox/configurationsession brings the session's token with the start and arms the forms. On any
			// other page making the token starts a new visitor's session, so that its forms work at the first try.
			'formToken'					=> (self::pageIsSharedByCache() || KSession::isProvisional()) ? '' : ConfigboxFormTokenHelper::getToken(),
			// Setting "Wait for cookie consent" (Settings > Data protection): configbox/consent holds statistics,
			// maps and other sites' media back until the store's cookie banner grants them. Never in the back office.
			'consentRequired'			=> KenedoPlatform::p()->isAdminArea() ? false : (CbSettings::getInstance()->get('consent_required', '0') == '1'),
			// The skip link every storefront page gets as its first stop (configbox/a11y); '' in the back office
			'skipLinkText'				=> KenedoPlatform::p()->isAdminArea() ? '' : KText::_('SKIP_TO_MAIN_CONTENT', 'Skip to main content'),
			// Conversion tracking (configbox/tracking); null while it is off
			'tracking'					=> KenedoPlatform::p()->isAdminArea() ? null : ConfigboxTracking::getScriptConfig(),
		);

		// You can create a function called 'cbGetCustomRequirePaths' to add paths to the requireJS configuration
		if (function_exists('cbGetCustomRequirePaths')) {
			$appConfig['customPaths'] = cbGetCustomRequirePaths();
		}

		// You can create a function called 'cbGetCustomRequireShims' to add shims to the requireJS configuration
		if (function_exists('cbGetCustomRequireShims')) {
			$appConfig['customShims'] = cbGetCustomRequireShims();
		}

		if (KenedoPlatform::p()->isAdminArea()) {
			$addOnload = true;
		}
		else {
			$addOnload = (bool) CbSettings::getInstance()->get('add_requirejs_onload');
		}

		if ($pageHasLoaded) {
			$addOnload = false;
		}

		// The inline script: the settings, the import map (unless the platform placed it), then main.js as a module
		$js = "
		(function (urlMainJs, appConfig, importMap, addOnload) {

			const nonce = (document.currentScript && document.currentScript.nonce) || '';

			// The settings for the scripts (main.js and configbox/server read them)
			if (!document.getElementById('cb-app-config')) {
				const config = document.createElement('script');
				config.type = 'application/json';
				config.id = 'cb-app-config';
				config.textContent = appConfig;
				document.head.appendChild(config);
			}

			// At once, also where main.js waits for the load event: a browser takes an import map only
			// before the first module of the page is asked for
			const hasMap = Array.prototype.some.call(document.querySelectorAll('script[type=\"importmap\"]'), function(map) {
				return map.textContent.indexOf('\"configbox/server\"') !== -1;
			});

			if (importMap && !hasMap) {
				const map = document.createElement('script');
				map.type = 'importmap';
				map.nonce = nonce;
				map.textContent = importMap;
				document.head.appendChild(map);
			}

			const fn = function() {

				if (!urlMainJs || document.getElementById('cb-main-tag')) {
					return;
				}

				const mainScript = document.createElement('script');
				mainScript.id = 'cb-main-tag';
				mainScript.type = 'module';
				mainScript.nonce = nonce;
				mainScript.src = urlMainJs;
				document.head.appendChild(mainScript);

			}

			// See setting add_requirejs_onload: load either immediately or onload
			if (addOnload == true && document.readyState !== 'complete') {
				window.addEventListener('load', fn);
			}
			else {
				fn();
			}

		})(".json_encode($placed['entry'] ? '' : $urlMainJs, JSON_UNESCAPED_SLASHES).", ".json_encode(json_encode($appConfig)).", ".json_encode($placed['map'] ? '' : json_encode($importMap, JSON_UNESCAPED_SLASHES)).", ".json_encode($addOnload).");
		";

		return $js;

	}

	/**
	 * @param string $html
	 */
	static function processRelativeUrls(&$html) {

		// Rewrite paths to images if necessary
		preg_match_all("/src=\"(.*)\"/Ui", $html, $images);
		preg_match_all("/url(.*)/Ui", $html, $backgrounds);

		// Init replacement array
		$replacements = array();

		// Check sources for images
		if (isset($images[1])) {
			foreach ($images[1] as $imagePath) {
				if (strpos($imagePath,'http') !== 0) {
					$replacements[$imagePath] = $imagePath;
				}
			}
		}
		// Check sources for CSS backgrounds and similar
		if (isset($backgrounds[1])) {
			foreach ($backgrounds[1] as $imagePath) {
				if (strpos($imagePath,'http') !== 0) {
					$replacements[$imagePath] = $imagePath;
				}
			}
		}

		// Replace relative URLs with absolute ones
		foreach ($replacements as $replacement) {
			$html = str_replace($replacement, KenedoPlatform::p()->getUrlBase() .'/'. $replacement, $html);
		}

	}

	/**
	 * Names ConfigBox in a generator meta tag, once per request, on the storefront pages that show a part of it.
	 * Without a version number: that would tell strangers which release a store runs.
	 *
	 * A store changes the text with the event onConfigboxGetGeneratorTag, or leaves the tag out with an empty one.
	 */
	static function addGeneratorTag() {

		static $added = false;

		if ($added || KenedoPlatform::p()->isAdminArea()) {
			return;
		}
		$added = true;

		$text = 'CBX - https://www.cbx-configurator.com';
		KenedoObserver::triggerEvent('onConfigboxGetGeneratorTag', array(&$text));

		if (trim((string) $text) !== '') {
			KenedoPlatform::p()->setGeneratorTag(trim((string) $text));
		}

	}

	/**
	 * @deprecated No longer in use (see KenedoView::loadAsssets)
	 */
	static function loadGeneralAssets() {

	}
}