<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a renderer made: a picture, a 3D model, or both.
 *
 * The picture shows in the configurator, the cart, the checkout, on orders and for AI assistants. The model is what
 * customers turn around in the configurator. A renderer that makes a model should make the picture too: without one, the
 * places that cannot show 3D show the product's own picture.
 *
 *     return ConfigboxVisualizationResult::fromImage($pngBytes);
 *     return ConfigboxVisualizationResult::fromImage($pngBytes)->setModel($glbBytes);
 *
 * What the bytes are is read from the bytes. Anything that does not fit is refused with a ConfigboxVisualizationException.
 */
class ConfigboxVisualizationResult {

	/** Bytes */
	const MAX_IMAGE_BYTES = 10485760;
	const MAX_MODEL_BYTES = 26214400;

	/** The longest side of a picture, in pixels */
	const MAX_PIXELS = 8000;

	const MODEL_MIME_TYPE = 'model/gltf-binary';

	/** What the viewer would need a decoder from somebody else's server for */
	const REFUSED_EXTENSIONS = array('KHR_draco_mesh_compression', 'EXT_meshopt_compression', 'KHR_meshopt_compression', 'KHR_texture_basisu');

	/** @var string */
	protected $image = '';

	/** @var string */
	protected $imageMimeType = '';

	/** @var string */
	protected $model = '';

	/**
	 * @return string[] The MIME types a picture may have => the file extension
	 */
	public static function getImageTypes() {
		return array('image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp');
	}

	/**
	 * @param string $bytes PNG, JPEG or WebP
	 * @return ConfigboxVisualizationResult
	 * @throws ConfigboxVisualizationException
	 */
	public static function fromImage($bytes) {
		return (new static())->setImage($bytes);
	}

	/**
	 * @param string $bytes A GLB file (binary glTF 2.0)
	 * @return ConfigboxVisualizationResult
	 * @throws ConfigboxVisualizationException
	 */
	public static function fromModel($bytes) {
		return (new static())->setModel($bytes);
	}

	/**
	 * @param string $bytes PNG, JPEG or WebP
	 * @return $this
	 * @throws ConfigboxVisualizationException
	 */
	public function setImage($bytes) {

		if (strlen($bytes) > self::MAX_IMAGE_BYTES) {
			throw new ConfigboxVisualizationException('The picture is bigger than '.(self::MAX_IMAGE_BYTES / 1048576).' MB.');
		}

		$info = @getimagesizefromstring($bytes);
		$mimeType = $info ? (string) $info['mime'] : '';

		if (!isset(self::getImageTypes()[$mimeType])) {
			throw new ConfigboxVisualizationException('The picture is no PNG, JPEG or WebP file'.($mimeType !== '' ? ' (it is '.$mimeType.')' : '').'.');
		}

		if ($info[0] > self::MAX_PIXELS || $info[1] > self::MAX_PIXELS) {
			throw new ConfigboxVisualizationException('The picture has '.$info[0].' x '.$info[1].' pixels; a side may have at most '.self::MAX_PIXELS.'.');
		}

		$this->image = $bytes;
		$this->imageMimeType = $mimeType;

		return $this;
	}

	/**
	 * @param string $bytes A GLB file (binary glTF 2.0), complete in itself
	 * @return $this
	 * @throws ConfigboxVisualizationException
	 */
	public function setModel($bytes) {

		if (strlen($bytes) > self::MAX_MODEL_BYTES) {
			throw new ConfigboxVisualizationException('The 3D model is bigger than '.(self::MAX_MODEL_BYTES / 1048576).' MB.');
		}

		$header = (strlen($bytes) >= 20) ? unpack('a4magic/Vversion/Vlength/VjsonLength/a4jsonType', $bytes) : null;

		if (!$header || $header['magic'] !== 'glTF' || $header['version'] !== 2 || $header['length'] !== strlen($bytes) || $header['jsonType'] !== 'JSON') {
			throw new ConfigboxVisualizationException('The 3D model is no complete GLB file (binary glTF 2.0).');
		}

		$gltf = json_decode(rtrim(substr($bytes, 20, $header['jsonLength']), " \0"), true);

		if (!is_array($gltf)) {
			throw new ConfigboxVisualizationException('The description inside the GLB file cannot be read.');
		}

		$refused = array_intersect(self::REFUSED_EXTENSIONS, isset($gltf['extensionsUsed']) ? (array) $gltf['extensionsUsed'] : array());

		if ($refused) {
			throw new ConfigboxVisualizationException('The 3D model uses '.implode(', ', $refused).'. Export it without compression.');
		}

		// A file named inside the model would be fetched by every customer's browser from wherever it points
		foreach (array('buffers', 'images') as $part) {
			foreach (isset($gltf[$part]) ? (array) $gltf[$part] : array() as $entry) {
				if (isset($entry['uri']) && strpos((string) $entry['uri'], 'data:') !== 0) {
					throw new ConfigboxVisualizationException('The 3D model refers to another file ('.mb_substr((string) $entry['uri'], 0, 80).'). Export it with everything embedded.');
				}
			}
		}

		$this->model = $bytes;

		return $this;
	}

	/**
	 * @return bool
	 */
	public function hasImage() {
		return $this->image !== '';
	}

	/**
	 * @return bool
	 */
	public function hasModel() {
		return $this->model !== '';
	}

	/**
	 * @return string The picture's bytes, '' for none
	 */
	public function getImage() {
		return $this->image;
	}

	/**
	 * @return string e.g. image/png, '' for no picture
	 */
	public function getImageMimeType() {
		return $this->imageMimeType;
	}

	/**
	 * @return string png, jpg or webp
	 */
	public function getImageExtension() {
		return self::getImageTypes()[$this->imageMimeType] ?? '';
	}

	/**
	 * @return string The GLB file's bytes, '' for none
	 */
	public function getModel() {
		return $this->model;
	}

	/**
	 * @return array The JSON an image endpoint answers with (ConfigboxVisualizationSchemas::getResponseSchema())
	 */
	public function toArray() {
		return array(
			'image' => $this->hasImage() ? array('mimeType' => $this->imageMimeType, 'data' => base64_encode($this->image)) : null,
			'model' => $this->hasModel() ? array('mimeType' => self::MODEL_MIME_TYPE, 'data' => base64_encode($this->model)) : null,
		);
	}

}
