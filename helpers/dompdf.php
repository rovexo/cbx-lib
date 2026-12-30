<?php
/**
 * Making PDFs with dompdf - quotations, manufacturing slips, invoices, production sheets, the
 * Commerce 2 documents and the PDF attachments of notifications.
 *
 * SECURITY. The HTML these PDFs are made from carries what customers typed (text answers, address
 * fields, the comment of a quotation request), so dompdf runs no code and fetches nothing:
 *
 * - PHP and JavaScript are off. The page decoration (header, footer, fold lines, page numbers) is
 *   drawn by PHP code through a page callback - see
 *   addPageDecoration() and the views' `header_footer` templates.
 * - Every `<script>` element is taken out of the HTML before dompdf sees it (stripScripts()), so no
 *   script reaches dompdf whatever its options say.
 * - Local files are readable from the component's and the data folders only (the chroot).
 * - Remote access is off: dompdf fetches nothing over the network. Pictures the HTML names by the
 *   site's own address (order lines show their picture by URL) are switched to the file on disk
 *   before rendering (localizeUrls()); a picture on another server is not drawn.
 *
 * THE LIBRARY. dompdf 3.1.6 (LGPL-2.1; php-font-lib LGPL-2.1+, php-svg-lib LGPL-3.0+, html5 and
 * php-css-parser MIT), the release package as published, vendored unchanged in
 * external/dompdf-<version>. To upgrade: unpack the release zip there, change DOMPDF_DIR, render the
 * documents. Fonts: the 14 PDF core fonts and DejaVu ship with it; the font metrics cache is written
 * to data/store/private/dompdf.
 *
 * @see docs/technical/com_configbox_pdf_documents.md
 */
class ConfigboxDomPdfHelper {

	/** The vendored library, under external/ */
	const DOMPDF_DIR = 'dompdf-3.1.6';

	static $initialized = false;

	/**
	 * The store documents' resolution: how many CSS pixels make an inch, and the size an image without
	 * a width is drawn at. The documents' own CSS is in pt/mm, so this does not move their layout.
	 * Pictures are embedded with all their pixels either way; their sharpness is pixels per drawn inch.
	 */
	const DPI = 150;

	/**
	 * The resolution dompdf used before - for HTML written in px for it, such as a store's own
	 * notification attachment templates (their layout must not shrink).
	 */
	const DPI_LEGACY = 96;

	static function getLocation() {
		return KenedoPlatform::p()->getComponentDir('com_configbox').'/external/'.self::DOMPDF_DIR;
	}

	static function init() {
		die('This method is no longer in use. Use ConfigboxDomPdfHelper::getDomPdfObject instead.');
	}

	/**
	 * A configured dompdf object. Prefer render(), which also strips scripts and adds the page
	 * decoration; use this directly only for something render() does not cover, and then pass the
	 * HTML through stripScripts() yourself.
	 *
	 * @param int $dpi How many CSS pixels make an inch (see DPI)
	 * @return Dompdf\Dompdf $domPdf
	 */
	static function getDomPdfObject($dpi = self::DPI, $pdfA = false) {

		require_once(self::getLocation().'/autoload.inc.php');

		$context = stream_context_create([
			'ssl' => [
				'verify_peer' => FALSE,
				'verify_peer_name' => FALSE,
				'allow_self_signed'=> TRUE
			]
		]);

		$customFontDir = KenedoPlatform::p()->getDirDataStore().'/private/dompdf';

		if (!is_dir($customFontDir)) {
			mkdir($customFontDir, 0777, true);
		}

		$options = new Dompdf\Options();
		$options->setTempDir(KenedoPlatform::p()->getTmpPath());
		$options->setLogOutputFile(KenedoPlatform::p()->getLogPath().'/configbox/dompdf.log');
		$options->setDefaultPaperSize('a4');
		$options->setDefaultPaperOrientation('portrait');
		$options->setFontCache($customFontDir);
		$options->setFontDir($customFontDir);
		$options->setIsRemoteEnabled(false);
		$options->setIsPhpEnabled(false);
		$options->setIsJavascriptEnabled(false);
		$options->setChroot(self::getChrootFolders());
		$options->setDpi($dpi);
		// PDF/A (renderPdfA()): every font embedded, sRGB output intent, XMP metadata
		$options->setIsPdfAEnabled((bool) $pdfA);

		// The options go into the constructor: dompdf reads the paper size there and nowhere else, so
		// options handed over later through setOptions() left every document on US Letter.
		$domPdf = new Dompdf\Dompdf($options);
		$domPdf->setHttpContext($context);
		$domPdf->setPaper('A4', 'portrait');

		return $domPdf;

	}

