<?php
defined('CB_VALID_ENTRY') or die();

class ObserverNotifications {

	protected $originalLanguageTag;
	protected $doNotSend;
	protected $lastStatusChange;

	function onConfigBoxSetStatus($orderId, $status) {

		// Measure to bypass notification if a status update was triggered without actually changing the status
		if (isset($this->lastStatusChange[$orderId]) && $this->lastStatusChange[$orderId] == $status) {
			KLog::log('Status setting without status change detected, notification was skipped.', 'debug');
			return true;
		}
		$this->lastStatusChange[$orderId] = $status;

		// Input validation
		if ((int)$orderId === 0) {
			KLog::log('Set status was called without providing an order id. Order ID passed was: '.var_export($orderId,true),'error');
			return false;
		}

		// Get the order record for the order ID
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		// Read anew: one loaded earlier in this request has the status before
		$orderModel->unsetOrderRecord($orderId);
		$orderRecord = $orderModel->getOrderRecord($orderId);

		// Check if orderRecord actually exists
		if (!$orderRecord) {
			KLog::log('Set status was called for a non existent order record. Order ID passed was: '.var_export($orderId,true).', getOrderRecord response was '.var_export($orderRecord,true),'error');
			return false;
		}

		// The mail is about the new status. ObserverOrders, which writes it, runs after this observer (they run in
		// the order of their file names), so the record read here still has the old one - and what the customer may
		// see (prices once a quotation is sent) follows the status. A copy: the model keeps the record it read for the
		// observers after this one.
		$orderRecord = clone $orderRecord;
		$orderRecord->status = (int) $status;

		// Get the appropriate notifications directly from DB for easier handling and better performance
		$db = KenedoPlatform::getDb();
		$query = 'SELECT * FROM `#__configbox_notifications` WHERE `statuscode` = '.(int)$status;
		$db->setQuery($query);
		$notifications = $db->loadObjectList();

		// Skip further processing if no notifications exist
		if (!$notifications) {
			return true;
		}

		// Get the store information
		$shopData 	= ConfigboxStoreHelper::getStoreRecord($orderRecord->store_id);

		// Remember original language tag for later (to reset the language in case it has changed)
		$this->originalLanguageTag = KText::getLanguageTag();

		// Set up the recipient data
		$notificationRecipients = array(
			'customer'=> array(
				'recipientType'		=> 'customer',
				'languageTag'		=> $orderRecord->orderAddress->language_tag,
				'toEmail'			=> $orderRecord->orderAddress->billing_email,
				'fromName'			=> $shopData->shopname,
				'fromEmail'			=> $shopData->shopemailsales,
				'keySubject'		=> 'subject',
				'keyBody'			=> 'body',
				'quotationEmail'	=> $orderRecord->groupData->quotation_email,
				// Times in the mail are the customer's, not those of whoever changed the status
				'timeZone'			=> ConfigboxTimeZoneHelper::getCustomerZoneName((int) $orderRecord->user_id),
			),
			'manager'=> array(
				'recipientType'		=> 'manager',
				'languageTag'		=> CbSettings::getInstance()->get('language_tag'),
				'toEmail'			=> $shopData->shopemailsales,
				'fromName'			=> $shopData->shopname,
				'fromEmail'			=> $shopData->shopemailsales,
				'keySubject'		=> 'subjectmanager',
				'keyBody'			=> 'bodymanager',
				'quotationEmail'	=> 1,
				'timeZone'			=> ConfigboxTimeZoneHelper::getStoreZoneName(),
			),
		);

		$notificationModel 	= KenedoModel::getModel('ConfigboxModelNotifications');

		$numberErrors = 0;

		// The reader's zone of this request, put back after the mails (each mail is in its recipient's zone)
		$originalTimeZone = KenedoTimeHelper::getOutputTimeZoneName();

		foreach ($notifications as $notification) {

			$notificationData = $notificationModel->getRecord($notification->id);

			foreach ($notificationRecipients as $recipientData) {

				// Skip customer if notification is set not to send or quotation email is deactivated for the customer's customer group
				if ($recipientData['recipientType'] == 'customer' && ($notificationData->send_customer == 0 || ($recipientData['quotationEmail'] == 0 && $status == 14) )) {
					continue;
				}

				// Skip manager if notification is set to
				if ($recipientData['recipientType'] == 'manager' && $notificationData->send_manager == 0) {
					continue;
				}

				// Every time in the mail - templates, snippets, PDFs, placeholders - in the recipient's zone
				KenedoTimeHelper::setOutputTimeZoneName($recipientData['timeZone']);

				// Change language and reload data if recipient language differs from current language
				if ($recipientData['languageTag'] != KText::getLanguageTag()) {

					KText::setLanguage($recipientData['languageTag']);

					$notificationModel->forgetRecords();
					$notificationData = $notificationModel->getRecord($notification->id);

					ConfigboxStoreHelper::forgetStoreRecords();
					$shopData = ConfigboxStoreHelper::getStoreRecord();

					$orderModel->unsetOrderRecord($orderId);
					$orderRecord = $orderModel->getOrderRecord($orderId);
					$orderRecord = clone $orderRecord; // see above
					$orderRecord->status = (int) $status;

				}

				// Prepare the email data
				$email = new stdClass();
				$email->toEmail		= $recipientData['toEmail'];
				$email->fromEmail	= $recipientData['fromEmail'];
				$email->fromName	= $recipientData['fromName'];
				$email->subject		= $notificationData->{$recipientData['keySubject']};
				$email->body 		= $notificationData->{$recipientData['keyBody']};
				$email->attachments	= array();
				$email->cc			= NULL;
				$email->bcc			= NULL;

				// Process the email
				$this->processNotificationTemplates(	$email, $shopData, $orderRecord, $recipientData, $status);
				$this->processNotificationSnippets(		$email, $shopData, $orderRecord, $recipientData, $status);
				$this->processNotificationAttachments(	$email, $shopData, $orderRecord, $recipientData, $status);
				$this->attachMaterialsList(				$email, $orderRecord, $recipientData, $status);
				$this->processNotificationPlaceholders(	$email, $shopData, $orderRecord, $recipientData, $status);
				$this->processRelativeUrls($email);

				// Validate the email data
				$validationResponse = $this->validateEmailData($email);

				// Log errors if email is not valid
				if ($validationResponse !== true) {
					KLog::log('Email data was not valid. Error messages follow. Recipient data was '.var_export($recipientData,true).'. Notification data was '.var_export($notificationData,true).'. Email data was '.var_export($email,true),'error');
					foreach ($validationResponse as $errorMsg) {
						KLog::log($errorMsg,'error');
					}
					KLog::log('End of notification email error messages.','error');
					$numberErrors++;
				}
				// Dispatch otherwise
				else {

					if (!isset($email->doNotWrap) || $email->doNotWrap == false) {
						$emailView = KenedoView::getView('ConfigboxViewEmailtemplate');
						$emailView->prepareTemplateVars();
						$emailView->emailContent = $email->body;
						$email->body = $emailView->getViewOutput('default');
					}

					if (!isset($email->doNotNormalize) || $email->doNotNormalize == false) {
						// Normalize HTML
						$this->normalizeEmailBodyHtml($email);
					}

					$profilerKeyword = 'email_dispatch_'.rand(0,1000);

					KLog::start($profilerKeyword);

					// Dispatch the email
					$dispatchResponse = KenedoPlatform::p()->sendEmail($email->fromEmail, $email->fromName, $email->toEmail, $email->subject, $email->body, true, $email->cc, $email->bcc, $email->attachments);

					$time = KLog::stop($profilerKeyword);

					// Log if dispatch did not work
					//TODO: Clean and future-proof way to log the actual dispatch error
					if ($dispatchResponse !== true) {

						// Increment error count
						$numberErrors++;

						// Log error message to errors
						KLog::log('Notification email could not be sent. Recipient data was '.var_export($recipientData,true).'. Notification data was '.var_export($notificationData,true).'. Email data was '.var_export($email,true),'error');

						// Log error message to debug as well
						KLog::log('Notification email could not be sent. Recipient data was '.var_export($recipientData,true).'. Notification data was '.var_export($notificationData,true).'. Email data was '.var_export($email,true),'debug');
					}
					else {
						// Log message in debug mode
						KLog::log('Notification email was sent. Email dispatch took '.$time.'ms. Recipient data was '.var_export($recipientData,true).'. Notification data was '.var_export($notificationData,true).'. Email data was '.var_export($email,true),'debug');
					}
				}

			}

		}

		// Restore the language (method checks by itself whether it is necessary)
		$this->restoreOriginalLanguage();

		KenedoTimeHelper::setOutputTimeZoneName($originalTimeZone);

		// Send response
		if ($numberErrors == 0) {
			return true;
		}
		else {
			//TODO: Find a way to take care of all common issues about bad data entered at notification data, then be strict with the return value.
			return true;
		}

	}

