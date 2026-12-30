<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * ConfigboxSystemVars - the name from before the namespaces: what the component keeps under a name from one request to
 * the next (#__cbx_system_vars). Both methods forward to the service SystemVariables
 * (Rovexo\CbxCore\Framework\Data); new code asks for that. What callers always passed (a number, TRUE, NULL as the
 * value) is made a text here, as the query made it one before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxSystemVars {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @param string $key
	 * @return null|string null if val does not exist, string otherwise
	 * @see SystemVariables::get()
	 */
	static function getVar($key) {
		return Cbx::get(SystemVariables::class)->get((string) $key);
	}

	/**
	 * @param string $key
	 * @param string $value
	 * @throws Exception
	 * @see SystemVariables::set()
	 */
	static function setVar($key, $value) {
		Cbx::get(SystemVariables::class)->set((string) $key, (string) $value);
	}

}