	/**
	 * Makes the PDF: strips the scripts out of the HTML, renders it and, given a view, draws that
	 * view's page decoration (its `header_footer` template) on every page. Call output() or stream()
	 * on what comes back.
	 *
	 * @param string $html The document
	 * @param KenedoView|null $decorationView The view whose `header_footer` template decorates the pages
	 * @param int $dpi How many CSS pixels make an inch (DPI; DPI_LEGACY for HTML sized in px for 96)
	 * @return Dompdf\Dompdf
	 */
	static function render($html, $decorationView = null, $dpi = self::DPI) {

		$domPdf = self::getDomPdfObject($dpi);
		$domPdf->loadHtml(self::localizeUrls(self::stripScripts($html)), 'UTF-8');
		$domPdf->render();

		if ($decorationView !== null) {
			self::addPageDecoration($domPdf, $decorationView);
		}

		return $domPdf;

	}

	/**
	 * A finished PDF as a string, for a response or an attachment.
	 *
	 * @param string $html
	 * @param KenedoView|null $decorationView See render()
	 * @return string
	 */
	static function getPdf($html, $decorationView = null) {
		return (string) self::render($html, $decorationView)->output();
	}

	/**
	 * Makes a PDF/A-3 (level B) with files attached to it - the e-invoice in the invoice PDF (ZUGFeRD / Factur-X,
	 * ConfigboxEInvoice). Like render(), with the page decoration; answers the PDF's bytes.
	 *
	 * @param string $html
	 * @param KenedoView|null $decorationView
	 * @param array[] $attachments each: content (string), name (file name in the PDF), description, mime,
	 *                             relationship (AFRelationship: Alternative, Data, Source ...)
	 * @param string $xmpRdf RDF descriptions added to the XMP metadata (the Factur-X extension schema)
	 * @param string $title The document's title (XMP dc:title and the PDF's info)
	 * @return string
	 */
	static function renderPdfA($html, $decorationView, array $attachments, $xmpRdf = '', $title = '') {

		$domPdf = self::getDomPdfObject(self::DPI, true);
		$domPdf->loadHtml(self::localizeUrls(self::stripScripts($html)), 'UTF-8');
		$domPdf->render();

		if ($decorationView !== null) {
			self::addPageDecoration($domPdf, $decorationView);
		}

		/** @var Dompdf\Adapter\CPDF $canvas */
		$canvas = $domPdf->getCanvas();
		$cpdf = $canvas->get_cpdf();
		if ($title !== '') {
			$cpdf->addInfo('Title', $title);
		}

		$files = array();
		try {
			foreach ($attachments as $attachment) {
				// The writer reads the attachment from a file while it writes the PDF
				$file = tempnam(sys_get_temp_dir(), 'cbx-attach-');
				if ($file === false || file_put_contents($file, (string) $attachment['content']) === false) {
					throw new KenedoSystemException('Could not write a temporary file for the PDF attachment "'.$attachment['name'].'".');
				}
				$files[] = $file;
				$cpdf->addEmbeddedFile($file, (string) $attachment['name'], (string) $attachment['description'], (string) $attachment['mime'],
					array($cpdf->catalogId => (string) $attachment['relationship']));
			}
			if ($xmpRdf !== '') {
				$cpdf->setAdditionalXmpRdf($xmpRdf);
			}
			return $domPdf->output();
		}
		finally {
			foreach ($files as $file) {
				if (is_file($file)) {
					unlink($file);
				}
			}
		}
	}

