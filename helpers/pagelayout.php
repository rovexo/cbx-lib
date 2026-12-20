<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The configurator page's layout: where the product picture, the selections overview and the
 * questions go, per screen size. A product picks one (`page_layout` on the product), the store has a
 * default (`page_layout` in Settings), and the standard preset applies when neither says anything.
 *
 * THE BLOCKS. `visualization` (the picture or the 3D view), `overview` (the selections with their
 * prices) and `configurator` (the page heading, its steps and the questions). The configurator is
 * always shown. The price bar is not a block: it stays at the bottom of the viewport.
 *
 * THE SCREEN SIZES. `desktop` from 992 px, `tablet` 768 to 991 px, `phone` below 768 px. On desktop and
 * tablet each block goes into a place - `top` (full width, above the columns), `left` or `right` - in
 * the order of the list, and the left column is 3 to 9 of the 12-column grid wide (the right one takes
 * the rest). A phone is one column: only the order and what shows apply.
 *
 * THE STORED VALUE (JSON). A preset is stored by its name alone, so a better preset reaches every
 * product that uses it: `{"preset":"standard"}`. Only `custom` carries the arrangement:
 *
 *     {"preset":"custom",
 *      "desktop":{"left":7,"blocks":[{"block":"visualization","place":"left","visible":true}, ...]},
 *      "tablet": {"left":7,"blocks":[...]},
 *      "phone":  {"blocks":[{"block":"visualization","visible":true}, ...]}}
 *
 * On a product, '' (or NULL, or `{"preset":"default"}`) means "the store's default". Whatever is
 * stored is normalised on the way in and again on the way out (normalize()): unknown keys go, each
 * block appears once, the configurator is visible, a width outside 3-9 becomes 7 - a broken value
 * shows the standard layout rather than a broken page.
 *
 * RENDERING (views/configuratorpage/tmpl/default.php) - BOOTSTRAP 5 COLUMNS. The container is a `.row`;
 * the blocks sit in up to three areas - top, left, right, arranged as on DESKTOP - and each area is a
 * column: `col-12`, `col-lg-N` for a desktop side column, `col-md-N` for a tablet's; in it, each block
 * in a column div of its own. A tablet whose arrangement fits the same areas uses them too; one that
 * does not is "flat": the areas dissolve (display: contents) and the blocks' columns are the row's, with `col-md-N` / `order-md-N` /
 * `offset-md-N` of their own (getFlatTabletClasses()). A phone is one column: the areas always
 * dissolve there and `order-N` puts the blocks in the phone's order. Hidden is `d-none` /
 * `d-md-none` / `d-lg-none`; a block hidden at every size is not rendered at all. Only an area
 * beside another one (a split) and holding no questions is sticky - the questions' own column never
 * is, so whatever scrolls a question into view scrolls the page.
 *
 * READING ORDER. The DOM is what a keyboard and a screen reader follow, so the questions come before
 * the overview: the area with the questions is rendered before the other side's area (getAreas()),
 * and `order-*` classes give back the visual order only where it differs - the standard preset's
 * questions are on the right, so its DOM reads heading, steps, questions, picture, overview.
 *
 * @see views/configuratorpage/tmpl/default.php
 * @see assets/css/configurator.css (Layout)
 * @see external/kenedo/properties/pagelayout.php (the admin field)
 */
class ConfigboxPageLayout {

	const BLOCKS = array('visualization', 'overview', 'configurator');
	const PLACES = array('top', 'left', 'right');
	const BREAKPOINTS = array('desktop', 'tablet', 'phone');

	/** On a product: use the store's default layout */
	const PRESET_STORE_DEFAULT = 'default';
	const PRESET_CUSTOM = 'custom';
	const PRESET_STANDARD = 'standard';

	const MIN_LEFT = 3;
	const MAX_LEFT = 9;

	/** @var array The normalised layout, every breakpoint expanded */
	protected $layout;

