<?php

namespace Rovexo\CbxCore\Framework\Http;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;

use function base64_decode;
use function base64_encode;
use function method_exists;
use function preg_match;
use function preg_replace;
use function rtrim;
use function strpos;
use function strtr;

#[LegacyName('KLink')]
class Link {
	
	static public function getRoute($url, $encode = true, $secure = NULL) {

		$link = KenedoPlatform::p()->getRoute($url, $encode, $secure);
		return $link;

	}

	/**
	 * The address of a page for somebody other than the current session: an absolute URL that carries
	 * no session token. Use it wherever a link leaves the request it was built in - an assistant's
	 * tool answer, a mail, an invitation, a webhook payload, anything stored for later.
	 *
	 * getRoute() is for the page being rendered: on Magento it appends the session's form key
	 * (form_key/<k>/), which Magento's CSRF check requires on the storefront forms that post to those
	 * routes, and in the back office the admin secret key. Handed to somebody else, that key is the
	 * sender's CSRF secret.
	 *
	 * A platform answers it with getShareableRoute($url) (optional, looked up with method_exists;
	 * Magento has it). Without it: getRoute($url, false), made absolute on the site's base.
	 *
	 * Only for links that are followed by GET - a page, a document, a PDF. A form's action stays
	 * getRoute().
	 *
	 * @param string $url A link before routing (index.php?option=com_configbox&...)
	 * @return string An absolute URL, not HTML-encoded
	 */
	static public function getShareableRoute($url) {

		$platform = KenedoPlatform::p();

		if (method_exists($platform, 'getShareableRoute')) {
			$route = (string) $platform->getShareableRoute($url);
			if ($route !== '') {
				return $route;
			}
		}

		$route = (string) $platform->getRoute($url, false);

		if ($route === '' || preg_match('#^https?://#i', $route)) {
			return $route;
		}

		$base = rtrim((string) $platform->getUrlBase(), '/');
		$host = preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

		return ((strpos($route, '/') === 0) ? $host : $base.'/').$route;

	}

	static public function getEndpointUrl($controllerName, $taskName, $encode = false) {

		$link = KenedoPlatform::p()->getEndpointUrl($controllerName, $taskName, $encode);
		return $link;

	}
	
	static public function base64UrlEncode($input) {
		return strtr(base64_encode($input), '+/=', '-_,');
	}
	
	static public function base64UrlDecode($input) {
		return base64_decode(strtr($input, '-_,', '+/='));
	}
	
}