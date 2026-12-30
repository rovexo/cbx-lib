<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\PhpCode;
use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use ConfigboxBuilderSession;
use ConfigboxProductTransferHelper;
use ConfigboxProductTransferImportHelper;
use ConfigboxProductTransferJobHelper;
use ConfigboxProductTransferValidationHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductTransferController as ConfigboxControllerAdminproducttransfer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\CharsetFixerController as ConfigboxControllerAdmincharsetfixer;
use Throwable;

use function array_diff;
use function array_filter;
use function array_map;
use function bin2hex;
use function count;
use function filesize;
use function gmdate;
use function header;
use function is_dir;
use function is_file;
use function mkdir;
use function move_uploaded_file;
use function ob_clean;
use function preg_replace;
use function random_bytes;
use function strtotime;

/**
 * The Product Transfer page: pick products and export them, or upload a package and import it.
 *
 * The import endpoints are shaped for polling. `startImport` does the reading, checking and
 * bookkeeping but imports nothing; `importNext` then imports ONE product per request, so no single
 * request approaches the CDN timeout even for a package of forty. The client (see
 * assets/javascript/producttransfer.js, via the reusable configbox/poller) drives the loop and the
 * step list. A request that times out is harmless - the server finishes the product anyway and the
 * next poll sees it done, because every step works out what is left from the database rather than
 * from anything the client holds.
 *
 * @see ConfigboxProductTransferJobHelper for the job state that survives between those requests
 * @see ConfigboxControllerAdmincharsetfixer for the same shape applied to a simpler job
 */