	/** @var string[][] Area => the rendered blocks in it, in order */
	protected $areas;

	/** @var bool Whether the tablet uses the desktop's areas (false: flat - the blocks' columns are the row's) */
	protected $tabletUsesAreas;

	/**
	 * @param array $layout A normalised, expanded layout (never the store default)
	 */
	protected function __construct(array $layout) {
		$this->layout = $layout;
		$this->areas = $this->buildAreas();
		$this->tabletUsesAreas = $this->tabletFitsAreas();
	}

	/**
	 * The layout a product's configurator page uses: the product's own, else the store's default, else
	 * the standard preset.
	 *
	 * @param object|null $product A product record (ConfigboxProductData), or NULL for the store's default
	 * @return ConfigboxPageLayout
	 */
	public static function forProduct($product) {

		$own = self::normalize(($product && isset($product->page_layout)) ? $product->page_layout : '', true);

		if ($own['preset'] !== self::PRESET_STORE_DEFAULT) {
			return new self(self::expand($own));
		}

		return new self(self::expand(self::getStoreDefault()));

	}

	/**
	 * The store's default layout (Settings), normalised - never "store default" itself.
	 * @return array
	 */
	public static function getStoreDefault() {
		return self::normalize(CbSettings::getInstance()->get('page_layout'), false);
	}

	/**
	 * The presets, by name, in the order the admin offers them. Each is fully expanded.
	 * @return array[]
	 */
	public static function getPresets() {

		$block = function($block, $place, $visible = true) {
			return array('block' => $block, 'place' => $place, 'visible' => $visible);
		};
		$phone = function(array $order, array $hidden = array()) {
			$blocks = array();
			foreach ($order as $name) {
				$blocks[] = array('block' => $name, 'visible' => !in_array($name, $hidden, true));
			}
			return array('blocks' => $blocks);
		};

		$standardPhone = $phone(array('visualization', 'configurator', 'overview'));

		return array(
			// The picture and the overview together in the left column, the questions on the right. A
			// tablet's right column would be too narrow for the questions: the picture goes across the
			// top there, the questions and the overview side by side below it.
			'standard' => array(
				'preset' => 'standard',
				'desktop' => array('left' => 7, 'blocks' => array($block('visualization', 'left'), $block('overview', 'left'), $block('configurator', 'right'))),
				'tablet' => array('left' => 7, 'blocks' => array($block('visualization', 'top'), $block('configurator', 'left'), $block('overview', 'right'))),
				'phone' => $standardPhone,
			),
			// The same, mirrored
			'configurator-left' => array(
				'preset' => 'configurator-left',
				'desktop' => array('left' => 5, 'blocks' => array($block('configurator', 'left'), $block('visualization', 'right'), $block('overview', 'right'))),
				'tablet' => array('left' => 5, 'blocks' => array($block('configurator', 'left'), $block('visualization', 'right'), $block('overview', 'right'))),
				'phone' => $standardPhone,
			),
			// A wide picture across the page, the questions and the overview in two columns below
			'picture-top' => array(
				'preset' => 'picture-top',
				'desktop' => array('left' => 8, 'blocks' => array($block('visualization', 'top'), $block('configurator', 'left'), $block('overview', 'right'))),
				'tablet' => array('left' => 7, 'blocks' => array($block('visualization', 'top'), $block('configurator', 'left'), $block('overview', 'right'))),
				'phone' => $standardPhone,
			),
			// Everything in one column, at every size
			'one-column' => array(
				'preset' => 'one-column',
				'desktop' => array('left' => 7, 'blocks' => array($block('visualization', 'top'), $block('configurator', 'top'), $block('overview', 'top'))),
				'tablet' => array('left' => 7, 'blocks' => array($block('visualization', 'top'), $block('configurator', 'top'), $block('overview', 'top'))),
				'phone' => $standardPhone,
			),
			// For a product without a picture worth showing
			'no-picture' => array(
				'preset' => 'no-picture',
				'desktop' => array('left' => 8, 'blocks' => array($block('configurator', 'left'), $block('overview', 'right'), $block('visualization', 'left', false))),
				'tablet' => array('left' => 7, 'blocks' => array($block('configurator', 'left'), $block('overview', 'right'), $block('visualization', 'left', false))),
				'phone' => $phone(array('configurator', 'overview', 'visualization'), array('visualization')),
			),
		);

	}

