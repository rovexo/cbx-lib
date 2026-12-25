<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyImage extends KenedoProperty {

	/**
	 * Extensions a mutation file can have, in the order they are probed when it is not where the
	 * definition says it should be. Both spellings of JPEG: a mutation without an 'outputFormat' keeps
	 * the extension of the upload, and ".jpeg" is as common an upload as ".jpg".
	 */
	protected const outputFormats = ['jpg', 'jpeg', 'gif', 'png', 'webp'];

	public $file = null;

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/image.css');
	}

	function getJsInitCallsOnce() {
		// Shares the file property's upload-toggle module (identical markup + behaviour).
		return array('configbox/properties/file::initOnce');
	}

	function getFile() {
		return $this->file;
	}

	/**
	 * An upload: 'maxFileSizeKb' is this type's setting, and the legacy 'size' setting means that here.
	 * @return bool
	 * @see KenedoProperty::modernizeOldPropertySettings
	 */
	function isFileUpload() {
		return true;
	}

	/**
	 * Like the parent method, but it also looks for an uploaded file and keeps a record of it in ->file
	 * @param $data
	 * @return void
	 */
	/**
	 * Whether the uploaded file's name gets written to this property's column.
	 *
	 * This is on by default. A file property whose column is never updated uploads the file and
	 * leaves the record pointing at nothing, which is not a configuration anyone wants -- it used to
	 * be opt-in via the SAVE_FILENAME tag, and omitting that tag broke the field silently.
	 *
	 * Use the NO_SAVE_FILENAME tag for the rare property that manages its own column.
	 *
	 * @return bool
	 */
	protected function savesFilename() {
		$optionTags = $this->getPropertyDefinition('optionTags', array());
		return (!isset($optionTags['NO_SAVE_FILENAME']));
	}

	function getDataFromRequest( &$data ) {
		parent::getDataFromRequest( $data );
		$fileUpload = KRequest::getFile($this->propertyName);
		if ($fileUpload) {
			$this->file = $fileUpload;
		}
	}

	/**
	 * Like parent, but also looks for a provided image to be used just as it was uploaded
	 * @param $data
	 * @param $transferRecord
	 * @param $propertyFilePaths
	 * @param $filesBaseDir
	 * @return void
	 */
	function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir) {

		$data->{$this->propertyName} = $transferRecord[$this->propertyName] ?? '';
		$this->file = null;

		if ($data->{$this->propertyName} && isset($propertyFilePaths[$this->propertyName])) {
			$srcFile = $filesBaseDir .'/'. $propertyFilePaths[$this->propertyName][0];
			if (is_file($srcFile)) {
				$this->file = [
					'tmp_name' => $srcFile,
					'name' => basename($srcFile),
					'size' => filesize($srcFile),
					'error' => null,
					// Lets storeFile() recognise a package re-delivering the file the record already has.
					'fromTransfer' => true,
				];
			}
		}
	}

	/** @see KenedoProperty::keepOwnFileName */
	public function keepOwnFileName($data, $id) {

		if (!$this->savesFilename()) {
			return;
		}

		// No file in the package: the record has none from now on
		if (empty($data->{$this->propertyName})) {

			$paths = $id ? $this->getDeletionFilePaths($id) : array();

			if ($paths) {
				KenedoPlatform::getDb()->deferUntilCommit(function() use ($paths) {
					$this->removeFiles($paths);
				});
			}

			return;
		}

		$data->{$this->propertyName} = $this->getCurrentOriginalFileName($id);

	}

	/** The column holds the name of the uploaded file: prepareForStorage() replaces whatever arrives. */
	public function getUnwritableReason() {
		return 'needs a file upload; a file name sent as the value cannot be stored';
	}

	/**
	 * Since the user can store data without supplying the image, we add the current file name info to the $data object.
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage(&$data) {
		$recordId = $data->{$this->model->getTableKey()};
		$data->{$this->propertyName} = $this->getCurrentOriginalFileName($recordId);
		return true;
	}

	/**
	 * Checks the uploaded image, THROWING when it is not acceptable.
	 *
	 * Several things can be wrong with one file at once - too big AND the wrong extension - so the
	 * problems are collected and thrown together. Reporting only the first would have the operator
	 * fix it, upload again, and be told about the next.
	 *
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException carrying every problem found with the file
	 */
	function check($data) {

		if ($this->isRequired() && $this->applies($data)) {
			$fileUpload = $this->getFile();
			$currentFile = $this->getCurrentOriginalFileName($data->id);
			if (!$fileUpload && !$currentFile) {
				throw KenedoValidationException::forProperty($this,  KText::sprintf('You need to upload a file for field %s.',$this->getPropertyDefinition('label')) );
			}
		}

		$file = $this->getFile();

		// Otherwise, if nothing got uploaded - let be ok
		if (empty($file['tmp_name'])) {
			return true;
		}

		$failure = null;

		// Collects a problem without abandoning the rest of the checks.
		$refuse = function($message) use (&$failure) {
			$issue = KenedoValidationException::forProperty($this, $message);
			if ($failure === null) {
				$failure = $issue;
			}
			else {
				$failure->absorb($issue);
			}
		};

		// Check file size
		if ($this->getPropertyDefinition('maxFileSizeKb')) {

			$fileSizeInBytes = filesize($file['tmp_name']);
			$allowedSizeInBytes = $this->getPropertyDefinition('maxFileSizeKb') * 1024;

			if ($fileSizeInBytes > $allowedSizeInBytes) {
				$refuse( KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file must not be bigger than %s KB.',$this->getPropertyDefinition('maxFileSizeKb')) );
			}

		}

		// Check file mime-type
		if ($this->getPropertyDefinition('allowedMimeTypes')) {

			$mimeType = KenedoFileHelper::getMimeType( $file['tmp_name'] );

			// Mime type determination may not be available on the system, only check if possible
			if ($mimeType && !in_array($mimeType, $this->getPropertyDefinition('allowedMimeTypes'))) {
				$refuse( KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file has an invalid MIME-Type. MIME-Type is %s. Allowed are %s.',$mimeType, implode(', ',$this->getPropertyDefinition('allowedMimeTypes', array()))) );
			}

		}

		if ($this->getPropertyDefinition('allowedExtensions')) {

			$extension = KenedoFileHelper::getExtension( $filename = $file['name'] );

			if (!in_array($extension,$this->getPropertyDefinition('allowedExtensions'))) {
				$refuse( KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file has an invalid extension of %s. Allowed are %s.',$extension, implode(', ',$this->getPropertyDefinition('allowedExtensions'))) );
			}

		}

		// Check dimensions, but only if other checks have passed (avoid image dimension checks on non-image files)
		if ($failure === null && $this->getPropertyDefinition('minimumDimensions')) {

			// Get dimensions in an array
			$minDimensions = $this->getPropertyDefinition('minimumDimensions');
			$dimensions = null;

			try	{
				$size = getimagesize($file['tmp_name']);
				$dimensions = [
					'width' => $size[0],
					'height' => $size[1],
				];
			}
			catch (Throwable $e) {
				KLog::log('Issue with image validation. Exception text was "'. $e->getMessage(), 'error');
			}

			// A file whose dimensions cannot be read is refused rather than measured against nothing.
			// It used to set the message and then read $dimensions anyway, which is a PHP warning and
			// a comparison against null - so an unreadable file passed the size checks it failed.
			if ($dimensions === null) {
				$refuse( KText::sprintf('The system could not determine image dimensions for %s. Please check the file, if the problem persists, try saving the file in an alternative photo editor.', $this->getPropertyDefinition('label')));
			}
			else {

				if(!empty($minDimensions['width']) && $minDimensions['width'] > $dimensions['width']) {
					$refuse( KText::sprintf('The image in field %1$s needs to be at least %2$s wide.', $this->getPropertyDefinition('label'), $minDimensions['width'].'px'));
				}

				if(!empty($minDimensions['height']) && $minDimensions['height'] > $dimensions['height']) {
					$refuse( KText::sprintf('The image in field %1$s needs to be at least %2$s high.', $this->getPropertyDefinition('label'), $minDimensions['height'].'px'));
				}

			}

		}

		if ($failure !== null) {
			throw $failure;
		}

		return true;

	}

	/**
	 * Stores the file this property was given, and LETS GO OF IT either way.
	 *
	 * A file belongs to one store. The property object does not: models are memoized, so the same
	 * instance serves every record stored in the request. A file left on it is stored again onto the
	 * next record - and once its source is gone (a product import deletes the package it extracted as
	 * soon as it is done), every later store of that model dies on a copy() that cannot find it. That
	 * is what turned one product import into "no product can be saved" for the rest of the request.
	 *
	 * Hence the finally: the file is let go of when it is stored, when it is not, and when storing
	 * throws. Nothing reads ->file after this point - validateData() runs BEFORE store() in the store
	 * pipeline, and the filename builders this method calls are done with it by then.
	 *
	 * @param $data
	 * @return bool
	 * @throws Exception In case a delete flag is sent even though prop is set not be deletable
	 * @see ConfigboxProductTransferImportHelper::importProduct which sets one through getDataFromTransferRecord()
	 */
	function store(&$data) {

		try {
			return $this->storeFile($data);
		}
		finally {
			$this->file = null;
		}

	}

	/**
	 * Takes the file from $_FILES directly and puts it in place. Updates the base table itself (also external one if
	 * storeExternal is used).
	 * @param $data
	 * @return bool
	 * @throws Exception In case a delete flag is sent even though prop is set not be deletable
	 */
	protected function storeFile(&$data) {

		// Prepare some info that we need all over
		$storageFolder = $this->getPropertyDefinition('dirBase');
		$optionTags = $this->getPropertyDefinition('optionTags');
		$canDelete = (!isset($optionTags['NODELETEFILE']) && $this->isRequired() === false);
		$shouldDelete = (KRequest::getInt($this->propertyName.'-delete', 0) == 1);
		$currentOriginalFileName = $this->getCurrentOriginalFileName($data->id);

		$recordId = $data->{$this->model->getTableKey()};

		// Create the storage folder if needed
		if (!is_dir($storageFolder)) {
			$success = mkdir($storageFolder, 0777, true);
			if (!$success) {
				throw KenedoSystemException::logged(KText::sprintf('Could not create the file folder for %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $storageFolder));
			}
		}

		// Get the uploaded file's info
		$file = $this->getFile();

		// If the user checked the 'delete' checkbox, delete the item
		if ($shouldDelete) {

			if (!$canDelete) {
				throw new Exception('User tried to delete a file that should not be deletable (by settings)');
			}

			$fileToRemove = $storageFolder . '/' . $currentOriginalFileName;

			// Go on and delete the file (if it exists, otherwise just let it be)
			if (is_file($fileToRemove)) {

				$success = unlink($fileToRemove);

				if (!$success) {
					throw KenedoSystemException::logged(KText::sprintf('Could not remove the file for field %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $fileToRemove));
				}

				$this->deleteMutations($currentOriginalFileName);

			}

			// Set the file name storage field to empty (if we store the file name)
			if ($this->savesFilename()) {
				$data->{$this->propertyName} = '';
				$this->updateOriginalFileName($recordId, '');
			}

			return true;

		}

		// If the user uploaded no file, all stays the same for our prop.
		if (empty($file['tmp_name'])) {

			// Just sneak in the file name in the data object (just in case the data is used after storing)
			$data->{$this->propertyName} = $this->getCurrentOriginalFileName($recordId);

			return true;

		}

		// A PRODUCT TRANSFER RE-DELIVERING THE SAME FILE CHANGES NOTHING. An exact import (staging to
		// live, or a product onto itself) hands every record its packaged file again; with 'appendSerial'
		// that minted a new name and removed the old file each time, so a picture's address - and every
		// link, cache entry and page pointing at it - changed although the picture had not.
		// Only for the record's OWN file: a new record is written with the source's file name first, and where the
		// source product is on the site too, keeping it made both share one file - deleting one took the other's.
		if (!empty($file['fromTransfer']) && $currentOriginalFileName !== '' && !($this->savesFilename() && $this->isFileNameUsedByAnotherRecord($currentOriginalFileName, $recordId))) {
			$existingPath = $storageFolder . '/' . $currentOriginalFileName;
			if (is_file($existingPath) && is_readable($file['tmp_name']) && hash_file('sha256', $existingPath) === hash_file('sha256', $file['tmp_name'])) {
				$data->{$this->propertyName} = $currentOriginalFileName;
				return true;
			}
		}

		// Prepare the filename (there are a few settings that control how the file name is 'built' together)
		$newOriginalFileName = $this->getNewOriginalFilename($data);

		// Figure out the full filesystem path for the file
		$destinationPath = $storageFolder . '/' . $newOriginalFileName;

		// THE SOURCE, when the source is what is wrong. A vanished upload used to fail below in a message
		// about the data folder's permissions, which is a different problem in a different place - it sent
		// an assistant looking for a writability fault on a store that had none.
		if (!is_readable($file['tmp_name'])) {
			throw KenedoSystemException::logged(KText::sprintf('The file for field %s could not be stored because it is no longer at %s.', $this->getPropertyDefinition('label'), $file['tmp_name']));
		}

		// Move the file from tmp to destination
		$moveSuccess = copy($file['tmp_name'], $destinationPath);

		// Send false and feedback if moving didn't go well
		if (!$moveSuccess) {
			throw KenedoSystemException::logged(KText::sprintf('Could not store file for field %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $destinationPath));
		}

		// Put file permissions to 0775 (it allows for having shared write permissions when you organise unix groups nicely)
		chmod($destinationPath, 0775);

		// Check for mutations
		$mutations = $this->getPropertyDefinition('mutations', array());

		if(count($mutations)) {

			// Prepare all file names
			$mutationFileNames = $this->getMutationFileNames($newOriginalFileName);

			// Go through all mutations and make them
			foreach ($mutations as $mutationName => $mutation) {
				$this->makeMutation($newOriginalFileName, $mutationFileNames[$mutationName], $mutation['mode'], $mutation['params']);
			}
		}

		// Save the original file name in table if configured for that
		if ($this->savesFilename()) {
			$this->updateOriginalFileName($recordId, $newOriginalFileName);
		}

		// Add the file name to the data object (just in case someone uses this object right after storing)
		$data->{$this->propertyName} = $newOriginalFileName;

		// If the file name changed (because of the 'appendSerial' setting or anything else), remove the old file -
		// unless another record names it: then it is that record's file, not this one's previous one (the
		// import trap, @see KenedoProperty::isFileNameUsedByAnotherRecord).
		if ($currentOriginalFileName && $currentOriginalFileName != $newOriginalFileName && !$this->isFileNameUsedByAnotherRecord($currentOriginalFileName, $recordId)) {

			// After the commit: a rollback brings the old name back, and its file has to be there then
			$paths = array_merge(array($storageFolder . '/' . $currentOriginalFileName), $this->getMutationPaths($currentOriginalFileName));
			KenedoPlatform::getDb()->deferUntilCommit(function() use ($paths) {
				$this->removeFiles($paths);
			});

		}

		return true;

	}

	public function copy($data, $newId, $oldId) {

		// Get the current filename of the original and the mutations
		$originalFilename = $data->{$this->propertyName};

		if (empty($originalFilename)) {
			return true;
		}

		// Get new filenames
		$newOriginalFilename = $this->getNewFileNameForCopy($data, $newId);

		// Get the path to the image directory
		$pathFilesystem = $this->getPropertyDefinition('dirBase');

		// Check if the original file exists
		if (!is_file($pathFilesystem.'/'.$originalFilename)) {
			KLog::log('Original file to copy not found in location "'.$pathFilesystem.'/'.$originalFilename.'"', 'error');
			throw new Exception('Original image not found for property '.$this->getPropertyDefinition('label').' in model "'.get_class($this->model).'", record ID '.$oldId.'.');
		}

		// Create the image folder if it does not exist yet
		if (!is_dir($pathFilesystem)) {
			mkdir($pathFilesystem, 0775, true);
		}

		// Check if the file folder is writable
		if (!is_writable($pathFilesystem)) {
			throw new Exception('Directory for images for '.$this->getPropertyDefinition('label').' is write protected. Please make sure all folders in the data folder are writable. See dashboard for details.');
		}

		// Copy the original image
		$result = copy($pathFilesystem.'/'.$originalFilename, $pathFilesystem.'/'.$newOriginalFilename);

		if ($result === false) {
			KLog::log('Could not copy original image for property '.$this->propertyName.' in model "'.get_class($this->model).'". Last PHP message was '.error_get_last(), 'error');
			throw new Exception('Could not copy file for property '.$this->getPropertyDefinition('label').' in model "'.get_class($this->model).'".');
		}

		$existingMutationFileNames = $this->getExistingMutationFileNames($originalFilename);

		// Copy each mutation image
		foreach($existingMutationFileNames as $mutationKey => $mutationSourceName) {

			$fileExtension = KenedoFileHelper::getExtension($mutationSourceName);
			$extensionMutationNames = $this->getMutationFileNames($newOriginalFilename, $fileExtension);
			$mutationDestName = $extensionMutationNames[$mutationKey];

			$result = copy(
				$pathFilesystem.'/'.$mutationSourceName,
				$pathFilesystem.'/'.$mutationDestName
			);

			if ($result === false) {
				KLog::log('Could not copy mutation image for property '.$this->propertyName.' in model "'.get_class($this->model).'". Last PHP message was '.error_get_last(), 'error');
				throw new Exception('Could not copy file for property '.$this->getPropertyDefinition('label').' in model "'.get_class($this->model).'".');
			}

		}

		// Store new filename
		$data->{$this->propertyName} = $newOriginalFilename;

		// In case data stores in external table, let the base copy method do it
		if ($this->getPropertyDefinition('storeExternally')) {
			return parent::copy($data, $newId, $oldId);
		}
		else {

			// store locally otherwise
			$db = KenedoPlatform::getDb();

			// Make sure that NULL values are in fact stored as NULL
			if (empty($data->{$this->propertyName})) {
				$value = 'NULL';
			} else {
				$value = "'" . $db->getEscaped($data->{$this->propertyName}) . "'";
			}

			$query = "
			UPDATE `" . $this->model->getTableName() . "` 
			SET `" . $this->propertyName . "` = ".$value."
			WHERE `" . $this->model->getTableKey() . "` = '" . $db->getEscaped($newId) . "' 
			";

			$db->setQuery($query);
			$db->query();

		}

		return true;

	}

	/**
	 * Mind that this method is part of deleting a whole record, not just just the image.
	 *
	 * The original and every generated mutation, named. They are removed after the commit, not here.
	 *
	 * The mutations matter as much as the original: they are derived files with no rows of their
	 * own, so nothing else in the system would ever notice they had been orphaned.
	 *
	 * @param int $id
	 * @return string[]
	 * @see KenedoProperty::getDeletionFilePaths
	 */
	public function getDeletionFilePaths($id) {

		$currentFilename = $this->getCurrentOriginalFileName($id);

		// Another record's file stays (records that share one, see storeFile())
		if ($this->savesFilename() && $this->isFileNameUsedByAnotherRecord($currentFilename, $id)) {
			return array();
		}

		$dirBase = $this->getPropertyDefinition('dirBase');

		$paths = array();

		if (!empty($currentFilename) && is_file($dirBase.'/'.$currentFilename)) {
			$paths[] = $dirBase.'/'.$currentFilename;
		}

		return array_merge($paths, $this->getMutationPaths($currentFilename));

	}

	/**
	 * Appends full URL and filesystem path to the file (if bases are defined in prop defs).
	 *
	 * The derived keys are present on EVERY record - empty string when no image is set - so the
	 * record's shape depends on the definition alone, never on which row happens to hold an image
	 * or which mutation files happen to exist on disk. The generated record stubs and read schemas
	 * document these keys on that basis.
	 *
	 * @param object $data
	 */
	function appendDataForGetRecord( &$data ) {

		$fileNameOriginal = (!empty($data->{$this->propertyName})) ? $data->{$this->propertyName} : '';

		$pathUrl = $this->getPropertyDefinition('urlBase');
		if ($pathUrl) {
			$data->{$this->propertyName.'_href'} = ($fileNameOriginal !== '') ? $pathUrl.'/'.$fileNameOriginal : '';
		}

		$pathFilesystem = $this->getPropertyDefinition('dirBase');
		if ($pathFilesystem) {
			$data->{$this->propertyName.'_path'} = ($fileNameOriginal !== '') ? $pathFilesystem.'/'.$fileNameOriginal : '';
		}

		// Every DEFINED mutation gets its keys; a mutation whose file is missing gets empty strings.
		$mutations = $this->getPropertyDefinition('mutations', array());

		if (count($mutations)) {

			$existingFileNames = $this->getExistingMutationFileNames($fileNameOriginal);

			foreach (array_keys($mutations) as $mutationName) {

				$mutationFileName = (isset($existingFileNames[$mutationName])) ? $existingFileNames[$mutationName] : '';

				if ($pathFilesystem) {
					$data->{$this->propertyName.'_'.$mutationName.'_path'} = ($mutationFileName !== '') ? $pathFilesystem.'/'.$mutationFileName : '';
				}

				if ($pathUrl) {
					$data->{$this->propertyName.'_'.$mutationName.'_href'} = ($mutationFileName !== '') ? $pathUrl.'/'.$mutationFileName : '';
				}

			}

		}

		parent::appendDataForGetRecord( $data );

	}

	function getPropertyFilePaths($record) {

		$filePaths = [];

		$dirDataStore = KenedoPlatform::p()->getDirDataStore();

		if (empty($record->{$this->propertyName})) {
			return [];
		}

		$fileNameOriginal = $record->{$this->propertyName};

		$basePath = $this->getPropertyDefinition('dirBase');

		// The base path should be relative based on the store's data dir
		$basePath = str_replace($dirDataStore, '', $basePath);

		// Add the original image
		if ($basePath) {
			$filePaths[] = $basePath.'/'.$fileNameOriginal;
		}

		// Mutations won't be copied, on import they will be regenerated

		// Get rid of reference to any missing images
		foreach ($filePaths as $k=>$filePath) {
			if (!is_file($dirDataStore.$filePath)) {
				unset($filePaths[$k]);
			}
		}

		return $filePaths;

	}

	/**
	 * Checks settings and current file upload and figures out the right file name to store.
	 * @param object $data
	 * @return string
	 */
	protected function getNewOriginalFilename($data) {

		$file = $this->getFile();

		if (!$file || empty($file['tmp_name'])) {
			return '';
		}

		// Prepare file's filename and extension
		$filenameRaw = mb_strtolower($file['name']);

		$fileExtension = KenedoFileHelper::getExtension($filenameRaw);

		// If option FILENAME_TO_RECORD_ID is set, prepare the full path with new filename
		$optionTags = $this->getPropertyDefinition('optionTags', array());
		if (isset($optionTags['FILENAME_TO_RECORD_ID'])) {
			$newBasename = $data->id;
		}
		// Else use the sanitized filename
		elseif ($this->getPropertyDefinition('filename')) {
			$newBasename = $this->getPropertyDefinition('filename');
		}
		else {
			$newBasename = preg_replace('#\.[^.]*$#', '', $filenameRaw);
		}



		if ($this->getPropertyDefinition('appendSerial')) {
			// Append a number to circumvent outdated cache data
			$newBasename .= '-'.str_pad(rand(1,1000),4,0);
		}

		return $newBasename.'.'.$fileExtension;

	}

	/**
	 * Gives you the file name that is currently stored in the DB
	 * @param mixed $id Model record ID
	 * @return string
	 */
	protected function getCurrentOriginalFileName($id) {

		if (!$id) {
			return '';
		}

		if ($this->getPropertyDefinition('storeExternally')) {
			$tableName = $this->getPropertyDefinition('foreignTableName');
			$key = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$tableName = $this->model->getTableName();
			$key = $this->model->getTableKey();
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT `".$this->propertyName."` FROM `".$tableName."` WHERE `".$key."` = '".$db->getEscaped($id)."'";
		$db->setQuery($query);
		$filename = $db->loadResult();

		return (string)$filename;

	}

	/**
	 * This updates the column storing the filename in the base table (necessary since properties store AFTER the
	 * KenedoModel stores 'base' data.
	 * @param mixed $id
	 * @param string $filename
	 * @throws Exception If $id is falseish
	 */
	protected function updateOriginalFileName($id, $filename) {

		if (!$id) {
			throw new Exception('updateFilenameBaseTable called without a valid $id');
		}

		// Deal with 'storeExternally' right here
		if ($this->getPropertyDefinition('storeExternally')) {
			$table = $this->getPropertyDefinition('foreignTableName');
			$keyColumn = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$table = $this->model->getTableName();
			$keyColumn = $this->model->getTableKey();
		}

		$db = KenedoPlatform::getDb();
		$query = "
				UPDATE `".$table."` 
				SET `".$this->propertyName."` = '".$db->getEscaped($filename)."' 
				WHERE `".$keyColumn."` = '".$db->getEscaped($id)."'";
		$db->setQuery($query);
		$db->query();

	}

	/**
	 * @param string $filenameOriginal
	 * @return string[]
	 */
	protected function getExistingMutationFileNames($filenameOriginal) {

		// No current original file, done then
		if (empty($filenameOriginal)) {
			return array();
		}

		$mutations = $this->getPropertyDefinition('mutations', array());

		// No mutations? All done then
		if (count($mutations) == 0) {
			return array();
		}

		$baseDir = $this->getPropertyDefinition('dirBase');

		// Get the original file name excl. file extension
		$baseNameOriginal = KenedoFileHelper::stripExtension($filenameOriginal);

		// Store the extension separately for later
		$extensionOriginal = KenedoFileHelper::getExtension($filenameOriginal);

		$isUsingSerials = $this->getPropertyDefinition('appendSerial', false);

		// Extract the file's original name (excl. serial)
		if ($isUsingSerials) {
			$parts = explode('-', $baseNameOriginal);
			$serialPart = '-'.array_pop($parts);
			$baseMutation = implode('-', $parts);
		}
		else {
			$baseMutation = $baseNameOriginal;
			$serialPart = '';
		}

		// Collect all mutation file names
		$mutationFileNames = array();

		foreach ($mutations as $mutationName => $mutationData) {
			$mutationExtension = $this->getMutationExtension($mutationData, $extensionOriginal);
			$mutationFileName = $baseMutation.'-'.$mutationName.$serialPart.'.'.$mutationExtension;
			if (file_exists($baseDir.'/'.$mutationFileName)) {
				$mutationFileNames[$mutationName] = $mutationFileName;
			}
			else {
				foreach (self::outputFormats as $mutationExtension) {
					$mutationFileName = $baseMutation.'-'.$mutationName.$serialPart.'.'.$mutationExtension;
					if (file_exists($baseDir.'/'.$mutationFileName)) {
						$mutationFileNames[$mutationName] = $mutationFileName;
						break;
					}
				}
			}
		}

		return $mutationFileNames;

	}

	/**
	 * The extension a mutation's file goes by: its 'outputFormat', or the original's extension when the
	 * mutation keeps the input format. "Keeps the input format" is the missing setting and also the
	 * literal 'asInput' - that is what the format switch in the mutation writer calls its default, so
	 * definitions spell it out, and it must not end up as a file extension.
	 *
	 * @param array  $mutationData One entry of the 'mutations' definition
	 * @param string $extensionOriginal
	 * @return string
	 */
	protected function getMutationExtension($mutationData, $extensionOriginal) {

		$outputFormat = $mutationData['params']['outputFormat'] ?? '';

		if ($outputFormat === '' || $outputFormat === NULL || $outputFormat === 'asInput') {
			return $extensionOriginal;
		}

		return $outputFormat;

	}

	/**
	 * Returns an array of mutation file names (incl. extension, excl. folder info)
	 * @param string $filenameOriginal File name of the original file
	 * @param string $extOverride Optional extension to use (if omitted, it uses the outputFormat extension)
	 * @return string[]
	 */
	protected function getMutationFileNames($filenameOriginal, $extOverride = null) {

		// No current original file, done then
		if (empty($filenameOriginal)) {
			return array();
		}

		$mutations = $this->getPropertyDefinition('mutations', array());

		// No mutations? All done then
		if (count($mutations) == 0) {
			return array();
		}

		// Get the original file name excl. file extension
		$nameOriginal = KenedoFileHelper::stripExtension($filenameOriginal);

		// Store the extension separately for later
		$extensionOriginal = KenedoFileHelper::getExtension($filenameOriginal);

		$isUsingSerials = $this->getPropertyDefinition('appendSerial', false);

		// Extract the file's original name (excl. serial)
		if ($isUsingSerials) {
			$parts = explode('-', $nameOriginal);
			$serial = array_pop($parts);
			$baseMutation = implode('-', $parts);
		}
		else {
			$baseMutation = $nameOriginal;
			$serial = '';
		}

		// Collect all mutation file names
		$mutationFileNames = array();

		foreach ($mutations as $mutationName=>$mutationData) {

			$fileName = $baseMutation . '-' . $mutationName;

			if ($isUsingSerials) {
				$fileName .= '-'.$serial;
			}

			$ext = ($extOverride) ? $extOverride : $this->getMutationExtension($mutationData, $extensionOriginal);

			$fileName .= '.'. $ext;

			$mutationFileNames[$mutationName] = $fileName;

		}

		return $mutationFileNames;
	}

	/**
	 * Perform Mutation of an Image file
	 * @param string $filenameSource (excl. folder info)
	 * @param string $filenameTarget (excl. folder info)
	 * @param string $mode Mutation mode
	 * @param array $mutationParameters Parameters for the mutation mode
	 * @throws Exception
	 */
	protected function makeMutation($filenameSource, $filenameTarget, $mode, $mutationParameters) {

		if (empty($filenameSource)) {
			throw new Exception('Could not create image variant for image. Source file does not exist.');
		}

		try {
			if (extension_loaded('imagick') && class_exists('Imagick')) {
				$driver = new Intervention\Image\Drivers\Imagick\Driver();
			}
			else {
				// Gd, not GD — that is how Intervention Image v3 spells it
				// (external/libraries/vendor/intervention/image/src/Drivers/Gd/Driver.php).
				// PSR-4 turns a class name straight into a path, so the old spelling resolved
				// only on a case-insensitive filesystem, i.e. on a Mac — where the dev box also
				// has imagick and never reaches this branch. On a Linux server without imagick
				// it was a fatal "class not found" and EVERY image variant failed to store.
				$driver = new Intervention\Image\Drivers\Gd\Driver();
			}

			$manager = new Intervention\Image\ImageManager($driver);
			$baseDir = $this->getPropertyDefinition('dirBase');

			$image = $manager->read($baseDir . '/' . $filenameSource);

			// Set to RBG and remove color profile
			$image->setColorspace(Intervention\Image\Colors\Rgb\Colorspace::class);
			$image->removeProfile();

			switch($mode) {

				// Scales the image to fit into target dimensions, cropping any excess
				case 'forceRatioAndContain': // Deprecated old name
				case 'coverAndCrop':
					$image->cover($mutationParameters['width'], $mutationParameters['height'], 'center');
					break;
				// Scales the image to fit into target dimensions leaving one dimension shorter if need be
				case 'contain':
					$image->scale($mutationParameters['width'] ?? null, $mutationParameters['height'] ?? null);
					break;
				// Like contain, but never enlarges: a logo smaller than the box stays as sharp as it was
				// uploaded. Nothing is cropped, and transparency survives with a webp or png output.
				case 'fit':
					$image->scaleDown($mutationParameters['width'] ?? null, $mutationParameters['height'] ?? null);
					break;
				// Scales the image to fit into target dimensions leaving one dimension longer if need be
				case 'cover':
					$image = $this->getImageCoveredWithoutCrop($image, $mutationParameters['width'] ?? null, $mutationParameters['height'] ?? null);
					break;
				default:
					throw new Exception('Unknown mutation mode "'.$mode.'" used. Model name is '. get_class($this->model).', property name is '.$this->propertyName);

			}

			$quality = $mutationParameters['outputQuality'] ?? 70;

			switch ($mutationParameters['outputFormat'] ?? 'asInput') {

				case 'webp':
					$image->toWebp($quality);
					break;
				case 'jpg':
				case 'jpeg':
					$image->toJpeg($quality);
					break;
				case 'png':
					$image->toPng();
					break;
				case 'gif':
					$image->toGif();
					break;

			}
		}
		catch (Throwable $e) {
			KLog::logException($e);
			throw new Exception('Could not create image variant for image. Error message was "'.$e->getMessage().'".');
		}

		try {
			$image->save($baseDir . '/' . $filenameTarget);
		}
		catch (Exception $e) {
			KLog::logException($e);
			throw new Exception('Saving image variant for '.$this->propertyDefinition['label'].' failed.');
		}

	}

	/**
	 * @param \Intervention\Image\Interfaces\ImageInterface $image
	 * @param ?int $targetWidth
	 * @param ?int $targetHeight
	 * @return \Intervention\Image\Interfaces\ImageInterface
	 */
	protected function getImageCoveredWithoutCrop($image, $targetWidth = null, $targetHeight = null) {
		$targetWidth = $mutationParameters['width'] ?? null;
		$targetHeight = $mutationParameters['height'] ?? null;
		if ($targetWidth) {
			if ($image->width() != $targetWidth) {
				$image->scale($targetWidth);
			}
			if ($targetHeight) {
				if ($image->height() < $targetHeight) {
					$image->scale(null, $targetHeight);
				}
			}
		}
		elseif ($targetHeight) {
			if ($image->height() != $targetHeight) {
				$image->scale(null, $targetHeight);
			}
			if ($targetWidth) {
				if ($image->width() < $targetWidth) {
					$image->scale($targetWidth);
				}
			}
		}
		return $image;
	}

	/**
	 * Removes the mutation files of an original, now.
	 *
	 * Still the right thing on the UPLOAD paths, which is all that calls it: replacing an image has
	 * already unlinked the original by the time it gets here, so its derived copies are stale
	 * whatever happens next, and there is nothing a rollback could bring back for them to match.
	 * The DELETE path does not use this - it reports the paths and lets the commit decide.
	 *
	 * @param string $originalFilename Current filename
	 * @return void
	 * @see getMutationPaths
	 */
	protected function deleteMutations($originalFilename) {

		foreach ($this->getMutationPaths($originalFilename) as $path) {
			if (!unlink($path)) {
				KLog::log('Could not delete the image mutation '.$path.' for property '.$this->propertyName.' in model '.$this->model->getModelName().'.', 'error');
			}
		}

	}

	/**
	 * Full paths of the mutation files generated from an original — the resized and cropped copies.
	 *
	 * Replaces deleteMutations(), which unlinked them on the spot. Reporting them instead is what
	 * lets delete() defer every file to after the commit; a helper that removed some of them itself
	 * would put the property half in each world. @see delete
	 *
	 * @param string $originalFilename Current filename
	 * @return string[]
	 */
	protected function getMutationPaths($originalFilename) {

		if (empty($originalFilename)) {
			return array();
		}

		$folder = $this->getPropertyDefinition('dirBase');

		$paths = array();

		foreach ($this->getExistingMutationFileNames($originalFilename) as $item) {
			$path = $folder . '/' . $item;
			if (is_file($path)) {
				$paths[] = $path;
			}
		}

		return $paths;

	}


	protected function getNewFileNameForCopy($data, $newId) {

		$file = $data->{$this->propertyName};

		// Prepare file's filename and extension
		$filenameRaw = mb_strtolower($file);

		$fileExtension = KenedoFileHelper::getExtension($filenameRaw);

		// If option FILENAME_TO_RECORD_ID is set, prepare the full path with new filename
		$optionTags = $this->getPropertyDefinition('optionTags', array());
		if (isset($optionTags['FILENAME_TO_RECORD_ID'])) {
			$newFilename = $newId;
		}
		// Else use the sanitized filename
		elseif ($this->getPropertyDefinition('filename')) {
			$newFilename = $this->getPropertyDefinition('filename');
		}
		else {
			$newFilename = preg_replace('#\.[^.]*$#', '', $filenameRaw);
		}

		if ($this->getPropertyDefinition('appendSerial')) {
			// Append a number to circumvent outdated cache data
			$newFilename .= '-'.str_pad(rand(1,1000),4,0);
		}
		KLog::log('PropertyFileCopyMethodGotFilename - Class(' . get_class($this) . ') - ' . KLog::time('ModelCopyMethod'), 'custom_copying');
		return $newFilename.'.'.$fileExtension;

	}

	/**
	 * Experimental function - not to be used yet
	 * @throws Exception
	 */
	function recreateMutations() {

		$records = $this->model->getRecords();

		// Check for mutations
		$mutations = $this->getPropertyDefinition('mutations', array());
		$baseDir = $this->getPropertyDefinition('dirBase');

		foreach ($records as $record) {

			$fileName = $record->{$this->propertyName};

			if (!is_file($baseDir.'/'.$fileName)) {
				continue;
			}

			if (count($mutations)) {

				// Prepare all file names
				$mutationFileNames = $this->getMutationFileNames($fileName);

				// Go through all mutations and make them
				foreach ($mutations as $mutationName => $mutation) {
					$this->makeMutation($fileName, $mutationFileNames[$mutationName], $mutation['mode'], $mutation['params']);
				}
			}

		}

	}

}