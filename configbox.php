<?php
// That constant is tried in all files to prevent direct execution
if (!defined('CB_VALID_ENTRY')) {
	define('CB_VALID_ENTRY', true);
}

// Init Kenedo framework (Runs Configbox' init scripts as well)
require_once(dirname(__FILE__).'/external/kenedo/helpers/init.php');
initKenedo('com_configbox');

// The one dispatch: the kernel finds the controller and the task the request names, runs the task and
// gives back its response - the one the task returned, or what it echoed. A task that failed is
// answered with problem details when the request asked for data (output mode view_only); for a page
// the exception goes on to the host's error page. Nothing has been sent at this point, unless a task
// ended the process itself (a download, a redirect made through the platform).
$cbxResponse = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Kernel::class)
	->handle(\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Http\Request::class));

// The hand-over to the host, its last step: what the host brought for it, or else the platform class - a
// redirect with its message, or the output through the onBeforeRender observers into renderOutput().
\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Http\ResponseDelivery::class)->deliver($cbxResponse);