	/**
	 * Checks if email data contains all necessary data
	 *
	 * @param StdClass $email The email object holding all email dispatch data
	 * @return array|boolean true if valid, array of strings containing error messages if invalid (not KTexted)
	 */
	protected function validateEmailData($email) {

		$errors = array();

		if (empty($email->toEmail)) {
			$errors[] = 'No email recipient was specified';
		}
		if (empty($email->subject)) {
			$errors[] = 'No email subject was specified';
		}
		if (empty($email->body)) {
			$errors[] = 'No email body (means message text) was specified';
		}

		if (count($errors)) {
			return $errors;
		}
		else {
			return true;
		}
	}

	/**
	 * Makes sure email body is wrapped in html/body structure
	 *
	 * @param StdClass $email The email object holding all email dispatch data - referenced
	 */
	protected function normalizeEmailBodyHtml($email) {
		// <html lang="..."> and <body style="..."> count too - the frame writes them that way.
		if (!preg_match('#<html[\s>]#i', $email->body) && !preg_match('#<body[\s>]#i', $email->body)) {
			$email->body = '<html><body>'.$email->body.'</body></html>';
		}
	}


	/**
	 * Checks if there is a file template for the notification (depends on status and recipient type) and replaces the email body if found and not empty
	 *
	 * @param stdClass $email The email object holding all email dispatch data - referenced
	 * @param ConfigboxShopData $shopData store information object (see ConfigboxModelShopData::getRecord())
	 * @param ConfigboxOrderData $orderRecord Order record
	 * @param array $recipientData Array with data holding information about the recipient (see onConfigBoxSetData)
	 * @param int $status the numeric order status
	 * @return boolean true if a file template is used, false if not
	 * @see ObserverNotifications::onConfigBoxSetData
	 */
	protected function processNotificationTemplates($email, $shopData, $orderRecord, $recipientData, $status) {

		// Make paths for override and regular template
		$fileHtml = $recipientData['recipientType'].'_'. $status.'.html.php';

		$regularPath = __DIR__.'/notifications/templates';

		$customFolder = KenedoPlatform::p()->getDirCustomization() .'/notification_templates';

		if (file_exists($customFolder.'/'.$fileHtml)) {
			ob_start();
			include($customFolder.'/'.$fileHtml);
			$content = ob_get_clean();
			if (trim($content)) {
				$email->body = $content;
				return true;
			}
		}
		elseif (file_exists($regularPath.'/'.$fileHtml)) {
			ob_start();
			include($regularPath.'/'.$fileHtml);
			$content = ob_get_clean();
			if (trim($content)) {
				$email->body = $content;
				return true;
			}
		}

		return false;

	}

