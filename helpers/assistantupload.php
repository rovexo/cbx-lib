<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Images and other files an administrator adds to the authoring assistant's chat box.
 *
 * TWO USES, SO THE FILE HAS TO OUTLIVE ITS REQUEST. The model is SHOWN the image - it travels with the
 * message as an image block, so "build a product that looks like this" means something - and it can
 * PUT the file on a record with attach_uploaded_file. Those are often different messages: one says
 * "this is the lamp", a later one "use it as the product image". So the file is kept, under the data
 * store's private directory, and a message refers to it by id.
 *
 * OWNERSHIP IS THE FOLDER. An upload is looked up by id inside the caller's own folder and nowhere
 * else, so an id copied out of somebody else's conversation opens nothing. Same rule as the
 * conversations, and no table to keep in step with the files.
 *
 * EXPIRY IS THE CONVERSATIONS'. Files older than the assistant's conversation retention are deleted
 * by the same sweep that deletes the conversations mentioning them.
 *
 * @see ConfigboxAdminAssistantHelper::pruneExpiredConversations  the sweep
 * @see ConfigboxImageFetchHelper::inspect                        what a file really is
 */
class ConfigboxAssistantUploadHelper {

	/**
	 * A chat image, not a print master. Base64 grows a file by a third, and the Messages API takes up
	 * to 10 MB per image encoded - so this leaves room, and no image field in the component takes more
	 * than 2 MB anyway.
	 */
	const MAX_BYTES = 5242880;

	/** The Messages API refuses an image with a longer side than this. */
	const MAX_SIDE = 8000;

	/**
	 * Never kept, whatever a field lists: what a server or a browser would run. An SVG is markup that can carry
	 * script; it goes through the field's own form.
	 */
	const REFUSED_EXTENSIONS = array('php', 'phtml', 'phar', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'cmd', 'com', 'msi', 'jar', 'jsp', 'asp', 'aspx', 'js', 'mjs', 'html', 'htm', 'xhtml', 'xml', 'svg', 'svgz', 'swf', 'htaccess');

	/** Ids are 32 hex characters: 128 random bits, nothing guessable. */
	const ID_PATTERN = '/^[a-f0-9]{32}$/';

	/**
	 * How an upload is named inside a message, for the model and for the panel alike.
	 *
	 * One line per file, appended to what the admin typed. It is TEXT on purpose: the conversation the
	 * model sees on the next turn is rebuilt from text, and so is a conversation resumed from the
	 * journal - so the id has to survive as text, and the panel turns the line back into a chip.
	 */
	const MARKER_PATTERN = '/^\[(?:Image|File) upload ([a-f0-9]{32}): ([^\]\r\n]*), (?:(\d+) x (\d+) px|(\d+) KB)\]$/m';

	/**
	 * What the model itself can look at. A BMP or TIFF can still go on a field that takes it - the model
	 * just works from its name and size instead.
	 *
	 * @return string[]
	 */
	public static function getViewableMimeTypes() {
		return array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
	}

	/**
	 * Checks and keeps one uploaded file.
	 *
	 * @param array $upload  One entry of $_FILES
	 * @param int   $ownerId The administrator it belongs to
	 * @return array{id: string, name: string, type: string, mime: string, width: int, height: int, bytes: int, viewable: bool}
	 * @throws Exception in a sentence for the admin, since the panel shows it as it is
	 */
	public static function store(array $upload, $ownerId) {

		$ownerId = (int) $ownerId;

		if ($ownerId <= 0) {
			throw new Exception(KText::_('Adding an image needs you to be signed in.'));
		}

		$error = isset($upload['error']) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;

		// PHP's own limits, which can be lower than ours - said as a size, because that is what it is.
		if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
			throw new Exception(KText::sprintf('That image is too big for this server. The assistant takes images up to %s MB.', self::MAX_BYTES / 1048576));
		}

		if ($error !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
			throw new Exception(KText::_('No image arrived. Try adding it again.'));
		}

		$bytes = (int) filesize($upload['tmp_name']);
		$name = isset($upload['name']) ? (string) $upload['name'] : 'image';

		// Not a picture at all: a video, a data sheet. The fields of the store say whether it is any use.
		if (@getimagesize($upload['tmp_name']) === false) {
			return self::keep($upload['tmp_name'], self::inspectOtherFile($upload['tmp_name'], $name), $ownerId);
		}

		// Size BEFORE content: there is no reason to parse twenty megabytes to refuse them.
		if ($bytes > self::MAX_BYTES) {
			throw new Exception(KText::sprintf('That image is too big. The assistant takes images up to %s MB.', self::MAX_BYTES / 1048576));
		}

		try {
			$file = ConfigboxImageFetchHelper::inspect($upload['tmp_name'], $name);
		}
		catch (Exception $e) {
			throw self::notTaken();
		}

