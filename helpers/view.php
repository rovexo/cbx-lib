<?php
class ConfigboxViewHelper {

	protected static $gotAdded = false;
	protected static $memoCacheBusterValue = NULL;
	protected static $memoMinifiedJsIsStale = NULL;

	protected static $memoMinifiedCssIsComplete = NULL;

	/**
	 * Gives you a string to be used as cache buster value for static assets.
	 * @return string
	 */
	static function getCacheBusterValue() {

		if (self::$memoCacheBusterValue === NULL) {

			// Prepare a value that we later use as GET parameter value for cache busting
			self::$memoCacheBusterValue = KenedoPlatform::p()->getApplicationVersion();

			// If you define a function called 'getReleaseNumber' you can make your own custom files 'cache-safe'
			if (function_exists('getReleaseNumber')) {
				self::$memoCacheBusterValue .= '-'. getReleaseNumber();
			}

		}

		return self::$memoCacheBusterValue;

	}

	/**
	 * Tells if the minified JS build on this install is missing or OLDER than the plain sources.
	 *
	 * The existence of main.min.js alone is not enough to trust the build: .min.js files are
	 * gitignored build artifacts, so on a dev install that once had a package installed and then
	 * moved on via git, the old min files stay behind while the sources advance. The runtime then
	 * serves a Frankenstein frontend - modules the old build knew load their STALE .min.js, modules
	 * added since load their current source - and the two halves speak different contracts.
	 *
	 * That is not hypothetical: the WordPress dev site served a pre-rework server.min.js next to the
	 * current cart.js, whose storeQuantity() awaited the old jqXHR envelope, read `response.ok` off
	 * it (undefined), took the error branch and died on `response.errors.join` - so a cart quantity
	 * change stored fine server-side but never refreshed the summary, which read exactly like a
	 * pricing bug (E2E spec K3, diagnosed 2026-08-02).
	 *
	 * Freshness means what build/minify-js.sh --check means: every covered source has a .min.js
	 * sibling at least as new as itself. Covered set and exclusions mirror the build script:
	 * assets/main.js, assets/javascript/**, assets/debug/**, assets/kenedo/kenedo.js; *.min.js,
	 * external/ and vendor/ are no sources. One stale file fails the whole build on purpose - min
	 * and plain must never mix.
	 *
	 * Memoized per request: the answer costs one stat() per JS file, and every rendered view asks.
	 *
	 * @return bool true if minified JS must not be served
	 */
	/**
	 * Whether every stylesheet in assets/css has a fresh .min.css sibling. For the scripts that load a
	 * stylesheet themselves (loginModal.js reads config.useMinifiedCss): KenedoView swaps to a .min.css
	 * per file on the server, a script cannot look - on a dev checkout without a build it asked for
	 * login.min.css, got a 404, and the sign-in modal showed unstyled.
	 *
	 * Memoized per request.
	 *
	 * @return bool
	 */
	static function minifiedCssBuildIsComplete() {

		if (self::$memoMinifiedCssIsComplete !== NULL) {
			return self::$memoMinifiedCssIsComplete;
		}

		$complete = true;

		foreach ((array) glob(KenedoPlatform::p()->getDirAssets().'/css/*.css') as $source) {
			if (substr($source, -8) === '.min.css') {
				continue;
			}
			$min = substr($source, 0, -4).'.min.css';
			if (is_file($min) == false || filemtime($min) < filemtime($source)) {
				$complete = false;
				break;
			}
		}

		self::$memoMinifiedCssIsComplete = $complete;
		return $complete;
	}

	static function minifiedJsBuildIsStale() {

		if (self::$memoMinifiedJsIsStale !== NULL) {
			return self::$memoMinifiedJsIsStale;
		}

		$dirAssets = KenedoPlatform::p()->getDirAssets();

		// No build at all - the pre-existing sentinel check
		if (is_file($dirAssets.'/main.min.js') == false) {
			self::$memoMinifiedJsIsStale = true;
			return true;
		}

		// Single-file sources covered by the build
		$sources = array();

		if (is_file($dirAssets.'/main.js')) {
			$sources[] = $dirAssets.'/main.js';
		}

		if (is_file($dirAssets.'/kenedo/kenedo.js')) {
			$sources[] = $dirAssets.'/kenedo/kenedo.js';
		}

		// Directory sources covered by the build (recursive)
		foreach (array($dirAssets.'/javascript', $dirAssets.'/debug') as $dir) {

			if (is_dir($dir) == false) {
				continue;
			}

			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

			foreach ($iterator as $file) {
				/** @var SplFileInfo $file */
				if ($file->isFile() && substr($file->getFilename(), -3) == '.js' && substr($file->getFilename(), -7) != '.min.js') {
					$sources[] = $file->getPathname();
				}
			}

		}

		foreach ($sources as $source) {

			// Mirror the build script's exclusions (vendored code ships its own builds)
			if (strpos($source, '/external/') !== false || strpos($source, '/vendor/') !== false) {
				continue;
			}

			$minFile = substr($source, 0, -3).'.min.js';

			if (is_file($minFile) == false || filemtime($source) > filemtime($minFile)) {
				self::$memoMinifiedJsIsStale = true;
				return true;
			}

		}

		self::$memoMinifiedJsIsStale = false;
		return false;

	}