#[LegacyName('ConfigboxControllerAdminproducttransfer')]
class ProductTransferController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducttransfer';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Every step of an export or import writes files or records.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'exportNext'     => KenedoController::GUARD_FORM,
			'checkPackage'   => KenedoController::GUARD_FORM,
			'recheckPackage' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * No KenedoModel backs this page: the view lists products through the products model directly and
	 * the tasks do their own work. getDefaultModel() is abstract on KenedoController, so it is NULL.
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminproducttransfer');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Streams a package of the selected products as a download.
	 *
	 * Sent straight to the browser rather than left on disk: an export is a few tenths of a second
	 * even for the whole demo catalogue, and a file lying about in the data store is a copy of the
	 * shop's catalogue nobody asked to keep.
	 *
	 * @return void
	 */
	function export() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productIds = array_filter(array_map('intval', (array)KRequest::getVar('product_ids', array())));

		if (!$productIds) {
			$this->sendError(KText::_('Select at least one product to export.'));
			return;
		}

		$dir = KenedoPlatform::p()->getDirDataStore().'/product_transfer';

		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			$this->sendError(KText::_('Could not prepare a directory for the export.'));
			return;
		}

		$zipPath = $dir.'/export-'.bin2hex(random_bytes(8)).'.zip';

		try {
			ConfigboxProductTransferHelper::exportProducts($productIds, $zipPath);
		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Product export failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The export failed. See the ConfigBox error log for details.'));
			return;
		}

		$fileName = 'cbx-products-'.gmdate('Ymd-His').'.zip';

		// The ZIP was made for this download: it is removed once it was sent
		return $this->getResponses()->file($zipPath, $fileName, 'application/zip')
			->setHeader('Content-Length', (string) filesize($zipPath))
			->setHeader('Cache-Control', 'no-cache, must-revalidate')
			->setTemporary(true);

	}

	/**
	 * AJAX: records an export job and reports how many products it will work through.
	 *
	 * WHY EXPORT IS POLLED. `export()` above builds the entire package inside the request that asked for
	 * it, then streams it. That holds one request open for the whole job, and a catalogue's worth of
	 * products, calculations and images can outlast the 60 seconds a CDN or reverse proxy in front of
	 * the site will wait - leaving the operator a dead connection and no way to know whether anything
	 * happened. So the screen starts a job here, advances it one product per request, and downloads the
	 * finished file separately. `export()` stays for the CLI and for any caller that wants the whole
	 * thing in one go.
	 *
	 * @return void
	 */
	function startExport() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productIds = array_filter(array_map('intval', (array)KRequest::getVar('product_ids', array())));

		if (!$productIds) {
			$this->sendError(KText::_('Select at least one product to export.'));
			return;
		}

		$dir = KenedoPlatform::p()->getDirDataStore().'/product_transfer';

		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			$this->sendError(KText::_('Could not prepare a directory for the export.'));
			return;
		}

		// Cleaning up here as well as on the import side: this is the other moment we know somebody is
		// looking at the screen, and CBX has no scheduler to do it for us.
		ConfigboxProductTransferJobHelper::cleanUp();

		$zipPath = $dir.'/export-'.bin2hex(random_bytes(8)).'.zip';

		try {
			$token = ConfigboxProductTransferJobHelper::createExport($zipPath, $productIds);
		}
		catch (Throwable $e) {
			KLog::log('Could not start a product export: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The export could not be started. See the ConfigBox error log for details.'));
			return;
		}

		ConfigboxApiResponse::ok(array(
			'token' => $token,
			'total' => count($productIds),
			'done'  => 0,
		))->send();

	}

	/**
	 * AJAX: adds the next product to an export's package.
	 *
	 * @return void
	 */
	function exportNext() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$token = (string)KRequest::getVar('token', '');

		try {
			$status = ConfigboxProductTransferJobHelper::runNextExportStep($token);
		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Product export step failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The export failed. See the ConfigBox error log for details.'));
			return;
		}

		ConfigboxApiResponse::ok($status)->send();

	}

	/**
	 * Streams a finished export and then removes it.
	 *
	 * A plain file read, so this request is short however long the export took - which is the point of
	 * having built the package beforehand. Refuses anything not finished: a half-built package has no
	 * manifest and would be rejected as "not a ConfigBox product package" if anyone tried to import it.
	 *
	 * @return void
	 */
	function downloadExport() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$token = (string)KRequest::getVar('token', '');
		$job = ConfigboxProductTransferJobHelper::getByToken($token);

		if (!$job || $job->direction !== ConfigboxProductTransferJobHelper::DIRECTION_EXPORT) {
			$this->sendError(KText::_('That export could not be found. It may have expired.'));
			return;
		}

		if ($job->state !== ConfigboxProductTransferJobHelper::STATE_DONE) {
			$this->sendError(KText::_('That export is not finished yet.'));
			return;
		}

		if (!is_file($job->package_path)) {
			$this->sendError(KText::_('That export is no longer on the server. Please export again.'));
			return;
		}

		$fileName = 'cbx-products-'.gmdate('Ymd-His', strtotime($job->created)).'.zip';

		// The package is handed out once: it is removed once it was sent
		return $this->getResponses()->file($job->package_path, $fileName, 'application/zip')
			->setHeader('Content-Length', (string) filesize($job->package_path))
			->setHeader('Cache-Control', 'no-cache, must-revalidate')
			->setTemporary(true);

	}

	/**
	 * AJAX: takes the uploaded package and reports what importing it would do, without importing
	 * anything.
	 *
	 * The package is kept - an import that follows must work from the same bytes that were checked,
	 * not from a second upload nobody looked at.
	 *
	 * @return void
	 */
	function checkPackage() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$mode = self::getRequestedMode();

		$upload = $_FILES['package'] ?? NULL;

		if (!$upload || !empty($upload['error']) || empty($upload['tmp_name'])) {
			$this->sendError(KText::_('No package was uploaded, or the upload did not complete.'));
			return;
		}

		// Uploaded packages and their extracted files live under the data store, keyed by the job
		// token, so a job can find its own bytes on the next request and cleanup knows what to remove.
		$token = bin2hex(random_bytes(24));
		$jobDir = ConfigboxProductTransferJobHelper::getJobDir($token);

		if (!mkdir($jobDir, 0755, true) && !is_dir($jobDir)) {
			$this->sendError(KText::_('Could not prepare a directory for the upload.'));
			return;
		}

		$packagePath = $jobDir.'/package.zip';

		if (!move_uploaded_file($upload['tmp_name'], $packagePath)) {
			$this->sendError(KText::_('The uploaded package could not be stored.'));
			return;
		}

		try {

			$this->assertMayImport($packagePath, $mode);

			$validation = ConfigboxProductTransferValidationHelper::validatePackage($packagePath, $mode, self::getRequestedOptions());

			$filesDir = $jobDir.'/files';
			ConfigboxProductTransferHelper::extractFiles($packagePath, $filesDir);

			$manifest = ConfigboxProductTransferHelper::readManifest($packagePath);

		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Product package check failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The package could not be read. See the ConfigBox error log for details.'));
			return;
		}

		$this->sendJson(array(
			'uploadToken'   => $token,
			'packageName'   => $upload['name'] ?? 'package.zip',
			'mode'          => $mode,
			'exportedAt'    => $manifest['exportedAt'] ?? NULL,
			'sourceVersions'=> $manifest['source']['versions'] ?? NULL,
			'findings'      => $validation['findings'],
			'products'      => $validation['products'],
			'canProceed'    => $validation['canProceed'],
			'warningKinds'  => $validation['warningKinds'],
			// Lets the screen offer "give those items new IDs" only when there is something to offer it
			// for, and remember which way the operator answered across a re-check.
			'hasIdConflicts'=> $validation['hasIdConflicts'],
			'reassignIds'   => $validation['reassignIds'],
		));

	}

	/**
	 * AJAX: checks the ALREADY UPLOADED package again, with whatever options the operator has changed.
	 *
	 * Ticking "give those items new IDs" changes the verdict - the same package goes from blocked to
	 * importable - so the findings have to be produced again by the server rather than reinterpreted by
	 * the browser. It works from the package the upload already stored under its token, so the operator
	 * does not have to choose the file a second time to answer a question about it.
	 *
	 * @return void
	 */
	function recheckPackage() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$mode = self::getRequestedMode();
		$uploadToken = preg_replace('/[^a-f0-9]/', '', (string)KRequest::getVar('upload_token', ''));

		if ($uploadToken === '') {
			$this->sendError(KText::_('The upload could not be identified. Upload the package again.'));
			return;
		}

		$packagePath = ConfigboxProductTransferJobHelper::getJobDir($uploadToken).'/package.zip';

		if (!is_file($packagePath)) {
			$this->sendError(KText::_('The uploaded package is no longer available. Upload it again.'));
			return;
		}

		try {
			$this->assertMayImport($packagePath, $mode);

			$validation = ConfigboxProductTransferValidationHelper::validatePackage($packagePath, $mode, self::getRequestedOptions());
			$manifest = ConfigboxProductTransferHelper::readManifest($packagePath);
		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Product package re-check failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The package could not be read. See the ConfigBox error log for details.'));
			return;
		}

		$this->sendJson(array(
			'uploadToken'   => $uploadToken,
			'packageName'   => (string)KRequest::getVar('package_name', 'package.zip'),
			'mode'          => $mode,
			'exportedAt'    => $manifest['exportedAt'] ?? NULL,
			'sourceVersions'=> $manifest['source']['versions'] ?? NULL,
			'findings'      => $validation['findings'],
			'products'      => $validation['products'],
			'canProceed'    => $validation['canProceed'],
			'warningKinds'  => $validation['warningKinds'],
			'hasIdConflicts'=> $validation['hasIdConflicts'],
			'reassignIds'   => $validation['reassignIds'],
		));

	}

	/**
	 * AJAX: records the job, after the operator has acknowledged whatever warnings the check raised.
	 *
	 * VALIDATION RUNS AGAIN HERE, and its verdict is what decides - not the one the browser was shown.
	 * The screen's "proceed" button is a convenience; a blocker must stop an import whatever the
	 * client believes, and the install may have changed since the check.
	 *
	 * @return void
	 */
	function startImport() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$mode = self::getRequestedMode();
		$uploadToken = preg_replace('/[^a-f0-9]/', '', (string)KRequest::getVar('upload_token', ''));

		if ($uploadToken === '') {
			$this->sendError(KText::_('The upload could not be identified. Upload the package again.'));
			return;
		}

		$jobDir = ConfigboxProductTransferJobHelper::getJobDir($uploadToken);
		$packagePath = $jobDir.'/package.zip';

		if (!is_file($packagePath)) {
			$this->sendError(KText::_('The uploaded package is no longer available. Upload it again.'));
			return;
		}

		try {

			$this->assertMayImport($packagePath, $mode);

			$validation = ConfigboxProductTransferValidationHelper::validatePackage($packagePath, $mode, self::getRequestedOptions());

			if (!$validation['canProceed']) {
				$this->sendError(KText::_('The package cannot be imported as it is. Resolve the blocking issues and try again.'));
				return;
			}

			$acknowledged = (array)KRequest::getVar('acknowledged', array());

			// Every kind of warning the operator was shown has to come back acknowledged. Comparing
			// KINDS rather than counts means a warning that appeared between the check and this call -
			// because the install changed - is not covered by the earlier acknowledgement.
			$unacknowledged = array_diff($validation['warningKinds'], $acknowledged);

			if ($unacknowledged) {
				$this->sendError(KText::_('Some warnings have not been acknowledged. Review them and confirm before importing.'));
				return;
			}

			$productIds = array();

			foreach ($validation['products'] as $product) {
				$productIds[] = (int)$product['productId'];
			}

			$token = ConfigboxProductTransferJobHelper::create(
				$packagePath,
				$jobDir.'/files',
				(string)KRequest::getVar('package_name', 'package.zip'),
				$mode,
				$productIds,
				$validation['resolvedReferences'],
				$validation['reassignIds'],
				self::getRequestedOptions()['isHidden']
			);

		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Starting a product import failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The import could not be started. See the ConfigBox error log for details.'));
			return;
		}

		$this->sendJson(ConfigboxProductTransferJobHelper::getStatus($token));

	}

	/**
	 * AJAX: imports the next product that is not done yet, then reports where the job is.
	 *
	 * One product per call. Idempotent in the way the poller needs: calling it again after a timeout
	 * advances by one product from wherever the database says the job actually got to.
	 *
	 * @return void
	 */
	function importNext() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$token = (string)KRequest::getVar('token', '');

		try {
			$status = ConfigboxProductTransferJobHelper::runNextStep($token);
		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}
		catch (Throwable $e) {
			KLog::log('Advancing a product import failed: '.$e->getMessage(), 'product_transfer');
			$this->sendError(KText::_('The import step failed. See the ConfigBox error log for details.'));
			return;
		}

		$this->sendJson($status);

	}

	/**
	 * AJAX: where a job is, without advancing it. For a screen reopened while an import is running.
	 *
	 * @return void
	 */
	function getImportStatus() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {
			$status = ConfigboxProductTransferJobHelper::getStatus((string)KRequest::getVar('token', ''));
		}
		catch (KenedoValidationException $e) {
			$this->sendError($e->getMessage());
			return;
		}

		$this->sendJson($status);

	}

	/**
	 * The mode, defaulting to the non-destructive one.
	 *
	 * DEFAULTS TO 'new' DELIBERATELY: a request that fails to say which mode it wants gets the one
	 * that creates rather than the one that overwrites and prunes.
	 *
	 * @return string
	 */
	protected static function getRequestedMode() {

		$mode = (string)KRequest::getVar('mode', ConfigboxProductTransferImportHelper::MODE_NEW);

		return ($mode === ConfigboxProductTransferImportHelper::MODE_EXACT)
			? ConfigboxProductTransferImportHelper::MODE_EXACT
			: ConfigboxProductTransferImportHelper::MODE_NEW;

	}

	/**
	 * The import options the operator can set, read from the request.
	 *
	 * Only one so far: whether records whose IDs belong to other products on this site may be imported
	 * under new IDs. Read the same way in `checkPackage`, `recheckPackage` and `startImport`, so what
	 * the operator was shown and what actually runs cannot drift apart.
	 *
	 * @return array
	 */
	protected static function getRequestedOptions() {

		return array(
			'reassignConflictingIds' => (bool)KRequest::getInt('reassign_conflicting_ids', 0),
			'isHidden' => KRequest::getInt('is_hidden', 0) === 1 && ConfigboxBuilderSession::mayBuild(ConfigboxBackOfficeAccounts::getCurrentUserId()),
		);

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
	 * Refuses with 422 and the reason.
	 *
	 * Everything this controller refuses is a fact about the request or the package - no products
	 * selected, a package that will not read, warnings not acknowledged - which is what 422 means
	 * here. A genuine breakage goes to the log and comes back as its own message, never with detail
	 * the operator cannot act on.
	 *
	 * @param string $message Translated explanation
	 * @param string $code    Stable machine code
	 * @return void
	 */
	protected function sendError($message, $code = 'PRODUCT_TRANSFER_REFUSED') {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::validationFailed($code, $message)->send();
	}

	/**
	 * A package that would put PHP on this server which it does not run yet needs the permission PHP code as well.
	 *
	 * @param string $packagePath
	 * @param string $mode
	 * @throws KenedoValidationException
	 */
	protected function assertMayImport($packagePath, $mode) {
		$phpCode = Cbx::get(PhpCode::class);
		if ($phpCode->mayWrite() == false && ConfigboxProductTransferHelper::packageInstallsForeignCode($packagePath, $mode, !empty(self::getRequestedOptions()['reassignConflictingIds']))) {
			throw new KenedoValidationException($phpCode->getPackageRefusal());
		}
	}

}
