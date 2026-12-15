<?php
class KenedoAutoload {
	
	static public $classes;
	
	static function loadClass($className) {

		$classNameLower = strtolower($className);

		if (isset(self::$classes[$classNameLower])) {
			require_once(self::$classes[$classNameLower]);
			return true;
		}

		// Fallback: resolve model classes (e.g. ConfigboxModelSalesOrder) to their file the same way
		// KenedoModel::getModel() does, so a model can be referenced as a plain class — e.g. a cross-model
		// static call like ConfigboxModelOrderTaxRate::someHelper(). Models are otherwise only loaded via
		// getModel()'s own require(), so a static reference to a not-yet-instantiated model would fatal.
		// The derivation is case-insensitive (the class name is lowercased for the filename), so CamelCase
		// class names like ...SalesOrder map to models/salesorder.php just like the all-lowercase legacy ones.
		if (($modelPos = stripos($className, 'Model')) !== false) {

			$component = 'com_' . strtolower(substr($className, 0, $modelPos));
			$modelFileName = strtolower(substr($className, $modelPos + 5)) . '.php';

			// MERGELEGACY - com_cbcheckout is served by com_configbox (mirrors KenedoModel::getModel()).
			if ($component === 'com_cbcheckout') {
				$component = 'com_configbox';
			}

			if ($modelFileName !== '.php' && class_exists('KenedoPlatform', false)) {

				$candidates = array(
					KenedoPlatform::p()->getComponentDir($component) . '/models/' . $modelFileName,
					KenedoPlatform::p()->getDirCustomization() . '/models/' . $modelFileName,
				);

				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						return true;
					}
				}
			}
		}

		// Fallback: resolve generated record classes (e.g. ConfigboxRecordSalesOrder) to
		// generated/records/read/<entity>.php. The kebab-case file name inverts
		// ConfigboxTypeGenerator::getRecordClassName() ('SalesOrder' -> 'sales-order'). Living in
		// the always-registered autoloader means unserializing session or cache data that holds
		// hydrated records finds the class without any caller involvement.
		if (stripos($className, 'ConfigboxRecord') === 0 && strlen($className) > strlen('ConfigboxRecord')) {

			$entityPascal = substr($className, strlen('ConfigboxRecord'));
			$fileName = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $entityPascal)).'.php';

			if (class_exists('KenedoPlatform', false)) {

				$path = KenedoPlatform::p()->getComponentDir('com_configbox').'/generated/records/read/'.$fileName;

				if (is_file($path)) {
					require_once($path);
					return true;
				}

			}

		}

		// Same fallback for the write-shape twins (e.g. ConfigboxWriteSalesOrder) in
		// generated/records/write/<entity>.php - the file name inverts getWriteClassName().
		if (stripos($className, 'ConfigboxWrite') === 0 && strlen($className) > strlen('ConfigboxWrite')) {

			$entityPascal = substr($className, strlen('ConfigboxWrite'));
			$fileName = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $entityPascal)).'.php';

			if (class_exists('KenedoPlatform', false)) {

				$path = KenedoPlatform::p()->getComponentDir('com_configbox').'/generated/records/write/'.$fileName;

				if (is_file($path)) {
					require_once($path);
					return true;
				}

			}

		}

		// Fallback: resolve property-type classes (e.g. KenedoPropertyDropdown) to properties/<type>.php, so a
		// KenedoProperty* class can be referenced as a plain class — e.g. when one property type SUBCLASSES
		// another. KenedoModel::getPropertyObject() only require()s the requested type's own file, so a parent
		// (or a plain static reference to another property class) would otherwise be undefined. Case-insensitive
		// (lowercased for the filename) -> CamelCase types like KenedoPropertyNumber map to properties/number.php.
		// Customization dir wins.
		if (stripos($className, 'KenedoProperty') === 0 && strlen($className) > strlen('KenedoProperty')) {

			$type = substr($className, strlen('KenedoProperty'));
			$fileName = strtolower($type).'.php';

			if (class_exists('KenedoPlatform', false)) {
				$candidates = array(
					KenedoPlatform::p()->getDirCustomization().'/properties/'.$fileName,
					KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/'.$fileName,
				);
				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						return true;
					}
				}
			}
		}

		// Fallback: resolve controller classes (<Comp>Controller<Name> -> controllers/<name>.php) and view
		// classes (<Comp>View<Name> -> views/<name>/view.html.php) the same way KenedoController::getController()
		// / KenedoView::getView() derive them, so a controller/view can be referenced as a plain class (e.g. a
		// cross-controller static call). They are otherwise only loaded via those two factories' require().
		// Case-insensitive (lowercased for the path) -> CamelCase class names like ...ControllerSalesOrders map
		// to controllers/salesorders.php just like the all-lowercase legacy ones. Customization dir wins.
		if (class_exists('KenedoPlatform', false)) {

			if (($pos = stripos($className, 'Controller')) !== false && strlen($className) > $pos + 10) {
				$component = 'com_'.strtolower(substr($className, 0, $pos));
				if ($component === 'com_cbcheckout') { $component = 'com_configbox'; }
				$fileName = strtolower(substr($className, $pos + 10)).'.php';
				$candidates = array(
					KenedoPlatform::p()->getComponentDir($component).'/controllers/'.$fileName,
					KenedoPlatform::p()->getDirCustomization().'/controllers/'.$fileName,
				);
				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						return true;
					}
				}
			}

			if (($pos = stripos($className, 'View')) !== false && strlen($className) > $pos + 4) {
				$component = 'com_'.strtolower(substr($className, 0, $pos));
				if ($component === 'com_cbcheckout') { $component = 'com_configbox'; }
				$viewName = strtolower(substr($className, $pos + 4));
				$candidates = array(
					KenedoPlatform::p()->getComponentDir($component).'/views/'.$viewName.'/view.html.php',
					KenedoPlatform::p()->getDirCustomization().'/views/'.$viewName.'/view.html.php',
				);
				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						return true;
					}
				}
			}
		}

		return false;
	}
	
	static function registerClass($className, $path) {
		$className = strtolower($className);
		if (is_file($path)) {
			self::$classes[$className] = $path;
			return true;
		}
		else {
			return false;
		}
	}
	
	static function getRegisteredClasses() {
		return self::$classes;
	}
	
	static function getRegisteredAutoloaders() {
		return spl_autoload_functions();
	}
	
}