	/**
	 * This adds an inline script tag to the HTML's body that adds the requireJS loading script tag to the HTML's head.
	 * It puts some configuration in JSON form to the requireJS script tag which will later be available in module
	 * configbox/server through object var config.
	 *
	 * By design that method gets called in the KenedoView's renderView method (Through KenedoView::addAssets).
	 *
	 * Roadmap: We want to make it possible to add requireJS configuration settings and appConfig data through PHP
	 * methods to make more things possible.
	 *
	 * SUPER IMPORTANT: mind that we create our own requireJS context (CB), so use cbrequire (and not require)
	 * everywhere, otherwise you won't get the defined paths etc.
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
	 * Looks in the vendored TinyMCE first, then, on Joomla, in Joomla's own TinyMCE (the same major
	 * version, with the packs of every installed language).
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

		if (KenedoPlatform::getName() === 'joomla' && defined('JPATH_ROOT')) {
			foreach ($candidates as $code) {
				if (is_file(JPATH_ROOT.'/media/vendor/tinymce/langs/'.$code.'.js')) {
					return array('code' => $code, 'url' => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/media/vendor/tinymce/langs/'.$code.'.js');
				}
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
	 * @param bool $pageHasLoaded The script runs on a page that has finished loading: it must not wait for the
	 *                            load event (setting add_requirejs_onload), which is over
	 */
	static function getAmdLoaderJs($pageHasLoaded = false) {

		// Prepare a value that we later use as GET parameter value for cache busting
		$cacheVar = self::getCacheBusterValue();

		$useCacheBuster = (bool) CbSettings::getInstance()->get('use_assets_cache_buster');
		$useMinifiedCss = (bool) CbSettings::getInstance()->get('use_minified_css');
		$useMinifiedJs  = (bool) CbSettings::getInstance()->get('use_minified_js');

		// .min files are build artifacts: generated by build/minify-*.sh at packaging time, absent in
		// dev checkouts (they are gitignored, precisely so they can never cause merge conflicts again).
		// CSS degrades per file (KenedoView only swaps to .min.css when the file is fresh), but JS does
		// not: main.js appends .min to EVERY AMD path, so one missing .min.js is a 404 and a broken
		// page. Serve sources regardless of the setting unless a complete, FRESH min build is present -
		// see minifiedJsBuildIsStale() for what a stale build did to the WordPress dev site.
		if ($useMinifiedJs && self::minifiedJsBuildIsStale()) {
			$useMinifiedJs = false;
		}

		// The same for the stylesheets scripts load themselves (the server side decides per file)
		if ($useMinifiedCss && self::minifiedCssBuildIsComplete() == false) {
			$useMinifiedCss = false;
		}

		$queryStringPart = ($useCacheBuster) ? '?version=' . $cacheVar : '';

		// Prepare the URLs to requirejs and our main.js file
		if ($useMinifiedJs) {
			$urlRequireJs = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/requirejs-2.3.6/require.min.js';
			$urlMainJs = KenedoPlatform::p()->getUrlAssets().'/main.min.js'.$queryStringPart;
		}
		else {
			$urlRequireJs = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/requirejs-2.3.6/require.js';
			$urlMainJs = KenedoPlatform::p()->getUrlAssets().'/main.js'.$queryStringPart;
		}

		$requireCustomJs = file_exists(KenedoPlatform::p()->getDirCustomizationAssets().'/javascript/custom.js');
		$requireCustomQuestionJs = file_exists(KenedoPlatform::p()->getDirCustomizationAssets().'/javascript/custom_questions.js');

		// We put a whole lot of settings as JSON string in a data attribute of the requireJS script tag
		// It will be read and stored in the main.js file and ready to use via the configbox JS module (configbox.config)
		$appConfig = array(
			'platformName'      => KenedoPlatform::getName(),
			'urlSystemAssets'   => KenedoPlatform::p()->getUrlAssets(),
			'urlCustomAssets'   => KenedoPlatform::p()->getUrlCustomizationAssets(),
			'urlBase'           => KenedoPlatform::p()->getUrlBase(),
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
			// first request then gets the session's token from its 403 and is sent once more.
			'formToken'					=> self::pageIsSharedByCache() ? '' : ConfigboxFormTokenHelper::getToken(),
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

		// Prepare JS that will add our requireJS script tag to the HTML docs head (including our settings JS)
		$js = "
		(function (urlRequireJs, urlMainJs, appConfig, addOnload) {
			
			let fn = function() {
				
				// In case requireJS is already loaded by another, then just add our own main.js file
				if (typeof(require) !== 'undefined') {
					var mainScript = document.createElement('script');
					mainScript.id = 'cb-main-file-tag';
					mainScript.async = 1;
					mainScript.src = urlMainJs;
					mainScript.dataset.appConfig = appConfig;
					document.getElementsByTagName('head')[0].appendChild(mainScript);
				}
				else {
					var requireJsScript = document.createElement('script');
					requireJsScript.id = 'cb-require-tag';
					requireJsScript.async = 1;
					requireJsScript.src = urlRequireJs;
					requireJsScript.dataset.main = urlMainJs;
					requireJsScript.dataset.appConfig = appConfig;
					document.getElementsByTagName('head')[0].appendChild(requireJsScript);
				}
				
			}
			
			// See setting add_requirejs_onload. Load either immediately or onload (avoiding anon mod mismatch problems)
			if (addOnload == true) {
				window.addEventListener('load', fn);
			}
			else {
				fn();
			}
							
		})('".$urlRequireJs."', '".$urlMainJs."', '".json_encode($appConfig)."', ".json_encode($addOnload).");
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