	/**
	 * The admin's names for the presets, by preset name, custom last. Without the store default -
	 * the product form adds that itself.
	 * @return string[]
	 */
	public static function getPresetLabels() {
		return array(
			'standard' => KText::_('PAGE_LAYOUT_PRESET_STANDARD', 'Picture and overview left, questions right'),
			'configurator-left' => KText::_('PAGE_LAYOUT_PRESET_CONFIGURATOR_LEFT', 'Questions left, picture and overview right'),
			'picture-top' => KText::_('PAGE_LAYOUT_PRESET_PICTURE_TOP', 'Picture across the top, questions and overview below'),
			'one-column' => KText::_('PAGE_LAYOUT_PRESET_ONE_COLUMN', 'One column: picture, questions, overview'),
			'no-picture' => KText::_('PAGE_LAYOUT_PRESET_NO_PICTURE', 'Questions and overview, no picture'),
			'custom' => KText::_('PAGE_LAYOUT_PRESET_CUSTOM', 'Custom'),
		);
	}

	/**
	 * Any value to a valid layout. A preset comes back as {preset} alone (expand() fills it in), custom
	 * with all three breakpoints complete; on a product an empty value is {preset: 'default'}.
	 *
	 * @param mixed $value A JSON string, a decoded array or object, '' or NULL
	 * @param bool $allowStoreDefault TRUE for a product (may say "the store's default"), FALSE for the store
	 * @return array
	 */
	public static function normalize($value, $allowStoreDefault) {

		$fallback = array('preset' => $allowStoreDefault ? self::PRESET_STORE_DEFAULT : self::PRESET_STANDARD);

		if (is_object($value)) {
			$value = json_decode(json_encode($value), true);
		}

		if (is_string($value)) {
			if (trim($value) === '') {
				return $fallback;
			}
			$decoded = json_decode($value, true);
			if (!is_array($decoded)) {
				KLog::log('Page layout: not valid JSON, the '.$fallback['preset'].' layout is used instead. Value: '.$value, 'warning');
				return $fallback;
			}
			$value = $decoded;
		}

		if (!is_array($value)) {
			return $fallback;
		}

		$preset = isset($value['preset']) && is_string($value['preset']) ? $value['preset'] : '';

		if ($preset === self::PRESET_STORE_DEFAULT) {
			return $fallback;
		}

		if (isset(self::getPresets()[$preset])) {
			return array('preset' => $preset);
		}

		if ($preset !== self::PRESET_CUSTOM) {
			if ($preset !== '') {
				KLog::log('Page layout: unknown preset "'.$preset.'", the '.$fallback['preset'].' layout is used instead.', 'warning');
			}
			return $fallback;
		}

		$standard = self::getPresets()[self::PRESET_STANDARD];

		return array(
			'preset' => self::PRESET_CUSTOM,
			'desktop' => self::normalizeColumns(isset($value['desktop']) ? $value['desktop'] : null, $standard['desktop']),
			'tablet' => self::normalizeColumns(isset($value['tablet']) ? $value['tablet'] : null, $standard['tablet']),
			'phone' => self::normalizePhone(isset($value['phone']) ? $value['phone'] : null, $standard['phone']),
		);

	}

