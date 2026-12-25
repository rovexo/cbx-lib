<?php
defined('CB_VALID_ENTRY') or die();

/**
 * EXAMPLE - copy to visualization_renderers/my_shelf.php in your customization folder. The file name, the class name and
 * getKey() belong together: my_shelf / CustomVisualizationRendererMyShelf / 'my_shelf'.
 *
 * Draws a shelf to measure, in plain PHP and without any other program: a 3D model customers can turn around, and a PNG
 * picture of the same shelf for the cart, the order and the PDFs. It reads questions of the product by their internal
 * names: the width, height and depth in millimetres (entered, or as the SKU of the chosen answer), and the colour, whose
 * answers have the SKUs in COLOURS. Two more if the product has them: the number of shelves, and the back panel, which is
 * left out for the answer with the SKU NONE.
 *
 * On the product form choose the visualization "Generated image" and "Shelf (example)" as the one who makes it.
 *
 * Guide: docs/customization/com_configbox_visualization_renderers.md
 */
class CustomVisualizationRendererMyShelf extends ConfigboxVisualizationRenderer {

	/** Answer SKU => red, green, blue */
	const COLOURS = array(
		'OAK'   => array(196, 160, 112),
		'WHITE' => array(240, 240, 236),
		'BLACK' => array(52, 52, 56),
		'GREEN' => array(92, 128, 104),
		'RAL3000' => array(167, 41, 32),
		'RAL5010' => array(0, 79, 124),
		'RAL7035' => array(197, 199, 196),
	);

	/** While no colour is chosen: bare steel */
	const NO_COLOUR = array(172, 178, 182);

	/** Thickness of the boards and the most room between two of them, in millimetres */
	const BOARD = 20;
	const ROOM = 380;

	public function getKey() {
		return 'my_shelf';
	}

	public function getLabel() {
		return KText::_('MY_SHELF_RENDERER', 'Shelf (example)');
	}

	public function getConfigFields() {
		return array(
			array('name' => 'width', 'type' => 'text', 'default' => 'width', 'label' => KText::_('MY_SHELF_WIDTH', 'Internal name of the width question')),
			array('name' => 'height', 'type' => 'text', 'default' => 'height', 'label' => KText::_('MY_SHELF_HEIGHT', 'Internal name of the height question')),
			array('name' => 'depth', 'type' => 'text', 'default' => 'depth', 'label' => KText::_('MY_SHELF_DEPTH', 'Internal name of the depth question')),
			array('name' => 'colour', 'type' => 'text', 'default' => 'colour', 'label' => KText::_('MY_SHELF_COLOUR', 'Internal name of the colour question')),
			array('name' => 'shelves', 'type' => 'text', 'default' => 'levels', 'label' => KText::_('MY_SHELF_SHELVES', 'Internal name of the question for the number of shelves')),
			array('name' => 'back', 'type' => 'text', 'default' => 'back_panel', 'label' => KText::_('MY_SHELF_BACK', 'Internal name of the back panel question')),
		);
	}

	/**
	 * What decides the picture. Without this it would be every selection of the product: a customer who changes the
	 * delivery time would wait for the picture that is there already.
	 */
	public function getPictureKey(ConfigboxVisualizationRequest $request, $settings) {
		$names = array_map(function($name) use ($settings) { return $settings->get($name); }, array('width', 'height', 'depth', 'colour', 'shelves', 'back'));
		return array_values(array_filter($request->getSelections(), function($selection) use ($names) {
			return in_array($selection['internalName'], $names, true);
		}));
	}

	public function render(ConfigboxVisualizationRequest $request, $settings) {

		$width = $request->getNumber($settings->get('width'), 800);
		$height = $request->getNumber($settings->get('height'), 1800);
		$depth = $request->getNumber($settings->get('depth'), 300);

		// Nothing to draw yet: the shop shows the product image
		if ($width < 100 || $height < 100 || $depth < 50) {
			return null;
		}

		$colour = self::COLOURS[$request->getSku($settings->get('colour'))] ?? self::NO_COLOUR;
		$shelves = min(50, (int) $request->getNumber($settings->get('shelves'), 0));
		$hasBack = $request->getSku($settings->get('back')) !== 'NONE';
		$boxes = $this->getBoxes($width, $height, $depth, $shelves, $hasBack);

		return ConfigboxVisualizationResult::fromImage($this->draw($boxes, $colour, min(2000, $request->getWidth()), min(2000, $request->getHeight())))
			->setModel($this->makeModel($boxes, $colour));
	}

