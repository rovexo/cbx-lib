<?php
class KenedoAutoload {
	
	static public $classes;
	
	static function loadClass($className) {

		$classNameLower = strtolower($className);

		if (isset(self::$classes[$classNameLower])) {
			require_once(self::$classes[$classNameLower]);
			return true;
		}

		// A namespaced class is never found by the rules below: they cut an old name (ConfigboxModelFoo) at
		// "Model", "Controller" or "View", and a namespace has those words in other places. Such a class
		// says its short name itself (Rovexo\CbxCore\Framework\Mvc\ClassNames) and is loaded by
		// Rovexo\CbxCore\Framework\Autoloader or by the host.
		if (strpos($className, '\\') !== false) {
			return false;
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

				if (self::isOldFileOfMovedClass('model', $component, substr($modelFileName, 0, -4))) {
					unset($candidates[0]);
				}

				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						self::noteClassFile('model', $path, $className);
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
		// Customization dir wins. (The shipped types are classes in src/Framework/Properties/Types now: their old
		// names are answered by Rovexo\CbxCore\Framework\Autoloader, which asks the store's folder first as
		// well. What is left here are a store's own types.)
		if (stripos($className, 'KenedoProperty') === 0 && strlen($className) > strlen('KenedoProperty')) {

			$type = substr($className, strlen('KenedoProperty'));
			$fileName = strtolower($type).'.php';

			if (class_exists('KenedoPlatform', false)) {
				$candidates = array(
					KenedoPlatform::p()->getDirCustomization().'/properties/'.$fileName,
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
				if (self::isOldFileOfMovedClass('controller', $component, substr($fileName, 0, -4))) {
					unset($candidates[0]);
				}
				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						self::noteClassFile('controller', $path, $className);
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
				if (self::isOldFileOfMovedClass('view', $component, $viewName)) {
					unset($candidates[0]);
				}
				foreach ($candidates as $path) {
					if (is_file($path)) {
						require_once($path);
						self::noteClassFile('view', $path, $className);
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * A controller, model or view class file was loaded by the rules above. One from the store's customization
	 * folder is a class of the old kind: it goes on working, and gets a line in configbox_deprecated.log once a
	 * day. The component's own files are passed over.
	 *
	 * @param string $kind controller, model or view
	 * @param string $path The file that was loaded
	 * @param string $className The class it was loaded for
	 * @see \Rovexo\CbxCore\Framework\Compat\OldStyleUse::noteClassFile()
	 */
	protected static function noteClassFile($kind, $path, $className) {

		try {
			\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Compat\OldStyleUse::class)->noteClassFile($kind, (string) $path, (string) $className);
		}
		catch (\Throwable $e) {
			// Never in the way of loading a class
		}

	}
	
	/**
	 * The component's controllers, models and view classes are under src/ (compat/mvc-map.php names them) and are
	 * found by Rovexo\CbxCore\Framework\Autoloader, which is asked before this loader. Their old files
	 * (controllers/<short name>.php, models/<short name>.php, views/<short name>/view.html.php) are gone. A file
	 * that is at such a path all the same was left behind by an update - it declares the class as it was before -
	 * and is never loaded: the rules above then look in the store's folder only.
	 *
	 * @param string $kind controller, model or view
	 * @param string $component com_configbox
	 * @param string $shortName The short name the rule cut out of the class name
	 * @return bool
	 */
	protected static function isOldFileOfMovedClass($kind, $component, $shortName) {

		if ($component !== 'com_configbox' || !class_exists('Rovexo\\CbxCore\\Cbx')) {
			return false;
		}

		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->isMoved($kind, $shortName);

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