	/**
	 * Points the src/href attributes and CSS url() values that name a file of this site by its
	 * address (the data folders, the component's assets, the customization's assets) at the file on
	 * disk instead - dompdf reads local files only (remote access is off). Anything else stays as it
	 * is; what is not a readable file inside the chroot is simply not drawn.
	 *
	 * @param string $html
	 * @return string
	 */
	static function localizeUrls($html) {

		$platform = KenedoPlatform::p();
		$map = array();

		foreach (array(
			array($platform->getUrlDataStore(), $platform->getDirDataStore()),
			array($platform->getUrlDataCustomer(), $platform->getDirDataCustomer()),
			array($platform->getUrlCustomizationAssets(), $platform->getDirCustomizationAssets()),
			array($platform->getUrlAssets(), $platform->getDirAssets()),
		) as $pair) {
			$url = rtrim((string) $pair[0], '/');
			$dir = rtrim((string) $pair[1], '/');
			if ($url === '' || $dir === '') {
				continue;
			}
			$map[$url] = $dir;
			// The same folder named without scheme and host (root-relative), and by the other scheme.
			$path = preg_replace('#^https?://[^/]+#i', '', $url);
			if ($path !== '' && $path !== $url) {
				$map[$path] = $dir;
				$map[preg_match('#^https://#i', $url) ? 'http://'.substr($url, 8) : 'https://'.substr($url, 7)] = $dir;
			}
		}

		// Longest first, so a folder inside another one wins.
		uksort($map, function($a, $b) {
			return strlen($b) - strlen($a);
		});

		$toFile = function($url) use ($map) {
			$decoded = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
			$plain = preg_replace('#[?\#].*$#', '', $decoded);
			foreach ($map as $prefix => $dir) {
				if (strpos($plain, $prefix.'/') === 0) {
					$file = $dir.rawurldecode(substr($plain, strlen($prefix)));
					return is_file($file) ? hsc($file) : $url;
				}
			}
			return $url;
		};

		$html = preg_replace_callback('#(\s(?:src|href)\s*=\s*)(["\'])(.*?)\2#is', function($match) use ($toFile) {
			return $match[1].$match[2].$toFile($match[3]).$match[2];
		}, (string) $html);

		return preg_replace_callback('#url\(\s*(["\']?)([^"\')]*?)\1\s*\)#i', function($match) use ($toFile) {
			return 'url('.$match[1].$toFile($match[2]).$match[1].')';
		}, $html);
	}

	/**
	 * Takes every `<script>` element out of the HTML (and neutralises an unclosed opening tag). No
	 * PDF template uses one, and with PHP and JavaScript off dompdf would not run one anyway:
	 * this is the second line, should an option or a template ever change.
	 *
	 * @param string $html
	 * @return string
	 */
	static function stripScripts($html) {

		$html = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', (string) $html);

		return preg_replace('#<(/?)script\b#i', '&lt;$1script', $html);

	}

	/**
	 * Draws the view's `header_footer` template on every page, after the document is rendered (dompdf
	 * calls back when it writes the PDF). The template is PHP drawing code - it gets the view as
	 * `$this` and `$this->pdfPage` with the canvas, the font metrics, the page number and the page
	 * count (see ConfigboxPdfPage). Whatever it prints is discarded.
	 *
	 * A template override of `header_footer` applies, as for any template.
	 *
	 * @param Dompdf\Dompdf $domPdf A rendered dompdf object
	 * @param KenedoView $view
	 * @param string $template
	 */
	static function addPageDecoration($domPdf, $view, $template = 'header_footer') {

		$domPdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($view, $template) {

			$view->pdfPage = new ConfigboxPdfPage($canvas, $fontMetrics, (int) $pageNumber, (int) $pageCount);

			ob_start();
			try {
				$view->renderView($template);
			}
			finally {
				ob_end_clean();
				$view->pdfPage = null;
			}

		});

	}

	/**
	 * The folders dompdf may read local files from: the component (stylesheets, fonts, images it
	 * ships) and the data folders (logo, pictures, the customization's stylesheet). Real paths,
	 * because dompdf compares real paths and the data folders are often links.
	 *
	 * @return string[]
	 */
	static function getChrootFolders() {

		$platform = KenedoPlatform::p();

		$folders = array(
			$platform->getComponentDir('com_configbox'),
			$platform->getDirAssets(),
			$platform->getDirCustomization(),
			$platform->getDirCustomizationAssets(),
			$platform->getDirDataCustomer(),
			$platform->getDirDataStore(),
		);

		$real = array();
		foreach ($folders as $folder) {
			$path = realpath((string) $folder);
			if ($path !== false) {
				$real[] = $path;
			}
		}

		return array_values(array_unique($real));

	}

}
