<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxEditorImageHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\EditorImagesController as ConfigboxControllerAdmineditorimages;
use Throwable;

use function header;
use function ob_clean;

/**
 * The upload endpoint behind the rich-text editor's image handling.
 * ================================================================
 *
 * One task. TinyMCE posts a single image as multipart form data and gets back the URL to put in the
 * `<img src>`. Everything that happens to the file in between - validation, EXIF orientation, the
 * downscale, the WebP encode, where it lands on disk - belongs to ConfigboxEditorImageHelper; this
 * controller is the HTTP shape around it.
 *
 * Reachable as a cbx-api endpoint:
 *   /cbx-api/admineditorimages/upload   (SEF)
 *   index.php?option=com_configbox&controller=admineditorimages&task=upload&output_mode=view_only
 *
 * SECURITY - the `admin` name prefix is load-bearing. KenedoController::isAuthorized() gates every
 * controller whose name starts with "admin" behind the host's core.manage permission, which is the
 * same gate the admin screens the editor lives on already sit behind. Without the prefix this would
 * be an open write-to-disk endpoint. The uploads land in the customization assets tree, where
 * data/.htaccess denies execution of anything PHP-shaped no matter what it is called.
 *
 * @see ConfigboxEditorImageHelper what actually happens to the file
 * @see configbox/htmleditor the client half, which posts here and reads the response
 */
#[LegacyName('ConfigboxControllerAdmineditorimages')]
class EditorImagesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admineditorimages';

	protected function getDefaultModel() { return NULL; }
	protected function getDefaultView() { return NULL; }
	protected function getDefaultViewList() { return NULL; }
	protected function getDefaultViewForm() { return NULL; }

	/**
	 * Stores one uploaded image and answers with its URL.
	 *
	 * The field name is `file` because that is what TinyMCE's own upload convention uses, so a store
	 * that ever swaps our handler for the stock `images_upload_url` one keeps working.
	 *
	 * Answers 200 with {location, fileName, width, height, bytes, reused}. `location` is the key
	 * TinyMCE's upload contract names, and it is spelled that way here so the client half stays a
	 * thin pass-through.
	 *
	 * @return void
	 */
	function upload() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$upload = $_FILES['file'] ?? NULL;

		try {
			$stored = ConfigboxEditorImageHelper::storeUpload($upload);
		}
		catch (KenedoValidationException $e) {
			// Something about the file itself - too big, wrong format, unreadable. 422, and the
			// message goes to the operator as-is because it tells them what to do differently.
			$this->sendRefusal($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			// A broken installation - an unwritable directory, an encoder that failed. The detail is
			// in the log; what comes back says where to look instead of pasting a stack trace into
			// the editor's error bar.
			KLog::logException($e);
			$this->sendFailure();
			return;
		}

		$this->sendJson(array(
			'location' => $stored->url,
			'fileName' => $stored->fileName,
			'width'    => $stored->width,
			'height'   => $stored->height,
			'bytes'    => $stored->bytes,
			'reused'   => $stored->reused,
		));

	}

	/**
	 * @param array $payload
	 * @return void
	 */
	protected function sendJson($payload) {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::ok($payload)->send();
	}

	/**
	 * 422 with a reason the operator can act on.
	 *
	 * @param string $message Translated.
	 * @return void
	 */
	protected function sendRefusal($message) {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::validationFailed('EDITOR_IMAGE_REFUSED', $message)->send();
	}

	/**
	 * 500 for a breakage that is ours, not the operator's.
	 *
	 * @return void
	 */
	protected function sendFailure() {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::serverError('EDITOR_IMAGE_FAILED', KText::_('The image could not be stored. See the ConfigBox error log for details.'))->send();
	}

}