		if ($file['width'] > self::MAX_SIDE || $file['height'] > self::MAX_SIDE) {
			throw new Exception(KText::sprintf('That image is %s by %s pixels. The assistant takes images up to %s pixels on each side.', $file['width'], $file['height'], self::MAX_SIDE));
		}

		return self::keep($upload['tmp_name'], $file, $ownerId);

	}

	/**
	 * What a file that is no picture is, once a field of the store takes it.
	 *
	 * THE FIELDS DECIDE, by the allowed extensions, MIME types and size of their own definitions - so a store's
	 * own field for data sheets opens the box for data sheets, and a store without one refuses them here, while
	 * the administrator is still looking at the box. The field it goes on checks it again.
	 *
	 * @param string $path
	 * @param string $name As uploaded
	 * @return array As ConfigboxImageFetchHelper::inspect(), without dimensions
	 * @throws Exception in a sentence for the admin
	 */
	protected static function inspectOtherFile($path, $name) {

		$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

		$file = array(
			'tmp_name' => $path,
			'name'     => $name,
			'size'     => (int) filesize($path),
			'error'    => 0,
			'type'     => $extension,
			'mime'     => strtolower(trim((string) KenedoFileHelper::getMimeType($path))),
			'width'    => 0,
			'height'   => 0,
		);

		$isFitForKeeping = preg_match('/^[a-z0-9]{1,8}$/', $extension) && !in_array($extension, self::REFUSED_EXTENSIONS, true) && $file['mime'] !== '';

		// A picture's extension on something that is no picture
		if (!$isFitForKeeping || in_array($extension, array_merge(ConfigboxImageFetchHelper::getAcceptedTypes(), array('jpeg', 'tiff')), true)) {
			throw self::notTaken();
		}

		$maxKb = 0;

		foreach (ConfigboxMcpHelper::getAllAttachableFields() as $property) {

			// The type first: a field that takes the type and not the size deserves the other sentence
			$probe = array('size' => 0) + $file;

			try {
				ConfigboxImageFetchHelper::assertFitsProperty($property, $probe);
			}
			catch (Exception $e) {
				continue;
			}

			$fieldMaxKb = (int) $property->getPropertyDefinition('maxFileSizeKb', 0);
			$maxKb = max($maxKb, $fieldMaxKb > 0 ? $fieldMaxKb : PHP_INT_MAX);

		}

		if ($maxKb === 0) {
			throw self::notTaken();
		}

		if ($file['size'] > $maxKb * 1024) {
			throw new Exception(KText::sprintf(KText::_('ASSISTANT_FILE_TOO_BIG', 'That file is too big. The largest one a field of this store takes is %s MB.'), round($maxKb / 1024, 1)));
		}

		return $file;

	}

	/** @return Exception That names what the box takes, from the store's own fields */
	protected static function notTaken() {

		$types = array('jpg', 'png', 'gif', 'webp', 'bmp', 'tif');

		foreach (ConfigboxMcpHelper::getAllAttachableFields() as $property) {
			foreach ((array) $property->getPropertyDefinition('allowedExtensions', array()) as $extension) {
				$extension = strtolower((string) $extension);
				if (!in_array($extension, self::REFUSED_EXTENSIONS, true) && !in_array($extension, array('jpeg', 'tiff'), true)) {
					$types[] = $extension;
				}
			}
		}

		return new Exception(KText::sprintf(KText::_('ASSISTANT_FILE_NOT_TAKEN', 'The assistant cannot use that file. It takes %s.'), strtoupper(implode(', ', array_unique($types)))));

	}

	/**
	 * Moves a checked upload into its owner's folder.
	 *
	 * @param string $path
	 * @param array  $file From inspect() or inspectOtherFile()
	 * @param int    $ownerId
	 * @return array As store()
	 * @throws Exception
	 */
	protected static function keep($path, array $file, $ownerId) {

		$dir = self::getOwnerDir($ownerId);

		if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
			KLog::log('Could not create the assistant upload directory '.$dir, 'error');
			throw new Exception(KText::_('The image could not be kept on this server. The error log has the details.'));
		}

		$id = bin2hex(random_bytes(16));

		if (!move_uploaded_file($path, $dir.'/'.$id.'.'.$file['type'])) {
			KLog::log('Could not move an assistant upload into '.$dir, 'error');
			throw new Exception(KText::_('The image could not be kept on this server. The error log has the details.'));
		}

		$meta = array(
			'id'     => $id,
			'name'   => $file['name'],
			'type'   => $file['type'],
			'mime'   => $file['mime'],
			'width'  => $file['width'],
			'height' => $file['height'],
			'bytes'  => (int) $file['size'],
		);

		file_put_contents($dir.'/'.$id.'.json', json_encode($meta));

		$meta['viewable'] = in_array($meta['mime'], self::getViewableMimeTypes(), true);

		return $meta;

	}

	/**
	 * One of the owner's uploads, or null - for an id that is malformed, belongs to someone else,
	 * expired, or never existed alike. The caller cannot tell those apart, and should not be able to.
	 *
	 * @param string $id
	 * @param int    $ownerId
	 * @return array|null The stored meta plus `path` and `viewable`
	 */
	public static function find($id, $ownerId) {

		$id = (string) $id;
		$ownerId = (int) $ownerId;

		if ($ownerId <= 0 || !preg_match(self::ID_PATTERN, $id)) {
			return null;
		}

		$dir = self::getOwnerDir($ownerId);

		if (!is_file($dir.'/'.$id.'.json')) {
			return null;
		}

		$meta = json_decode((string) file_get_contents($dir.'/'.$id.'.json'), true);

		if (!is_array($meta) || empty($meta['type']) || !preg_match('/^[a-z0-9]{1,8}$/', (string) $meta['type'])) {
			return null;
		}

		$path = $dir.'/'.$id.'.'.$meta['type'];

		if (!is_file($path)) {
			return null;
		}

		$meta['id'] = $id;
		$meta['path'] = $path;
		$meta['viewable'] = in_array((string) ($meta['mime'] ?? ''), self::getViewableMimeTypes(), true);

		return $meta;

	}

	/**
	 * A throwaway copy of an upload, in the shape ConfigboxMcpHelper::attachImageFile() consumes.
	 *
	 * A copy because attaching deletes the file it is handed, and the same upload can go on more than
	 * one record - a picture for the product AND for its first answer.
	 *
	 * @param array $upload From find()
	 * @return array
	 * @throws Exception
	 */
	public static function copyForStoring(array $upload) {

		$temp = tempnam(sys_get_temp_dir(), 'cbx-upload-');

		if ($temp === false || !copy($upload['path'], $temp)) {
			throw new Exception('Could not make a working copy of upload '.$upload['id'].' on this server.');
		}

		if (empty($upload['width'])) {
			return array(
				'tmp_name' => $temp,
				'name'     => (string) $upload['name'],
				'size'     => (int) filesize($temp),
				'error'    => 0,
				'type'     => (string) $upload['type'],
				'mime'     => strtolower(trim((string) KenedoFileHelper::getMimeType($temp))),
				'width'    => 0,
				'height'   => 0,
			);
		}

		// Inspected again rather than trusted from the stored meta: it is cheap, and the file is what
		// gets stored.
		return ConfigboxImageFetchHelper::inspect($temp, (string) $upload['name']);

	}

	/**
	 * The line a message carries for one upload.
	 *
	 * @param array $upload From store() or find()
	 * @return string
	 * @see MARKER_PATTERN
	 */
	public static function getMarker(array $upload) {

		// No brackets and no line breaks in the name - it would end the marker early.
		$name = trim(preg_replace('/[\[\]\r\n]+/', ' ', (string) $upload['name']));

		if (empty($upload['width'])) {
			return '[File upload '.$upload['id'].': '.$name.', '.max(1, (int) ceil((int) $upload['bytes'] / 1024)).' KB]';
		}

		return '[Image upload '.$upload['id'].': '.$name.', '.(int) $upload['width'].' x '.(int) $upload['height'].' px]';

	}

	/**
	 * The image block the Messages API takes, or null for a file the model cannot look at.
	 *
	 * @param array $upload From find()
	 * @return array|null
	 */
	public static function getImageBlock(array $upload) {

		if (empty($upload['viewable'])) {
			return null;
		}

		$bytes = file_get_contents($upload['path']);

		if ($bytes === false || $bytes === '') {
			return null;
		}

		return array(
			'type'   => 'image',
			'source' => array(
				'type'       => 'base64',
				'media_type' => (string) $upload['mime'],
				'data'       => base64_encode($bytes),
			),
		);

	}

	/**
	 * Deletes uploads older than the given number of days, for every administrator.
	 *
	 * @param int $days
	 * @return int Files deleted
	 */
	public static function prune($days) {

		$root = self::getRootDir();

		if ((int) $days <= 0 || !is_dir($root)) {
			return 0;
		}

		$cutoff = time() - (int) $days * 86400;
		$deleted = 0;

		foreach ((array) glob($root.'/*/*') as $path) {
			if (is_file($path) && filemtime($path) < $cutoff && @unlink($path)) {
				$deleted++;
			}
		}

		return $deleted;

	}

	/**
	 * @return string
	 */
	protected static function getRootDir() {
		return KenedoPlatform::p()->getDirDataStore().'/private/assistant_uploads';
	}

	/**
	 * @param int $ownerId
	 * @return string
	 */
	protected static function getOwnerDir($ownerId) {
		return self::getRootDir().'/'.(int) $ownerId;
	}

}