	/**
	 * @param float $width
	 * @param float $height
	 * @param float $depth
	 * @param int $shelves How many boards, the lowest and the highest included; fewer than 2: as many as the height needs
	 * @param bool $hasBack
	 * @return array[] Each board as x, y, z of its corner and its width, height, depth in millimetres
	 */
	protected function getBoxes($width, $height, $depth, $shelves = 0, $hasBack = true) {

		$board = self::BOARD;
		$inner = $width - 2 * $board;

		// The back, the left side, the boards from the bottom to the top, the right side
		$boxes = $hasBack ? array(array($board, 0, 0, $inner, $height, 4)) : array();
		$boxes[] = array(0, 0, 0, $board, $height, $depth);

		$rooms = ($shelves >= 2) ? $shelves - 1 : max(1, (int) ceil(($height - $board) / self::ROOM));

		for ($i = 0; $i <= $rooms; $i++) {
			$boxes[] = array($board, $i * ($height - $board) / $rooms, 4, $inner, $board, $depth - 4);
		}

		$boxes[] = array($width - $board, 0, 0, $board, $height, $depth);

		return $boxes;
	}

	/**
	 * @return array[] The six sides of a box: the direction it faces, and its four corners
	 */
	protected function getSides(array $box) {

		list($x, $y, $z, $w, $h, $d) = $box;
		$X = $x + $w; $Y = $y + $h; $Z = $z + $d;

		return array(
			array(array(0, 0, 1), array(array($x, $y, $Z), array($X, $y, $Z), array($X, $Y, $Z), array($x, $Y, $Z))),
			array(array(0, 0, -1), array(array($X, $y, $z), array($x, $y, $z), array($x, $Y, $z), array($X, $Y, $z))),
			array(array(1, 0, 0), array(array($X, $y, $Z), array($X, $y, $z), array($X, $Y, $z), array($X, $Y, $Z))),
			array(array(-1, 0, 0), array(array($x, $y, $z), array($x, $y, $Z), array($x, $Y, $Z), array($x, $Y, $z))),
			array(array(0, 1, 0), array(array($x, $Y, $Z), array($X, $Y, $Z), array($X, $Y, $z), array($x, $Y, $z))),
			array(array(0, -1, 0), array(array($x, $y, $z), array($X, $y, $z), array($X, $y, $Z), array($x, $y, $Z))),
		);
	}