	/**
	 * The value as it goes into the column: '' for the store's default, else compact JSON.
	 *
	 * @param mixed $value
	 * @param bool $allowStoreDefault
	 * @return string
	 */
	public static function encodeForStorage($value, $allowStoreDefault) {

		$layout = self::normalize($value, $allowStoreDefault);

		if ($layout['preset'] === self::PRESET_STORE_DEFAULT) {
			return '';
		}

		return json_encode($layout, JSON_UNESCAPED_SLASHES);

	}

	/**
	 * The column widths as the admin reads them: percentages of the row, while the layout stores the
	 * left column in twelfths. The text's two %s are the left and the right share, in that order -
	 * replaced one after the other, not by sprintf, so a pattern may hold a literal % ("Sol %%s" in
	 * Turkish puts the sign first). configbox/properties/pageLayout does the same in the browser.
	 *
	 * @param string $pattern e.g. 'Left %s % · right %s %'
	 * @param int $left The left column, 3 to 9 of 12
	 * @return string e.g. 'Left 58 % · right 42 %'
	 */
	public static function getWidthsText($pattern, $left) {
		$leftPercent = (int) round(intval($left) * 100 / 12);
		$text = preg_replace('/%s/', (string) $leftPercent, $pattern, 1);
		return preg_replace('/%s/', (string) (100 - $leftPercent), $text, 1);
	}

	/**
	 * A normalised layout with a preset's arrangement filled in.
	 * @param array $layout
	 * @return array
	 */
	public static function expand(array $layout) {

		$presets = self::getPresets();

		if (isset($presets[$layout['preset']])) {
			return $presets[$layout['preset']];
		}

		if ($layout['preset'] === self::PRESET_CUSTOM) {
			return $layout;
		}

		return $presets[self::PRESET_STANDARD];

	}

	/**
	 * @param mixed $value
	 * @param array $fallback
	 * @return array {left, blocks: [{block, place, visible}]}
	 */
	protected static function normalizeColumns($value, array $fallback) {

		if (!is_array($value)) {
			return $fallback;
		}

		$left = isset($value['left']) && is_numeric($value['left']) ? (int) $value['left'] : $fallback['left'];
		if ($left < self::MIN_LEFT || $left > self::MAX_LEFT) {
			$left = $fallback['left'];
		}

		$blocks = array();
		$seen = array();

		foreach ((isset($value['blocks']) && is_array($value['blocks'])) ? $value['blocks'] : array() as $entry) {

			if (!is_array($entry) || !isset($entry['block']) || !in_array($entry['block'], self::BLOCKS, true) || isset($seen[$entry['block']])) {
				continue;
			}

			$place = (isset($entry['place']) && in_array($entry['place'], self::PLACES, true)) ? $entry['place'] : self::getFallbackEntry($fallback['blocks'], $entry['block'])['place'];
			$visible = ($entry['block'] === 'configurator') ? true : !empty($entry['visible']);

			$blocks[] = array('block' => $entry['block'], 'place' => $place, 'visible' => $visible);
			$seen[$entry['block']] = true;
		}

		// A block the value does not mention comes in where the fallback has it
		foreach ($fallback['blocks'] as $entry) {
			if (!isset($seen[$entry['block']])) {
				$blocks[] = $entry;
			}
		}

		return array('left' => $left, 'blocks' => $blocks);

	}

	/**
	 * @param mixed $value
	 * @param array $fallback
	 * @return array {blocks: [{block, visible}]}
	 */
	protected static function normalizePhone($value, array $fallback) {

		if (!is_array($value)) {
			return $fallback;
		}

		$blocks = array();
		$seen = array();

		foreach ((isset($value['blocks']) && is_array($value['blocks'])) ? $value['blocks'] : array() as $entry) {

			if (!is_array($entry) || !isset($entry['block']) || !in_array($entry['block'], self::BLOCKS, true) || isset($seen[$entry['block']])) {
				continue;
			}

			$blocks[] = array('block' => $entry['block'], 'visible' => ($entry['block'] === 'configurator') ? true : !empty($entry['visible']));
			$seen[$entry['block']] = true;
		}

		foreach ($fallback['blocks'] as $entry) {
			if (!isset($seen[$entry['block']])) {
				$blocks[] = $entry;
			}
		}

		return array('blocks' => $blocks);

	}