	/**
	 * Scans the email body for notification element placeholders, loads and inserts them in the email
	 *
	 * @param stdClass $email The email object holding all email dispatch data - referenced
	 * @param ConfigboxShopData $shopData store information object (see ConfigboxModelShopData::getRecord())
	 * @param ConfigboxOrderData $orderRecord Order record
	 * @param array $recipientData Array with data holding information about the recipient (see onConfigBoxSetData)
	 * @param int $status status of order record
	 */
	protected function processNotificationSnippets(&$email, $shopData, $orderRecord, $recipientData, $status) {

		$customBaseFolder = KenedoPlatform::p()->getDirCustomization().'/notification_snippets';

		// Deal with notification elements
		// Element names only: a greedy match ran on to the last brace of the line and swallowed any
		// placeholder after the element ("{element_order_overview}</p><p>{shopname}").
		preg_match_all("/\{element_([A-Za-z0-9_\-]+)\}/", $email->body, $matches);
		if (isset($matches[1])) {
			foreach ($matches[1] as $elementTemplate) {

				// Security measures to prevent unwanted file inclusion attempts
				$elementTemplate = str_replace('..','',$elementTemplate);
				$elementTemplate = str_replace('/','',$elementTemplate);
				$elementTemplate = str_replace("\\",'',$elementTemplate);

				// Make paths for override and regular template
				$fileName = $elementTemplate.'.html.php';

				// Prepare the file paths for regular and custom template
				$regularPath = __DIR__.'/notifications/elements/'.$fileName;

				$customPath = $customBaseFolder.'/'.$fileName;

				// Set up output buffering to get template output in a variable
				ob_start();

				if (file_exists($customPath)) {
					include($customPath);
				}
				elseif (file_exists($regularPath)) {
					include($regularPath);
				}
				else {
					echo 'Element "'.$elementTemplate.'" not found.';
				}

				$elementMarkup = ob_get_clean();

				$email->body = str_replace('{element_'.$elementTemplate.'}', $elementMarkup, $email->body);

			}
		}

	}

