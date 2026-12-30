<?php

namespace Rovexo\CbxCore\Framework\Data;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\PlainObject as KenedoObject;
use stdClass;

use function is_array;
use function is_object;

/**
 * Class KenedoObject
 * Extending stdClass?? Many code inspectors mark dynamically created object vars, unless it's a stdClass.
 * And with KenedoObject's __set_state you can serialize objects, which is used for our caching.
 *
 */
#[LegacyName('KenedoObject')]
class PlainObject extends stdClass {
	
	public static function __set_state($array) {
		return new KenedoObject($array);
	}

	/**
	 * @param object|array|NULL $data Data you want to set as object vars
	 */
	function __construct($data = NULL) {
		if (is_object($data) || is_array($data)) {
			foreach ($data as $key=>$value) {
				$this->$key = $value;
			}
		}
	}
}