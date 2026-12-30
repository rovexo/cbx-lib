<?php

namespace Rovexo\CbxCore\Store\Controllers;

use ConfigboxAdminAssistantHelper;
use ConfigboxApiResponse;
use ConfigboxAssistantApp;
use ConfigboxAssistantAppTools;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\ApiV1Controller as ConfigboxControllerApiv1;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Store\Controllers\BackOfficeController as ConfigboxControllerBackoffice;

use function ignore_user_abort;
use function is_array;
use function json_encode;

/**
 * Where an administrator's own Claude app works in the back office:
 *
 *   /cbx-api/backoffice/mcp        the MCP endpoint
 *   /cbx-api/backoffice/metadata   where to sign in (Protected Resource Metadata, RFC 9728)
 *   /cbx-api/backoffice/upload     takes files, at a one-time address of the tool get_upload_address
 *
 * It takes the tokens of ConfigboxAssistantApp and no others, and works as the administrator behind them.
 */
#[LegacyName('ConfigboxControllerBackoffice')]
class BackOfficeController extends ConfigboxControllerApiv1 {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'backoffice';

	/**
	 * Not guarded by a form token: the app proves itself with its bearer token, the upload address with its secret.
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		return KenedoController::GUARD_NONE;
	}

	/** @return string[] None: the administrator's account decides */
	protected function getChallengeScopes() {
		return array();
	}

	/** Protected Resource Metadata. Public: it holds addresses only. */
	public function metadata() {
		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode(ConfigboxAssistantApp::getMetadata(), JSON_UNESCAPED_SLASHES);
	}

	/**
	 * mcp() of the parent buffers the output and answers in JSON-RPC whatever happens; this is what it runs.
	 *
	 * @param string $method
	 */
	protected function handleMcp($method) {

		$this->assertMethod($method, array('POST'));
		$this->resourceMetadataUrl = ConfigboxAssistantApp::getMetadataUrl();

		$token = $this->getBearerToken();
		$connection = ($token !== '') ? ConfigboxAssistantApp::open($token) : null;

		if ($connection === null) {
			$this->refuse(401, ($token === '') ? 'AUTHENTICATION_REQUIRED' : 'INVALID_TOKEN',
				'This is the back office of a ConfigBox store, for the apps of its administrators. Sign in through the authorization server named in "'.$this->resourceMetadataUrl.'".');
		}

		$this->limitMcp('mcp_token', 'assistantapp:'.(int) $connection->id);

		// The work is finished also when the app hangs up
		ignore_user_abort(true);

		ConfigboxAssistantAppTools::takeOver();

		$this->answerMcp();
	}

	/** One file, field `image`, at the address of get_upload_address. */
	public function upload() {

		try {

			if (ConfigboxAssistantApp::openUpload(KRequest::getString('t', '')) == false) {
				ConfigboxApiResponse::forbidden('UPLOAD_ADDRESS_UNKNOWN', 'This upload address is unknown or expired. Ask for a new one with get_upload_address.')->send();
				return;
			}

			$file = (isset($_FILES['image']) && is_array($_FILES['image'])) ? $_FILES['image'] : array();

			ConfigboxApiResponse::created(array('upload' => ConfigboxAdminAssistantHelper::storeUpload($file)))->send();
		}
		catch (Exception $e) {
			ConfigboxApiResponse::badRequest('UPLOAD_REFUSED', $e->getMessage())->send();
		}
	}

}
