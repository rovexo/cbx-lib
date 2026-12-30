<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The image pipeline behind the rich-text editor's upload.
 * =======================================================
 *
 * An operator dragging a photo into a TinyMCE field (or pasting one, or picking one in the image
 * dialog's upload tab) sends it here through ConfigboxControllerAdmineditorimages. What comes back
 * is one URL, ready to go straight into an `<img src>`.
 *
 * WHAT HAPPENS TO THE FILE
 * ------------------------
 * 1. It is validated - size, real image, format we can actually re-encode.
 * 2. It is oriented from its EXIF data. Phone photos are stored rotated with a "turn me" flag; a
 *    browser honours that flag, but every downstream re-encode drops it, so the rotation is baked
 *    in here or the image ends up sideways.
 * 3. It is scaled DOWN to fit MAX_EDGE on both axes - never up. A 6000px camera original in a
 *    product description is a several-megabyte page nobody asked for.
 * 4. It is encoded to WebP. That is the file the editor links, on every upload.
 * 5. The scaled image is ALSO written in its original format, next to the WebP, under the same
 *    basename. Nothing references it - see "the source file" below for why it exists anyway.
 *
 * WHY WEBP IS THE ONE THAT GETS LINKED
 * ------------------------------------
 * The obvious alternative - a `<picture>` with a WebP `<source>` and a legacy `<img>` fallback -
 * cannot survive this product. Editor content is filtered through HTMLPurifier on save
 * (KRequest::getHtml), whose XHTML 1.0 Transitional definition has no `picture` element, so a
 * `<picture>` is unwrapped to its inner `<img>` the moment the record is saved. Verified, not
 * assumed. The same check is why the editor does not offer image captions - `<figure>` and
 * `<figcaption>` are stripped the same way.
 *
 * That leaves one URL per image, and WebP is the right one to spend it on. Every browser that can
 * run TinyMCE 6 reads WebP.
 *
 * THE SOURCE FILE
 * ---------------
 * The second file is NOT a fallback - nothing will ever request it. It is the re-encode source:
 * the scaled image kept in a format any tool opens, so quality or dimensions can be revisited
 * later without asking the operator to find the original again, and so an operator who wants the
 * picture back gets something a photo editor will open. It is skipped when the upload was already
 * WebP, because then it would be a byte-for-byte second copy.
 *
 * THE FOLDER STRUCTURE
 * --------------------
 *   [customization assets]/uploads/editor/<YYYY>/<MM>/<slug>-<hash>.webp
 *                                                    /<slug>-<hash>.<source format>
 *
 * The customization assets directory is the one place in the data tree that is BOTH writable and
 * served - data/.htaccess denies the tree, data/customization/.htaccess denies harder, and
 * data/customization/assets/.htaccess grants it back for everything except PHP (see
 * ConfigboxUpdateHelper::ensureDataAccessRules). It also survives an extension update, which
 * anything under the component's own assets/ does not.
 *
 * Month folders keep any one directory small enough to open over FTP after a few years of use, and
 * they make "everything we uploaded last August" a directory rather than a query.
 *
 * The name is a slug of what the operator uploaded plus a hash - readable, so a file found on disk
 * can be traced back to the page that uses it, and unique, so two people uploading "photo.jpg" in
 * the same month do not overwrite each other.
 *
 * THE HASH IS OF THE OUTPUT, NOT THE UPLOAD
 * -----------------------------------------
 * It is the first HASH_LENGTH hex digits of the sha1 of the FINISHED WebP bytes. Two consequences,
 * both wanted:
 *
 *   - Uploading the same picture twice returns the same URL instead of a second copy, no matter what
 *     it was called either time. Pasting from the clipboard re-encodes in the browser, so the same
 *     screenshot pasted twice is not the same bytes on the way IN - hashing the output catches
 *     those, hashing the upload would not.
 *   - The URL changes whenever the pixels change, so the file can be cached hard and forever.
 *
 * Dedupe is scoped to the month folder it would be written to. Finding the same image filed under
 * an older month would mean scanning the tree on every upload, which costs more than the copy saves.
 *
 * @see ConfigboxControllerAdmineditorimages the endpoint
 * @see KenedoPropertyImage the other image pipeline - per-record images with named mutations
 */
class ConfigboxEditorImageHelper {

	/**
	 * Longest edge, in pixels, of what gets stored. Anything larger is scaled down to fit.
	 *
	 * 1600 covers a full-width image on a 2x display in the widest content column ConfigBox
	 * templates use, with room to spare, and is the point past which file size grows faster than
	 * anything a viewer can see.
	 */
	const MAX_EDGE = 1600;

	/** WebP quality. 82 is the usual sweet spot - visually indistinguishable, roughly a third of JPEG. */
	const QUALITY_WEBP = 82;

	/** Quality for the re-encoded source file. Higher than the WebP on purpose: it is the copy meant to be re-encoded FROM. */
	const QUALITY_SOURCE = 90;

	/**
	 * Biggest upload accepted, in bytes.
	 *
	 * Note that PHP's own upload_max_filesize / post_max_size may be lower, in which case they win
	 * and the file never reaches us - getUploadErrorMessage() says so in as many words rather than
	 * leaving the operator to guess.
	 */
	const MAX_UPLOAD_BYTES = 20971520;

	/** Hex digits of the content hash kept in the file name. 8 is 4 billion values per month folder. */
	const HASH_LENGTH = 8;

	/** Longest slug taken from the uploaded file's name, before the hash is appended. */
	const MAX_SLUG_LENGTH = 60;

	/**
	 * What we accept, mapped to the MIME type getimagesize() must agree on.
	 *
	 * GIF IS NOT HERE, deliberately. Its one capability the others lack is animation, and neither
	 * driver can carry an animation through a WebP re-encode - accepting it would mean silently
	 * returning a still frame of what the operator uploaded. Refusing it says so instead.
	 *
	 * @var array<string, string>
	 */
	const ACCEPTED_FORMATS = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
	);

	/**
	 * Everything below the customization assets dir. Kept as one constant because it is also what an
	 * operator types into an FTP client when asked where the editor's images live.
	 */
	const SUBDIR = 'uploads/editor';

	/**
	 * Takes one entry of $_FILES and returns the stored image.
	 *
	 * @param array|NULL $upload One $_FILES entry - keys tmp_name, name, size, error.
	 * @return object {url, fileName, width, height, bytes, reused} - `reused` is TRUE when an
	 *                identical image was already in this month's folder and nothing was written.
	 * @throws KenedoValidationException For everything the operator can act on - too big, wrong
	 *                                   format, unreadable file. Message is translated and safe to
	 *                                   show.
	 * @throws Exception For a broken installation - unwritable directory, encoder failure. Logged.
	 */
	public static function storeUpload($upload) {

		self::assertUploadArrived($upload);

		$extension = self::getValidatedExtension($upload);

		$image = self::readImage($upload['tmp_name']);

		// EXIF first: rotating after the scale would scale against the wrong axes.
		$image->orient();

		// Same normalisation KenedoPropertyImage does before its mutations - a CMYK JPEG or a file
		// carrying a wide-gamut profile otherwise re-encodes with visibly shifted colours.
		$image->setColorspace(Intervention\Image\Colors\Rgb\Colorspace::class);
		$image->removeProfile();

		// scaleDown, not scale: an image already inside the box is left at its own size rather than
		// blown up to fill it.
		$image->scaleDown(self::MAX_EDGE, self::MAX_EDGE);

		try {
			$webp = $image->toWebp(self::QUALITY_WEBP);
		}
		catch (Throwable $e) {
			KLog::logException($e);
			throw new Exception('Could not encode the uploaded image to WebP. Error message was "'.$e->getMessage().'".');
		}

		$hash = substr(sha1($webp->toString()), 0, self::HASH_LENGTH);

		$dirMonth = self::getDirUploads().'/'.self::getMonthPath();
		$urlMonth = self::getUrlUploads().'/'.self::getMonthPath();

		$result = new stdClass();
		$result->width = $image->width();
		$result->height = $image->height();
		$result->bytes = $webp->size();

		// The hash is of these exact bytes, so a file in this month's folder carrying it IS this
		// image - whatever the operator happened to call it this time. Hand back the one already
		// there rather than writing a second copy under a second name.
		$existing = self::findByHash($dirMonth, $hash);

		if ($existing !== '') {
			$result->fileName = $existing;
			$result->url = $urlMonth.'/'.$existing;
			$result->reused = true;
			return $result;
		}

		$baseName = self::getSlug($upload['name'] ?? '').'-'.$hash;

		$result->fileName = $baseName.'.webp';
		$result->url = $urlMonth.'/'.$baseName.'.webp';
		$result->reused = false;

		self::makeUploadsDir($dirMonth);

		self::writeFile($dirMonth.'/'.$baseName.'.webp', $webp->toString());

		// The re-encode source. Pointless when the upload was WebP - that file is already this file.
		if ($extension !== 'webp') {
			$sourceExtension = ($extension === 'jpeg') ? 'jpg' : $extension;
			self::writeFile($dirMonth.'/'.$baseName.'.'.$sourceExtension, self::encodeSource($image, $sourceExtension));
		}

		return $result;

	}

	/**
	 * The stored WebP in this month's folder whose name carries $hash, if there is one.
	 *
	 * Matched on the file name rather than by hashing what is on disk: the name IS the index, which
	 * is the whole reason the hash is in it.
	 *
	 * @param string $dirMonth
	 * @param string $hash
	 * @return string File name, or an empty string when this image is new to the folder.
	 */
	protected static function findByHash($dirMonth, $hash) {

		$matches = KenedoFileHelper::getFiles($dirMonth, '-'.preg_quote($hash, '/').'\.webp$');

		return (count($matches)) ? (string)reset($matches) : '';

	}

	/**
	 * Filesystem path of the editor uploads root. Created on demand, never at install time - a store
	 * that never uses the editor's upload has no reason to grow the directory.
	 *
	 * @return string
	 */
	public static function getDirUploads() {
		return KenedoPlatform::p()->getDirCustomizationAssets().'/'.self::SUBDIR;
	}

	/**
	 * @return string URL of the editor uploads root, no trailing slash.
	 */
	public static function getUrlUploads() {
		return KenedoPlatform::p()->getUrlCustomizationAssets().'/'.self::SUBDIR;
	}

	/**
	 * The YYYY/MM the current upload gets filed under.
	 *
	 * Deliberately the server's date and not the store's configured timezone: this is a filing
	 * decision about a file on a disk, not something a customer ever sees.
	 *
	 * @return string
	 */
	protected static function getMonthPath() {
		return gmdate('Y/m');
	}

	/**
	 * THROWS unless a file actually arrived and is small enough.
	 *
	 * @param array|NULL $upload
	 * @return void
	 * @throws KenedoValidationException
	 */
	protected static function assertUploadArrived($upload) {

		if (!$upload || !isset($upload['tmp_name'])) {
			throw new KenedoValidationException(KText::_('No image was uploaded.'));
		}

		if (!empty($upload['error'])) {
			throw new KenedoValidationException(self::getUploadErrorMessage($upload['error']));
		}

		if (!is_uploaded_file($upload['tmp_name']) && !is_file($upload['tmp_name'])) {
			throw new KenedoValidationException(KText::_('The upload did not complete. Please try again.'));
		}

		$bytes = filesize($upload['tmp_name']);

		if ($bytes === false || $bytes === 0) {
			throw new KenedoValidationException(KText::_('The uploaded file is empty.'));
		}

		if ($bytes > self::MAX_UPLOAD_BYTES) {
			throw new KenedoValidationException(KText::sprintf('The image is too big. The limit is %s MB.', round(self::MAX_UPLOAD_BYTES / 1048576)));
		}

	}

	/**
	 * The upload's format, checked THREE ways, because any one of them alone is a hole.
	 *
	 * The file name says what the operator called it, getimagesize() says what the bytes are, and
	 * the two have to agree with a format on the accepted list. A .jpg that is really a PNG is
	 * harmless but would be filed under the wrong extension; a .jpg that is really a PHP script is
	 * not harmless at all, and only the byte check catches it.
	 *
	 * @param array $upload
	 * @return string Lower-case extension from ACCEPTED_FORMATS.
	 * @throws KenedoValidationException
	 */
	protected static function getValidatedExtension($upload) {

		// A multipart part can arrive without a filename at all; that is a refusal, not a warning.
		$extension = mb_strtolower(KenedoFileHelper::getExtension($upload['name'] ?? ''));

		if (!isset(self::ACCEPTED_FORMATS[$extension])) {
			throw new KenedoValidationException(KText::sprintf('That image format is not supported. Please upload one of these - %s.', self::getAcceptedFormatsLabel()));
		}

		$size = @getimagesize($upload['tmp_name']);

		if ($size === false || empty($size['mime'])) {
			throw new KenedoValidationException(KText::_('That file is not an image, or it is damaged.'));
		}

		if ($size['mime'] !== self::ACCEPTED_FORMATS[$extension]) {
			throw new KenedoValidationException(KText::sprintf('The file name says %1$s but the file is %2$s. Please save it in the format its name claims and upload it again.', $extension, $size['mime']));
		}

		return $extension;

	}

	/**
	 * @return string Accepted extensions as a readable list, for messages.
	 */
	protected static function getAcceptedFormatsLabel() {
		return implode(', ', array_unique(array_keys(self::ACCEPTED_FORMATS)));
	}

	/**
	 * Decodes the upload with whichever driver the server has.
	 *
	 * Imagick when it is loaded, GD otherwise - the same choice, made the same way, as
	 * KenedoPropertyImage::makeMutation. Both drivers read and write WebP on any PHP version
	 * ConfigBox supports.
	 *
	 * @param string $path
	 * @return \Intervention\Image\Interfaces\ImageInterface
	 * @throws KenedoValidationException When the file will not decode - an operator can fix that by
	 *                                   re-saving it, so it is not a system error.
	 */
	protected static function readImage($path) {

		if (extension_loaded('imagick') && class_exists('Imagick')) {
			$driver = new Intervention\Image\Drivers\Imagick\Driver();
		}
		else {
			// Gd, not GD — see the same fallback in src/Framework/Properties/Types/ImageProperty.php.
			$driver = new Intervention\Image\Drivers\Gd\Driver();
		}

		$manager = new Intervention\Image\ImageManager($driver);

		try {
			return $manager->read($path);
		}
		catch (Throwable $e) {
			KLog::log('Editor image upload could not be decoded. Error message was "'.$e->getMessage().'".', 'error');
			throw new KenedoValidationException(KText::_('That image could not be read. Please open it in a photo editor, save it again and retry.'));
		}

	}

	/**
	 * Encodes the scaled image in its original format, for the source file.
	 *
	 * @param \Intervention\Image\Interfaces\ImageInterface $image
	 * @param string $extension
	 * @return string Encoded bytes.
	 * @throws Exception
	 */
	protected static function encodeSource($image, $extension) {

		try {
			// PNG is lossless - it has no quality dial to turn.
			$encoded = ($extension === 'png') ? $image->toPng() : $image->toJpeg(self::QUALITY_SOURCE);
		}
		catch (Throwable $e) {
			KLog::logException($e);
			throw new Exception('Could not encode the source copy of an editor image. Error message was "'.$e->getMessage().'".');
		}

		return $encoded->toString();

	}

	/**
	 * A file name turned into something safe, readable and short.
	 *
	 * Readability is not cosmetic here. HTMLPurifier fills a missing alt attribute with the file
	 * name, so this string can end up being what a screen reader announces, and it is what somebody
	 * looking at the directory in six months has to recognise the image by.
	 *
	 * @param string $fileName As uploaded.
	 * @return string Never empty.
	 */
	protected static function getSlug($fileName) {

		$slug = KenedoFileHelper::stripExtension((string)$fileName);
		$slug = mb_strtolower($slug);

		// Transliterate what can be transliterated, so "Grundriss Küche" keeps its shape as
		// "grundriss-kuche" rather than collapsing to "grundriss-k-che".
		if (function_exists('iconv')) {
			$transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
			if ($transliterated !== false) {
				$slug = $transliterated;
			}
		}

		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
		$slug = trim((string)$slug, '-');

		if (mb_strlen($slug) > self::MAX_SLUG_LENGTH) {
			$slug = rtrim(mb_substr($slug, 0, self::MAX_SLUG_LENGTH), '-');
		}

		// Clipboard pastes arrive as "image.png" or with no usable name at all.
		return ($slug === '') ? 'image' : $slug;

	}

	/**
	 * Creates the month folder.
	 *
	 * No .htaccess is written here - the grant on data/customization/assets covers everything below
	 * it, and the tree-wide PHP denial in data/.htaccess covers the part that matters.
	 *
	 * @param string $dir
	 * @return void
	 * @throws Exception
	 */
	protected static function makeUploadsDir($dir) {

		if (is_dir($dir)) {
			return;
		}

		if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
			throw KenedoSystemException::logged(KText::sprintf('Could not create the folder for editor images in %s. Please check that the component data folder and everything in it is writable.', $dir));
		}

	}

	/**
	 * @param string $path
	 * @param string $bytes
	 * @return void
	 * @throws Exception
	 */
	protected static function writeFile($path, $bytes) {

		if (file_put_contents($path, $bytes) === false) {
			throw KenedoSystemException::logged(KText::sprintf('Could not write the editor image %s. Please check that the component data folder and everything in it is writable.', $path));
		}

		// Same permissions the file property gives its uploads - readable by the web server, writable
		// by a unix group so an FTP account and PHP can both manage them.
		@chmod($path, 0775);

	}

	/**
	 * Turns a PHP upload error constant into something an operator can act on.
	 *
	 * The two size errors are worth telling apart from ours - they come from php.ini, and no amount
	 * of changing ConfigBox settings will move them.
	 *
	 * @param int $errorCode One of the UPLOAD_ERR_* constants.
	 * @return string Translated.
	 */
	protected static function getUploadErrorMessage($errorCode) {

		switch ($errorCode) {

			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return KText::_('The image is bigger than this server accepts. The limit is set by the PHP settings upload_max_filesize and post_max_size.');

			case UPLOAD_ERR_PARTIAL:
			case UPLOAD_ERR_NO_FILE:
				return KText::_('The upload did not complete. Please try again.');

			case UPLOAD_ERR_NO_TMP_DIR:
			case UPLOAD_ERR_CANT_WRITE:
				return KText::_('The server could not store the upload. Please check the PHP temporary folder and its permissions.');

			default:
				return KText::_('The upload failed.');

		}

	}

}