	protected static function getFallbackEntry(array $blocks, $name) {
		foreach ($blocks as $entry) {
			if ($entry['block'] === $name) {
				return $entry;
			}
		}
		return array('block' => $name, 'place' => 'top', 'visible' => true);
	}

	/**
	 * The expanded layout (preset name and all three breakpoints)
	 * @return array
	 */
	public function toArray() {
		return $this->layout;
	}

	/**
	 * @return string The preset's name, or 'custom'
	 */
	public function getPresetName() {
		return $this->layout['preset'];
	}

	/**
	 * Whether a block shows at any screen size - and so is rendered at all.
	 * @param string $block visualization, overview or configurator
	 * @return bool
	 */
	public function showsBlock($block) {
		foreach (self::BREAKPOINTS as $breakpoint) {
			if ($this->showsBlockAt($block, $breakpoint)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $block
	 * @param string $breakpoint desktop, tablet or phone
	 * @return bool
	 */
	public function showsBlockAt($block, $breakpoint) {
		foreach ($this->layout[$breakpoint]['blocks'] as $entry) {
			if ($entry['block'] === $block) {
				return $entry['visible'];
			}
		}
		return false;
	}

	/**
	 * The areas the page template renders, with the blocks in each, in DOM order: the desktop's places
	 * and order, only blocks shown at some size, only areas with a block - the top area first, then
	 * the side holding the questions, so they come before the other side's blocks in the reading order
	 * (getAreaClasses() puts a left area back on the left).
	 *
	 * @return string[][] e.g. ['right' => ['configurator'], 'left' => ['visualization', 'overview']]
	 */
	public function getAreas() {
		return $this->areas;
	}

	protected function buildAreas() {

		$areas = array();

		foreach (self::PLACES as $place) {
			foreach ($this->layout['desktop']['blocks'] as $entry) {
				if ($entry['place'] === $place && $this->showsBlock($entry['block'])) {
					$areas[$place][] = $entry['block'];
				}
			}
		}

		if (isset($areas['left'], $areas['right']) && in_array('configurator', $areas['right'], true)) {
			$left = $areas['left'];
			unset($areas['left']);
			$areas['left'] = $left;
		}

		return $areas;

	}

	/**
	 * Whether the left area comes after the right one in the DOM (the questions are on the right).
	 * @return bool
	 */
	protected function rightAreaFirst() {
		$places = array_keys($this->areas);
		return isset($this->areas['left'], $this->areas['right']) && array_search('right', $places, true) < array_search('left', $places, true);
	}

	/**
	 * The rendered blocks in DOM order.
	 * @return string[]
	 */
	protected function getBlocksInDomOrder() {
		$blocks = array();
		foreach ($this->areas as $areaBlocks) {
			$blocks = array_merge($blocks, $areaBlocks);
		}
		return $blocks;
	}

	/**
	 * The blocks shown at a breakpoint by place, in order.
	 * @param string $breakpoint desktop or tablet
	 * @return string[][] place => blocks (all three places, maybe empty)
	 */
	protected function getVisibleByPlace($breakpoint) {

		$byPlace = array('top' => array(), 'left' => array(), 'right' => array());

		foreach ($this->layout[$breakpoint]['blocks'] as $entry) {
			if ($entry['visible']) {
				$byPlace[$entry['place']][] = $entry['block'];
			}
		}

		return $byPlace;

	}

	/**
	 * Two columns at this breakpoint: something shows on the left AND on the right. Otherwise the
	 * blocks stack in one column - top first, then left, then right.
	 *
	 * @param string $breakpoint desktop or tablet
	 * @return bool
	 */
	public function isSplit($breakpoint) {
		$byPlace = $this->getVisibleByPlace($breakpoint);
		return (count($byPlace['left']) > 0 && count($byPlace['right']) > 0);
	}

	/**
	 * Whether the tablet's arrangement fits the desktop's areas: in every place, the blocks the tablet
	 * shows there are those of the area, in the area's order.
	 * @return bool
	 */
	protected function tabletFitsAreas() {

		$tablet = $this->getVisibleByPlace('tablet');

		foreach (self::PLACES as $place) {

			$inArea = array();
			foreach (isset($this->areas[$place]) ? $this->areas[$place] : array() as $block) {
				if ($this->showsBlockAt($block, 'tablet')) {
					$inArea[] = $block;
				}
			}

			if ($inArea !== $tablet[$place]) {
				return false;
			}
		}

		return true;

	}

	/**
	 * Whether an empty space can show between two blocks on a tablet: the columns hold other blocks than the
	 * desktop's (so the blocks wrap line by line, see getFlatTabletClasses()) and two of them are under each
	 * other beside a third - the second then starts below the taller one of the first line. The admin's
	 * editor says so (configbox/properties/pageLayout has the same rule for the browser).
	 *
	 * @param array $layout An expanded layout
	 * @return bool
	 */
	public static function canLeaveTabletGap(array $layout) {
		$page = new self($layout);
		$byPlace = $page->getVisibleByPlace('tablet');
		return $page->tabletUsesAreas == false && $page->isSplit('tablet') && count($byPlace['left']) + count($byPlace['right']) > 2;
	}

	/**
	 * The classes of the layout's container (.cb-configurator): a Bootstrap row, its columns top-aligned
	 * (a sticky column must not be stretched to the row's height, or it has no room to travel), and
	 * what configurator.css keys on - where two columns stand side by side (the sticky column), and
	 * whether the tablet is "flat".
	 * @return string
	 */
	public function getContainerClasses() {

		$classes = array('cb-configurator', 'cb-layout', 'cb-layout-preset-'.$this->layout['preset'], 'row', 'align-items-start');

		foreach (array('desktop', 'tablet') as $breakpoint) {
			if ($this->isSplit($breakpoint)) {
				$classes[] = 'cb-layout-'.$breakpoint.'-split';
			}
		}

		if ($this->tabletUsesAreas == false) {
			$classes[] = 'cb-layout-tablet-flat';
		}

		return implode(' ', $classes);

	}

	/**
	 * The classes of an area (top, left or right): a Bootstrap column - full width on a phone (where the
	 * areas dissolve anyway, see configurator.css), col-md-N on a tablet that uses the areas, col-lg-N
	 * on a desktop - hidden where none of its blocks shows, and sticky beside the questions.
	 *
	 * @param string $area
	 * @return string
	 */
	public function getAreaClasses($area) {

		$classes = array('cb-layout-area', 'cb-layout-area-'.$area, 'col-12');
		$blocks = isset($this->areas[$area]) ? $this->areas[$area] : array();

		$shownAt = function($breakpoint) use ($blocks) {
			foreach ($blocks as $block) {
				if ($this->showsBlockAt($block, $breakpoint)) {
					return true;
				}
			}
			return false;
		};

		// A flat tablet arranges the blocks, not the areas (they dissolve there)
		if ($this->tabletUsesAreas) {
			if ($shownAt('tablet')) {
				$classes[] = $this->getColumnClass($area, 'tablet', 'md');
			}
			else {
				$classes[] = 'd-md-none';
			}
		}

		if ($shownAt('desktop')) {
			$desktopColumn = $this->getColumnClass($area, 'desktop', 'lg');
			// Full width on a desktop after a tablet's side column: col-md-N would outlast the tablet
			if ($desktopColumn === '' && $this->tabletUsesAreas && $this->getColumnClass($area, 'tablet', 'md') !== '') {
				$desktopColumn = 'col-lg-12';
			}
			$classes[] = $desktopColumn;
			// The area is a flex column from 768 px up (configurator.css); d-md-none would outlast the tablet
			if ($this->tabletUsesAreas && !$shownAt('tablet')) {
				$classes[] = 'd-lg-flex';
			}
		}
		else {
			$classes[] = 'd-lg-none';
		}

		// The questions' area is first in the DOM (reading order); the side areas go back to their
		// places. From 768 px up where the tablet uses the areas, else on a desktop only (a flat tablet
		// orders the blocks, getBlockClasses()); the top area keeps order 0, before both.
		if ($area !== 'top' && $this->rightAreaFirst()) {
			$classes[] = 'order-'.($this->tabletUsesAreas ? 'md' : 'lg').'-'.(($area === 'left') ? 1 : 2);
		}

		// Beside the questions and without them: it stays in view while they scroll (where split)
		if ($area !== 'top' && !in_array('configurator', $blocks, true)) {
			$classes[] = 'cb-layout-sticky';
			// The name part A gave the picture-and-overview column; customisations style it
			$classes[] = 'cb-configurator-aside';
		}

		return implode(' ', array_filter($classes));

	}

	/**
	 * The column class of a place at a breakpoint: col-<infix>-N for a side column of a split, '' for
	 * a full-width one (col-12 already says so).
	 *
	 * @param string $place top, left or right
	 * @param string $breakpoint desktop or tablet
	 * @param string $infix lg or md
	 * @return string
	 */
	protected function getColumnClass($place, $breakpoint, $infix) {

		if ($place === 'top' || !$this->isSplit($breakpoint)) {
			return '';
		}

		$left = intval($this->layout[$breakpoint]['left']);

		return 'col-'.$infix.'-'.(($place === 'left') ? $left : 12 - $left);

	}

	/**
	 * The classes of a block's column (the element default.php wraps each block in): Bootstrap's - its
	 * order on a phone (the areas dissolve there, so the blocks' columns are the row's), its width on a
	 * flat tablet, d-*-none where it is hidden - and cb-layout-wide-<size> where it spans the page's
	 * full width. A column of its own, so Bootstrap's classes never meet the block's own styles (the
	 * overview's card padding, the questions' flex column).
	 *
	 * @param string $block
	 * @return string
	 */
	public function getBlockClasses($block) {

		$classes = array('cb-layout-block', 'cb-layout-block-'.$block, 'col-12');

		// A phone's order, where it differs from the DOM's (the areas dissolve there)
		$phoneOrder = $this->getPhoneOrder();
		if ($phoneOrder) {
			$classes[] = 'order-'.(array_search($block, $phoneOrder, true) + 1);
		}

		$tabletOrdered = false;

		if ($this->tabletUsesAreas == false) {
			$flat = $this->getFlatTabletClasses($block);
			$classes = array_merge($classes, $flat);
			// Back inside its area on a desktop, the full width of it, in the area's order
			foreach ($flat as $class) {
				if (strpos($class, 'col-md-') === 0) {
					$classes[] = 'col-lg-12';
				}
				if (strpos($class, 'offset-md-') === 0) {
					$classes[] = 'offset-lg-0';
				}
				if (strpos($class, 'order-md-') === 0) {
					$tabletOrdered = true;
					$classes[] = 'order-lg-0';
				}
			}
		}

		// Inside its area, in the area's order: the phone's order ends at 768 px
		if ($phoneOrder && $tabletOrdered == false) {
			$classes[] = 'order-md-0';
		}

		// Hidden where the layout says so, and shown again (a div: block) from the next size up
		$infixes = array('phone' => '', 'tablet' => 'md-', 'desktop' => 'lg-');
		$hiddenBefore = false;
		foreach ($infixes as $breakpoint => $infix) {
			if ($this->showsBlockAt($block, $breakpoint) == false) {
				$classes[] = 'd-'.$infix.'none';
				$hiddenBefore = true;
			}
			elseif ($hiddenBefore) {
				$classes[] = 'd-'.$infix.'block';
				$hiddenBefore = false;
			}
		}

		foreach (array('desktop', 'tablet') as $breakpoint) {
			if ($this->isWideAt($block, $breakpoint)) {
				$classes[] = 'cb-layout-wide-'.$breakpoint;
			}
		}

		return implode(' ', array_filter($classes));

	}

	/**
	 * The rendered blocks in a phone's order - the shown ones first, as the layout lists them - or an
	 * empty array where that is the DOM order already (no order classes needed).
	 * @return string[]
	 */
	protected function getPhoneOrder() {

		$rendered = $this->getBlocksInDomOrder();
		$order = array();
		foreach ($this->layout['phone']['blocks'] as $entry) {
			if (in_array($entry['block'], $rendered, true)) {
				$order[] = $entry['block'];
			}
		}

		return ($order === $rendered) ? array() : $order;

	}

	/**
	 * Whether a block spans the page's full width at a breakpoint: on top, or in a layout of one column.
	 *
	 * @param string $block
	 * @param string $breakpoint desktop or tablet
	 * @return bool
	 */
	public function isWideAt($block, $breakpoint) {

		foreach ($this->layout[$breakpoint]['blocks'] as $entry) {
			if ($entry['block'] === $block) {
				return $entry['visible'] && ($entry['place'] === 'top' || !$this->isSplit($breakpoint));
			}
		}

		return false;

	}

	/**
	 * A block's column on a tablet arranged unlike the desktop. The areas dissolve there, the blocks
	 * are the row's columns and wrap in this order: the full-width ones first, then the side columns
	 * line by line - the first block on the left beside the first on the right, then the second ones,
	 * and so on. A right-hand block without a left-hand partner on its line keeps to the right
	 * (offset). Without a split, one block under the other: top, left, right. order-md-N only where
	 * that order is not the DOM's. The one block on a side without the questions, beside them, stays
	 * in view while they scroll (cb-layout-tablet-sticky), as a sticky area does.
	 *
	 * @param string $block
	 * @return string[]
	 */
	protected function getFlatTabletClasses($block) {

		$byPlace = $this->getVisibleByPlace('tablet');
		$split = $this->isSplit('tablet');
		$left = intval($this->layout['tablet']['left']);

		$sequence = array();

		if ($split) {
			foreach ($byPlace['top'] as $name) {
				$sequence[$name] = array();
			}
			$lines = max(count($byPlace['left']), count($byPlace['right']));
			for ($i = 0; $i < $lines; $i++) {
				if (isset($byPlace['left'][$i])) {
					$sequence[$byPlace['left'][$i]] = array('col-md-'.$left);
				}
				if (isset($byPlace['right'][$i])) {
					$sequence[$byPlace['right'][$i]] = isset($byPlace['left'][$i]) ? array('col-md-'.(12 - $left)) : array('col-md-'.(12 - $left), 'offset-md-'.$left);
				}
			}
		}
		else {
			foreach (array_merge($byPlace['top'], $byPlace['left'], $byPlace['right']) as $name) {
				$sequence[$name] = array();
			}
		}

		if (!isset($sequence[$block])) {
			// Hidden on a tablet (d-md-none)
			return array();
		}

		$classes = $sequence[$block];

		$shown = array_keys($sequence);
		$domOrder = array_values(array_intersect($this->getBlocksInDomOrder(), $shown));
		if ($shown !== $domOrder) {
			$classes[] = 'order-md-'.(array_search($block, $shown, true) + 1);
		}

		if ($split) {
			foreach (array('left' => 'right', 'right' => 'left') as $side => $otherSide) {
				if ($byPlace[$side] === array($block) && in_array('configurator', $byPlace[$otherSide], true)) {
					$classes[] = 'cb-layout-tablet-sticky';
				}
			}
		}

		return $classes;

	}

}