	/**
	 * Attaches the order's frozen materials list to the SHOP MANAGER's notification of the status
	 * the settings name - the purchasing list, every line per position, and the cut list, as CSV.
	 *
	 * The most practical delivery route there is for a shop with no ERP integration: production
	 * gets the parts list in the mail that tells it about the order. Never to the customer; the
	 * materials list is internal. And never on a status that is not the configured one - the freeze
	 * happens before the customer has finished checking out, so "order placed" is the earliest that
	 * makes sense, and a shop that wants it on "paid" picks that.
	 *
	 * @param stdClass $email
	 * @param ConfigboxOrderData $orderRecord
	 * @param array $recipientData
	 * @param int $status
	 * @return void
	 */
	protected function attachMaterialsList($email, $orderRecord, $recipientData, $status) {

		if ($recipientData['recipientType'] !== 'manager') {
			return;
		}

		$wantedStatus = (int) CbSettings::getInstance()->get('bom_email_status', 0);

		if (!$wantedStatus || (int) $status !== $wantedStatus || !ConfigboxBomHelper::isAvailable()) {
			return;
		}

		try {

			$frozen = ConfigboxBomHelper::getFrozenMaterialsOfOrder($orderRecord->id);

			if (!$frozen['hasLines']) {
				return;
			}

			$dir = KenedoPlatform::p()->getTmpPath();
			$stem = $dir.'/materials-'.intval($orderRecord->id);

			$files = array(
				$stem.'-purchasing.csv' => ConfigboxBomHelper::getFrozenMaterialsCsv($orderRecord->id, 'purchasing'),
				$stem.'-lines.csv'      => ConfigboxBomHelper::getFrozenMaterialsCsv($orderRecord->id, 'lines'),
			);

			if (count($frozen['cutList'])) {
				$files[$stem.'-cut-list.csv'] = ConfigboxBomHelper::getFrozenMaterialsCsv($orderRecord->id, 'cut');
			}

			foreach ($files as $path => $content) {
				if (file_put_contents($path, $content) !== false) {
					$email->attachments[] = $path;
				}
			}

		}
		catch (Throwable $e) {
			// The order mail goes out regardless; a missing attachment is a log line, not a lost mail.
			KLog::log('Materials: could not attach the materials list to the manager notification of order '.intval($orderRecord->id).': '.$e->getMessage(), ConfigboxBomHelper::LOG_CHANNEL);
		}

	}

