<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxLegalPdf - the store's legal texts as PDFs for the order confirmation (the customer's durable copy of them):
 *
 *   terms           Terms-and-conditions.pdf     the terms and conditions        every order
 *   withdrawal      Withdrawal-policy.pdf        the withdrawal policy           a consumer's order only
 *   withdrawalform  Model-withdrawal-form.pdf    the model withdrawal form       a consumer's order only
 *                   (ConfigboxWithdrawal::isConsumerOrder(); the file names are texts, LEGAL_PDF_FILE_*)
 *
 * Each PDF holds the exact versions the customer accepted (ConfigboxLegalAcceptance::getAcceptedVersions()); an order
 * without them (from before versions were kept) gets the texts as they stand. A text the store did not write is left
 * out, and a PDF with nothing in it is not made. The privacy policy is not attached: it is not a term of the contract,
 * and where it is the site's own page CBX does not keep it.
 *
 * The PDFs are the view legaltextpdf (templates default and section, styles of the pdfdocument view) - override them in
 * the customization folder. Event:
 *   onConfigboxLegalPdfs (&$documents, $order)   add, change or drop documents before they are made; each:
 *                                                fileName (without .pdf), title, sections (key, title, html, date)
 */
class ConfigboxLegalPdf {

	/**
	 * What the order's confirmation attaches.
	 *
	 * @param object $order A #__cbx_order row
	 * @return array[] key => fileName, title, sections (each key, title, html, date)
	 */
	public static function getDocuments($order) {

		$labels = ConfigboxLegalTextVersions::getTextLabels();
		$contents = self::getContents($order);
		$isConsumer = ConfigboxWithdrawal::isConsumerOrder($order);

		$section = function($key) use ($contents, $labels) {
			return isset($contents[$key]) ? array('key' => $key, 'title' => $labels[$key], 'html' => $contents[$key]['html'], 'date' => $contents[$key]['date']) : null;
		};

		$documents = array();

		$documents['terms'] = array(
			'fileName' => KText::_('LEGAL_PDF_FILE_TERMS', 'Terms-and-conditions'),
			'title'    => $labels['terms'],
			'sections' => array_values(array_filter(array($section('terms')))),
		);

		if ($isConsumer) {
			$documents['withdrawal'] = array(
				'fileName' => KText::_('LEGAL_PDF_FILE_WITHDRAWAL', 'Withdrawal-policy'),
				'title'    => $labels['withdrawal'],
				'sections' => array_values(array_filter(array($section('withdrawal')))),
			);
			$documents['withdrawalform'] = array(
				'fileName' => KText::_('LEGAL_PDF_FILE_FORM', 'Model-withdrawal-form'),
				'title'    => $labels['withdrawalform'],
				'sections' => array_values(array_filter(array($section('withdrawalform')))),
			);
		}

		KenedoObserver::triggerEvent('onConfigboxLegalPdfs', array(&$documents, $order));

		return array_filter($documents, function($document) { return !empty($document['sections']); });
	}

	/**
	 * The texts of an order: the versions accepted, else the texts as they stand (in the current language).
	 *
	 * @param object $order
	 * @return array[] key => html, date ('' for a text as it stands)
	 */
	public static function getContents($order) {

		$contents = array();
		$acceptance = ConfigboxLegalAcceptance::getForDocument('order', (int) $order->id);

		foreach (ConfigboxLegalAcceptance::getAcceptedVersions($acceptance) as $key => $version) {
			if (trim(strip_tags((string) $version->content)) !== '') {
				$contents[$key] = array('html' => (string) $version->content, 'date' => KenedoTimeHelper::getFormatted($version->created_at, ''));
			}
		}

		$current = ConfigboxLegalAcceptance::getTexts();
		foreach (array('terms', 'withdrawal') as $key) {
			if (!isset($contents[$key]) && isset($current[$key])) {
				$contents[$key] = array('html' => $current[$key], 'date' => '');
			}
		}
		if (!isset($contents['withdrawalform'])) {
			$contents['withdrawalform'] = array('html' => isset($current['withdrawalform']) ? $current['withdrawalform'] : ConfigboxLegalTextVersions::getStatutoryFormHtml(), 'date' => '');
		}

		return $contents;
	}

	/**
	 * @param array $document One of getDocuments()
	 * @return string The PDF
	 */
	public static function render(array $document) {
		/** @var ConfigboxViewLegaltextpdf $view */
		$view = KenedoView::getView('ConfigboxViewLegaltextpdf');
		$view->setDocument($document);
		$view->prepareTemplateVars();
		return ConfigboxDomPdfHelper::render($view->getViewOutput('default'), $view)->output();
	}

	/**
	 * Writes the order's PDFs into a folder.
	 *
	 * @param object $order
	 * @param string $dir An existing, writable folder of its own
	 * @return string[] The files' paths
	 */
	public static function writeFiles($order, $dir) {

		$paths = array();

		foreach (self::getDocuments($order) as $key => $document) {
			try {
				$name = self::safeFileName((string) $document['fileName'], (string) $key);
				$path = $dir.'/'.$name.'.pdf';
				file_put_contents($path, self::render($document));
				$paths[] = $path;
			}
			catch (Throwable $e) {
				KLog::log('The PDF "'.$key.'" of the legal texts for order '.(int) $order->id.' could not be made: '.$e->getMessage(), 'error');
			}
		}

		return $paths;
	}

	/**
	 * @param string $name
	 * @param string $fallback
	 * @return string A file name without path characters
	 */
	public static function safeFileName($name, $fallback) {
		$name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', $name), '-. ');
		return ($name !== '') ? $name : $fallback;
	}

}
