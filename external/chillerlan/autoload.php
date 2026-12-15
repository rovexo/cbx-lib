<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Loader for the vendored chillerlan packages (php-qrcode 5.0.5 + php-settings-container 3.3.0).
 *
 * Vendored, not composered: the component runs INSIDE four host applications (Joomla, WordPress,
 * Magento 2, standalone), and a component-level composer vendor/ would put a second autoloader and
 * potentially a second copy of a host-shipped package into the same process — Magento for one
 * ships QR libraries of its own. A hand-registered namespace map keeps the dependency explicit,
 * collision-visible, and inert until something actually renders a QR code. Composer served at
 * FETCH time (these trees are the upstream release tarballs, versions pinned by the composer.json
 * files kept alongside); it is not a runtime dependency of the product.
 *
 * Licensing: php-qrcode is MIT with the QR-Code-implementation portions under Apache-2.0 (see
 * LICENSE-MIT, LICENSE-ASL-2.0 and NOTICE in php-qrcode/); php-settings-container is MIT. All
 * three files ship with the component.
 *
 * class_exists BEFORE registering: if the HOST already loaded these namespaces (a Magento module,
 * another extension), its copy wins and ours stays dormant — one copy per process, always.
 */
function configboxChillerlanAutoload() {

	static $registered = false;

	if ($registered) {
		return;
	}
	$registered = true;

	$map = array(
		'chillerlan\\QRCode\\'   => __DIR__.'/php-qrcode/src/',
		'chillerlan\\Settings\\' => __DIR__.'/php-settings-container/src/',
	);

	spl_autoload_register(function ($className) use ($map) {
		foreach ($map as $prefix => $dir) {
			if (strpos($className, $prefix) === 0) {
				$file = $dir.str_replace('\\', '/', substr($className, strlen($prefix))).'.php';
				if (is_file($file)) {
					require_once($file);
				}
				return;
			}
		}
	});

}