	/**
	 * Adds attachments to the email by scanning notification attachment files
	 *
	 * @param stdClass $email The email object holding all email dispatch data
	 * @param ConfigboxShopData $shopData store information object (see ConfigboxModelShopData::getRecord())
	 * @param ConfigboxOrderData $orderRecord Order record
	 * @param array $recipientData Array with data holding information about the recipient (see onConfigBoxSetData)
	 * @param int $status status of order record
	 *
	 * @return bool $success
	 */
	protected function processNotificationAttachments($email, $shopData, $orderRecord, $recipientData, $status) {

		$this->doNotSend = false;

		// Make paths for override and regular template
		$filePdfs = array();
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'.pdf.php';
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'_1.pdf.php';
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'_2.pdf.php';
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'_3.pdf.php';
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'_4.pdf.php';
		$filePdfs[] = $recipientData['recipientType'].'_'.$status.'_5.pdf.php';


		// Get the paths to regular and override attachment file
		$regularPath = __DIR__.'/notifications/attachments';

		$customFolder = KenedoPlatform::p()->getDirCustomization().'/notification_attachments';

		foreach ($filePdfs as $filePdf) {

			$this->doNotSend = false;

			// Figure out which template to use
			if (is_file($customFolder.'/'.$filePdf)) {
				$templatePath = $customFolder.'/'.$filePdf;
			}
			elseif (is_file($regularPath.'/'.$filePdf)) {
				$templatePath = $regularPath.'/'.$filePdf;
			}
			else {
				$templatePath = NULL;
			}

			// Load the content
			if ($templatePath) {
				ob_start();
				include($templatePath);
				$content = ob_get_clean();
			}
			else {
				continue;
			}

			// If we got content, store the file and add it to $email->attachments
			if ($content) {

				// The store's own template, written for the resolution dompdf always had - keep its px sizes.
				$domPdf = ConfigboxDomPdfHelper::render($content, null, ConfigboxDomPdfHelper::DPI_LEGACY);

				$baseName = KText::_('NOTIFICATION_ATTACHMENT_'.$status, KText::_('Attachment'));

				$fileName = KenedoPlatform::p()->getTmpPath() .'/'. $baseName.'-'.$orderRecord->id.'-'.$status.'-'.(count($email->attachments) + 1).'.pdf';

				// Write the PDF file
				file_put_contents($fileName,$domPdf->output());

				// Write the HTML file for debugging
				file_put_contents($fileName.'.html',$content);

				// Make a copy if the template has set something
				if (!empty($this->copyPath)) {
					file_put_contents($this->copyPath,$domPdf->output());
					$this->copyPath = '';
				}

				// If $this->doNotSend is set in template, ignore the attachment
				if ($this->doNotSend == false) {
					// Add the file to the attachments array for inclusion in the email
					$email->attachments[] = $fileName;
				}

			}
		}

		return true;
	}

