<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The storefront's icons, as inline SVG: they take the text colour (stroke: currentColor, see
 * .cb-icon in storefront.css) and need no icon font. Decorative - the control around an icon
 * carries the words (a visible label or aria-label), so every icon is aria-hidden.
 */
class ConfigboxStorefrontIconHelper {

	/**
	 * @var string[] Path data per icon, on a 20 x 20 grid
	 */
	protected static $paths = [
		'info' => '<circle cx="10" cy="10" r="8.5"/><path d="M10 9v5M10 6.2v.1"/>',
		'chevron-down' => '<path d="M4 7.5l6 6 6-6"/>',
		'chevron-left' => '<path d="M12.5 4l-6 6 6 6"/>',
		'chevron-right' => '<path d="M7.5 4l6 6-6 6"/>',
		'expand' => '<path d="M3.5 8V3.5H8M12 3.5h4.5V8M16.5 12v4.5H12M8 16.5H3.5V12"/>',
		'collapse' => '<path d="M8 3.5V8H3.5M16.5 8H12V3.5M12 16.5V12h4.5M3.5 12H8v4.5"/>',
		'send' => '<path d="M17 3l-5.2 14-3-5.8L3 8.2zM8.8 11.2L17 3"/>',
		'arrow-right' => '<path d="M3.5 10h13M11 4.5l5.5 5.5-5.5 5.5"/>',
		'search' => '<circle cx="9" cy="9" r="5.5"/><path d="M13 13l4 4"/>',
		'calendar' => '<rect x="3" y="4.5" width="14" height="12.5" rx="2"/><path d="M3 8.5h14M7 2.5v4M13 2.5v4"/>',
		'eyedropper' => '<path d="M12 4l4 4M10.5 5.5l4 4M11.5 6.5L5 13l-1 3 3-1 6.5-6.5"/>',
		'close' => '<path d="M5 5l10 10M15 5L5 15"/>',
		'chat' => '<path d="M3 4.5h14v9H9l-4 3v-3H3z"/>',
		'minus' => '<path d="M4.5 10h11"/>',
		'plus' => '<path d="M4.5 10h11M10 4.5v11"/>',
		'shield' => '<path d="M10 2.5l6 2.5v4.5c0 3.8-2.6 6.6-6 8-3.4-1.4-6-4.2-6-8V5z"/><path d="M7.2 10l2 2 3.6-3.8"/>',
		'lock' => '<rect x="4" y="9" width="12" height="8" rx="2"/><path d="M6.8 9V6.2a3.2 3.2 0 0 1 6.4 0V9"/>',
		'clock' => '<circle cx="10" cy="10" r="7.5"/><path d="M10 5.8V10l2.8 1.8"/>',
		'alert' => '<circle cx="10" cy="10" r="8.5"/><path d="M10 5.5v5.5M10 13.8v.1"/>',
		'warning' => '<path d="M10 3l8 14H2z"/><path d="M10 8v4M10 14.6v.1"/>',
		'exclamation' => '<path d="M10 4v7.5M10 15.5v.1"/>',
		'check' => '<path d="M4.5 10.5l3.5 3.5 7.5-8"/>',
		'pointer' => '<path d="M4.5 3.5l4.2 12.5 2-5.3 5.3-2z"/>',
		'download' => '<path d="M10 3v9.5M5.5 8.5L10 13l4.5-4.5M4 16.5h12"/>',
		'link' => '<path d="M8.3 11.7a3.2 3.2 0 0 0 4.6 0l3-3a3.2 3.2 0 0 0-4.6-4.6l-1 1M11.7 8.3a3.2 3.2 0 0 0-4.6 0l-3 3a3.2 3.2 0 0 0 4.6 4.6l1-1"/>',
		'pin' => '<path d="M10 17.5s-5-4.4-5-8.4a5 5 0 0 1 10 0c0 4-5 8.400-5 8.400z"/><circle cx="10" cy="9" r="1.700"/>',
		'truck' => '<path d="M2.500 5.500h9v8h-9zM11.500 8.500h3.300l2.700 2.700v2.300h-6z"/><circle cx="6" cy="15" r="1.500"/><circle cx="14.200" cy="15" r="1.500"/>',
		'store' => '<path d="M3.500 8.500l.800-4.500h11.400l.800 4.500M4.200 8.500V16h11.600V8.500M8.300 16v-4.200h3.400V16"/>',
		'mail' => '<path d="M3 5h14v10H3zM3 6l7 5 7-5"/>',
		'external' => '<path d="M11.500 4.500h4v4M15.500 4.500L9 11M9 6H5v9h9v-4"/>',
		'print' => '<path d="M6 7V3.5h8V7M6 14H4.5A1.5 1.5 0 0 1 3 12.5v-4A1.5 1.5 0 0 1 4.5 7h11A1.5 1.5 0 0 1 17 8.5v4a1.5 1.5 0 0 1-1.5 1.5H14"/><rect x="6" y="11.5" width="8" height="5" rx=".5"/>',
	];

	/**
	 * @param string $name One of the keys of $paths
	 * @return string The <svg> element
	 */
	public static function get($name) {
		return '<svg class="cb-icon" viewBox="0 0 20 20" aria-hidden="true" focusable="false">'.self::$paths[$name].'</svg>';
	}

	/**
	 * The check mark of a selected tile: a filled circle in the accent colour (storefront.css,
	 * .cb-tile-check), shown only while the tile's input is checked.
	 * @return string
	 */
	public static function getTileCheck() {
		return '<svg class="cb-tile-check" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="10"/><path d="M5.5 10.2l3 3 6-6.4"/></svg>';
	}

}
