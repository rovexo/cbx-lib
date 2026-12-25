<?php
// That constant is tried in all files to prevent direct execution
if (!defined('CB_VALID_ENTRY')) {
	define('CB_VALID_ENTRY', true);
}

// Init Kenedo framework (Runs Configbox' init scripts as well)
require_once(dirname(__FILE__).'/external/kenedo/helpers/init.php');
initKenedo('com_configbox');

// The output-buffer depth we inherited. The failure path below unwinds only the buffers opened
// inside this file - Joomla runs its own buffer around the component, and tearing that one down
// takes the application's header/render flow with it (the body goes out as 200 text/html no matter
// what status was set).
$cbxInitialObLevel = ob_get_level();

try {

	// Collect the request parameters to figure out which task of which controller to execute
	$component = KRequest::getKeyword('option', 'com_configbox');
	$controllerName = KRequest::getKeyword('controller', '');
	$viewName = KRequest::getKeyword('view', '');
	$task = KRequest::getKeyword('task', 'display');

	if ($controllerName || $viewName) {

		$className = KenedoController::getControllerClass($component, $controllerName, $viewName);

		if (!KenedoController::controllerExists($className)) {
			if ($controllerName) {
				// The name only: no address, no country, no request data - a probe for a missing controller
				// is noise, and what the visitor sent is personal data the log has no use for.
				KLog::log('Controller "'.$controllerName.'" requested, but does not exist.', 'warning');

				throw new Exception('The requested controller does not exist.', 404);
			}
			if ($viewName) {
				KLog::log('View "'.$viewName.'" requested, but does not exist.', 'warning');

				throw new Exception('The requested view does not exist.', 404);
			}
		}

		$controller = KenedoController::getController($className);

		// ConfigBox pages show a cart, a configuration, prices of a customer group: they are the visitor's own
		KenedoPlatform::p()->markResponsePrivate();

		// Start a new output buffer
		ob_start();

		// Execute the task
		$controller->execute($task);

		// Get the output so far in a variable
		$output = ob_get_clean();

		// Redirect if a task handler has set a redirectUrl
		if ($controller->redirectUrl) {
			$controller->redirect();
		} else {

			// Send output through observers
			KenedoObserver::triggerEvent('onBeforeRender', array(&$output));

			// Render the output
			KenedoPlatform::p()->renderOutput($output);

			// Restore error handler to give the platform a normal environment
			KenedoPlatform::p()->restoreErrorHandler();

		}

	}
}
catch (Exception $e) {
	// A page or record that does not exist is a normal 404, not a fault: an optional legal page the store has not
	// written (imprint, accessibility statement), a record id that is gone, a view or controller name a visitor or a
	// bot typed (the warning above names it already). No stack trace in the error log for it.
	$isPlainNotFound = ($e instanceof KenedoNotFoundException)
		|| ($e->getCode() == '404' && (strpos($e->getMessage(), 'Task not found.') === 0
			|| in_array($e->getMessage(), array('The requested view does not exist.', 'The requested controller does not exist.'), true)));

	if (!$isPlainNotFound) {
		$logIdentifier = KLog::logException($e);
	}
	else {
		$logIdentifier = '';
	}

	// Contract §5: a request made as an API call gets its failure as DATA - problem+json with the
	// right status - instead of the host rendering its own HTML error page. Without this a client
	// asking for a task that does not exist, or one it may not run, receives a 404/403 carrying a
	// Joomla error document: unparseable, and indistinguishable from the site being broken.
	//
	// Scoped to view_only, which is exactly what the /cbx-api/ endpoint and every XHR set. A normal
	// page request still rethrows and still gets the host's error page, which is what a human in a
	// browser should see.
	if (KenedoPlatform::p()->getOutputMode() === 'view_only') {

		// The task may have died mid-render with a partial page buffered. That has to go, or it
		// would be printed in front of the JSON.
		while (ob_get_level() > $cbxInitialObLevel) {
			ob_end_clean();
		}

		$status = (int) $e->getCode();

		// An exception carrying no HTTP-shaped code is a fault, not a refusal.
		if ($status < 400 || $status > 599) {
			$status = 500;
		}

		$codes = array(
			400 => 'BAD_REQUEST',
			401 => 'AUTHENTICATION_REQUIRED',
			403 => 'NOT_PERMITTED',
			404 => 'NOT_FOUND',
			409 => 'CONFLICT',
			422 => 'VALIDATION_FAILED',
		);

		$code = isset($codes[$status]) ? $codes[$status] : 'INTERNAL_ERROR';

		// 4xx messages are ours and safe to show. A 5xx message is whatever blew up - it can carry a
		// query, a path or a credential - so the caller gets the log identifier to quote instead.
		$detail = ($status < 500)
			? $e->getMessage()
			: 'The request could not be completed.'.($logIdentifier ? ' Log identifier: '.$logIdentifier : '');

		$response = ConfigboxApiResponse::problem($status, $code, $detail);

		// Deliberately NOT $response->send(). send() echoes straight out, which is right inside a
		// controller task - the platform's renderOutput() runs afterwards and flushes the headers.
		// Here the task has already blown up, so nothing would follow to send them and the body went
		// out as 200 text/html. Setting the status and mime type and then handing the JSON to
		// renderOutput() puts the failure through the exact path a successful task takes.
		KenedoPlatform::p()->setResponseStatus($response->getStatus());
		KenedoPlatform::p()->setDocumentMimeType('application/problem+json');
		// renderOutput() takes its argument by reference - a variable, or PHP logs a notice per error response
		$problemJson = $response->toJson();
		KenedoPlatform::p()->renderOutput($problemJson);

		KenedoPlatform::p()->restoreErrorHandler();

		return;

	}

	throw $e;
}