	/**
	 * Replace all placeholders in curly brackets with values from orderRecord, shopData, orderAddress (except notification_snippets)
	 *
	 * @param stdClass $email The email object holding all email dispatch data - referenced
	 * @param ConfigboxShopData $shopData store information object (see ConfigboxModelShopData::getRecord())
	 * @param ConfigboxOrderData $orderRecord Order record
	 * @param array $recipientData Array with data holding information about the recipient (see onConfigBoxSetData)
	 * @param int $status status of order record
	 *
	 * @return bool $success;
	 */
	protected function processNotificationPlaceholders($email, $shopData, $orderRecord, $recipientData, $status) {

		// Set the email keys holding the values to alter
		$emailKeys = array('body','subject');

		// Loop through the keys
		foreach ($emailKeys as $emailKey) {

			// Set a reference to the email object member to alter
			$textToAlter =& $email->$emailKey;

			// The body is HTML and the values are what customers typed (address fields, the comment):
			// they go into the body escaped. The subject is plain text.
			$escape = ($emailKey == 'body') ? 'hsc' : 'strval';

			// Replace order_id and the legacy placeholder cb_order_id right away to save ourselves some trouble
			$textToAlter = str_replace('{order_id}', $orderRecord->id, $textToAlter);
			$textToAlter = str_replace('{cb_order_id}', $orderRecord->id, $textToAlter);
			$textToAlter = str_replace('{comment}', $escape((string)$orderRecord->comment), $textToAlter);

			// Process all orderAddress related placeholders
			if ($orderRecord->orderAddress) {
				// Replace all placeholders with real values
				foreach ($orderRecord->orderAddress as $key=>$value) {
					if (is_string($value)) {

						// Prepend order_ to custom fields so we don't overwrite user custom fields
						if (strpos($key, 'custom_') === 0) {
							$key = 'customer_'.$key;
						}

						$textToAlter = str_replace('{'.$key.'}', $escape($value), $textToAlter);
					}
				}
			}

			// Process all shopData related placeholders
			foreach ($shopData as $key=>$value) {
				if (is_string($value)) {
					$textToAlter = str_replace('{'.$key.'}', $escape($value), $textToAlter);
				}
			}

			// Process all orderRecord related placeholders
			foreach ($orderRecord as $key=>$value) {
				if (is_string($value)) {

					// Prepend order_ to custom fields so we don't overwrite user custom fields
					if (strpos($key, 'custom_') === 0) {
						$key = 'order_'.$key;
					}

					// Deal with the datetime field 'created_on' (all dates in CB are stored in UTC timezone)
					if ($key == 'created_on') {
						// In the recipient's zone (set for this mail), with the zone named - the reader cannot guess it
						$replacement = KenedoTimeHelper::getFormattedIn($value, '', '', true);
					}
					else {
						$replacement = $value;
					}

					$textToAlter = str_replace('{'.$key.'}', $escape($replacement), $textToAlter);

				}
			}

			// Process gender related words (1 is male, 2 is female, any other value counts as unknown and is regarded as male)
			if ($orderRecord->orderAddress) {

				// Normalize gender number in case it is unkown
				if (!$orderRecord->orderAddress->billing_gender) {
					$orderRecord->orderAddress->billing_gender = 1;
				}
				preg_match_all("/\{(.*)\}/", $textToAlter, $matches);

				if (isset($matches[0])) {
					foreach ($matches[0] as $match) {

						// Extract the content of the curly bracket in the most complicated way possible :)
						$genderedVariations = explode('|',substr($match, 1, mb_strlen($match) -2));

						// Identify the gender related placeholder by checking if there are 2 parts
						if ($genderedVariations && count($genderedVariations) == 2) {
							// The part before the pipe symbol is the male expression, the part after is female
							$key = ($orderRecord->orderAddress->billing_gender == 1) ? 0 : 1;
							$textToAlter = str_replace($match, $genderedVariations[$key], $textToAlter);
						}
					}
				}
				unset($matches);

			}

		}

		return true;

	}

	/**
	 * Scans the email body for relative urls in src attributes and url() statements (like CSS styles) and
	 * makes them absolute URIs, based on platforms base URL
	 *
	 * @param stdClass $email The email object holding all email dispatch data - referenced
	 * @return void
	 */
	protected function processRelativeUrls(&$email) {
		// Attribute by attribute (src, href, background, poster, CSS url()) - see ConfigboxMailHelper.
		// The frame does the same once more after wrapping; for a mail sent without the frame
		// (doNotWrap) this is the only pass.
		$email->body = ConfigboxMailHelper::makeUrlsAbsolute($email->body);
	}

	/**
	 * Restores the original language in case it has changed during notification processing.
	 * Relies on the original language being set before notification processing.
	 */
	protected function restoreOriginalLanguage() {
		// Reset language settings and data if language is not the same as at the start
		if (KText::getLanguageTag() != $this->originalLanguageTag) {
			KText::setLanguage($this->originalLanguageTag);

			$notificationModel = KenedoModel::getModel('ConfigboxModelNotifications');
			$notificationModel->forgetRecords();

			ConfigboxStoreHelper::forgetStoreRecords();

		}

	}

}