	/**
	 * A GLB file: a small JSON description, then the numbers it speaks of. The unit of glTF is the metre.
	 *
	 * @return string
	 */
	protected function makeModel(array $boxes, array $colour) {

		$positions = $normals = $indices = '';
		$count = 0;
		$min = array(INF, INF, INF);
		$max = array(-INF, -INF, -INF);

		foreach ($boxes as $box) {
			foreach ($this->getSides($box) as list($normal, $corners)) {
				foreach ($corners as $corner) {
					$corner = array_map(function($value) { return $value / 1000; }, $corner);
					$positions .= pack('g3', ...$corner);
					$normals .= pack('g3', ...$normal);
					$min = array_map('min', $min, $corner);
					$max = array_map('max', $max, $corner);
				}
				$indices .= pack('V6', $count, $count + 1, $count + 2, $count, $count + 2, $count + 3);
				$count += 4;
			}
		}

		$length = strlen($positions);
		$binary = $positions.$normals.$indices;

		// glTF colours are linear light, not what a picture file has
		$linear = array_map(function($value) { return round(pow($value / 255, 2.2), 4); }, $colour);

		$json = json_encode(array(
			'asset' => array('version' => '2.0', 'generator' => 'ConfigBox example my_shelf'),
			'scene' => 0,
			'scenes' => array(array('nodes' => array(0))),
			'nodes' => array(array('mesh' => 0, 'name' => 'Shelf')),
			'meshes' => array(array('primitives' => array(array('attributes' => array('POSITION' => 0, 'NORMAL' => 1), 'indices' => 2, 'material' => 0)))),
			'materials' => array(array('pbrMetallicRoughness' => array('baseColorFactor' => array_merge($linear, array(1)), 'metallicFactor' => 0, 'roughnessFactor' => 0.8))),
			'buffers' => array(array('byteLength' => strlen($binary))),
			'bufferViews' => array(
				array('buffer' => 0, 'byteOffset' => 0, 'byteLength' => $length, 'target' => 34962),
				array('buffer' => 0, 'byteOffset' => $length, 'byteLength' => $length, 'target' => 34962),
				array('buffer' => 0, 'byteOffset' => 2 * $length, 'byteLength' => strlen($indices), 'target' => 34963),
			),
			'accessors' => array(
				array('bufferView' => 0, 'componentType' => 5126, 'count' => $count, 'type' => 'VEC3', 'min' => $min, 'max' => $max),
				array('bufferView' => 1, 'componentType' => 5126, 'count' => $count, 'type' => 'VEC3'),
				array('bufferView' => 2, 'componentType' => 5125, 'count' => strlen($indices) / 4, 'type' => 'SCALAR'),
			),
		));

		$json = str_pad($json, (int) ceil(strlen($json) / 4) * 4, ' ');

		return 'glTF'.pack('V2', 2, 12 + 8 + strlen($json) + 8 + strlen($binary))
			.pack('V', strlen($json)).'JSON'.$json
			.pack('V', strlen($binary))."BIN\0".$binary;
	}

	/**
	 * The same boards as a picture, seen from the front, a little from the right and from above. Seen like that, each
	 * board of getBoxes() stands before the ones ahead of it in the list, so painting them in that order is enough.
	 *
	 * @return string A PNG file
	 */
	protected function draw(array $boxes, array $colour, $width, $height) {

		$turn = function(array $p) {
			$a = deg2rad(-28);
			$b = deg2rad(14);
			$x = $p[0] * cos($a) + $p[2] * sin($a);
			$z = -$p[0] * sin($a) + $p[2] * cos($a);
			return array($x, $p[1] * cos($b) - $z * sin($b), $p[1] * sin($b) + $z * cos($b));
		};

		$sides = array();
		$xs = $ys = array();

		foreach ($boxes as $box) {
			foreach ($this->getSides($box) as list($normal, $corners)) {
				// A side that faces away is not seen
				if ($turn($normal)[2] <= 0) {
					continue;
				}
				$corners = array_map($turn, $corners);
				$xs = array_merge($xs, array_column($corners, 0));
				$ys = array_merge($ys, array_column($corners, 1));
				$light = $normal[1] ? 1 : ($normal[2] ? 0.9 : 0.68);
				$sides[] = array($corners, $light);
			}
		}

		// Twice as big and then reduced: smooth edges
		$w = 2 * $width;
		$h = 2 * $height;
		$scale = min($w / (max($xs) - min($xs)), $h / (max($ys) - min($ys))) * 0.86;
		$left = ($w - (max($xs) + min($xs)) * $scale) / 2;
		$bottom = ($h + (max($ys) + min($ys)) * $scale) / 2;

		$big = imagecreatetruecolor($w, $h);
		imagefill($big, 0, 0, imagecolorallocate($big, 255, 255, 255));

		foreach ($sides as list($corners, $light)) {
			$points = array();
			foreach ($corners as $corner) {
				$points[] = (int) round($left + $corner[0] * $scale);
				$points[] = (int) round($bottom - $corner[1] * $scale);
			}
			$rgb = array_map(function($value) use ($light) { return (int) round($value * $light); }, $colour);
			imagefilledpolygon($big, $points, imagecolorallocate($big, ...$rgb));
		}

		$image = imagecreatetruecolor($width, $height);
		imagecopyresampled($image, $big, 0, 0, 0, 0, $width, $height, $w, $h);

		ob_start();
		imagepng($image);

		return ob_get_clean();
	}

}
