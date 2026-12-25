<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyFile extends KenedoProperty {

	public $file = null;

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/file.css');
	}

	function getJsInitCallsOnce() {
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
		$data->{$this->propertyName} = $transferRecord[$this->propertyName] ?? null;

		// Explicitly NOTHING to store unless this record's package carries a file - as the image
		// property has always done. Without it, a record whose package has no file inherited the
		// one before it in the same import.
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

	/**
	 * Names the file this property holds, so a product transfer can carry it along.
	 *
	 * Counterpart of getDataFromTransferRecord() above, which is what puts the file back on import.
	 * Without this the property exported its FILENAME but not the file, and the imported record
	 * pointed at something that was not there.
	 *
	 * Paths are relative to the data store directory (leading slash), which is the vocabulary the
	 * package uses so it stays portable between installs whose data dirs differ.
	 *
	 * @param object $record
	 * @return string[] Relative path of the file, or an empty array if there is none on disk
	 * @see KenedoPropertyImage::getPropertyFilePaths for the same contract on images
	 */
	function getPropertyFilePaths($record) {

		if (empty($record->{$this->propertyName})) {
			return [];
		}

		$basePath = $this->getPropertyDefinition('dirBase');

		if (!$basePath) {
			return [];
		}

		$dirDataStore = KenedoPlatform::p()->getDirDataStore();

		// Make the base path relative to the data store, so the package does not carry this install's
		// absolute paths.
		$relativeBase = str_replace($dirDataStore, '', $basePath);

		if (!$relativeBase) {
			return [];
		}

		$filePath = $relativeBase.'/'.$record->{$this->propertyName};

		// A record naming a file that is not on disk exports as "no file" rather than as a broken
		// reference - the importer would otherwise fail on something the source install had already lost.
		if (!is_file($dirDataStore.$filePath)) {
			return [];
		}

		return array($filePath);

	}

	/**
	 * Appends full URL and filesystem path to the file (if bases are defined in prop defs)
	 * @param object $data
	 */
	function appendDataForGetRecord( &$data ) {

		$pathUrl = $this->getPropertyDefinition('urlBase');
		if ($pathUrl) {
			$data->{$this->propertyName.'_href'} = (!empty($data->{$this->propertyName})) ? $pathUrl.'/'.$data->{$this->propertyName} : '';
		}

		$pathFilesystem = $this->getPropertyDefinition('dirBase');
		if ($pathFilesystem) {
			$data->{$this->propertyName.'_path'} = (!empty($data->{$this->propertyName})) ? $pathFilesystem.'/'.$data->{$this->propertyName} : '';
		}

		parent::appendDataForGetRecord( $data );
	}

	/**
	 * @param int $id
	 * @param string $tableName
	 * @return bool
	 */
	/**
	 * The uploaded file, named. It is removed after the commit, not here.
	 * @see KenedoProperty::getDeletionFilePaths
	 *
	 * @param int $id
	 * @return string[]
	 */
	public function getDeletionFilePaths($id) {

		$filename = $this->getCurrentFilename($id);

		// Another record's file stays
		if (empty($filename) || ($this->savesFilename() && $this->isFileNameUsedByAnotherRecord($filename, $id))) {
			return array();
		}

		$fullPath = $this->getPropertyDefinition('dirBase').'/'.$filename;

		return is_file($fullPath) ? array($fullPath) : array();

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

		$data->{$this->propertyName} = $this->getCurrentFilename($id);

	}

	/** The column holds the name of the uploaded file: prepareForStorage() replaces whatever arrives. */
	public function getUnwritableReason() {
		return 'needs a file upload; a file name sent as the value cannot be stored';
	}

	/**
	 * This override just makes sure we have any current file name in the data object before base data storing.
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage(&$data) {
		$recordId = $data->{$this->model->getTableKey()};
		$data->{$this->propertyName} = $this->getCurrentFilename($recordId);
		return parent::prepareForStorage($data);
	}

	function check($data) {

		$file = $this->getFile();

		if (!$file && $this->isRequired() && $this->applies($data) && empty($data->id)) {
			throw KenedoValidationException::forProperty($this,  KText::sprintf('You need to upload a file for field %s.',$this->getPropertyDefinition('label')) );
		}

		if ($file && !empty($file['tmp_name'])) {

			// Check file size
			if ($this->getPropertyDefinition('maxFileSizeKb')) {

				$fileSizeInBytes = filesize($file['tmp_name']);
				$allowedSizeInBytes = $this->getPropertyDefinition('maxFileSizeKb') * 1024;

				if ($fileSizeInBytes > $allowedSizeInBytes) {
					throw KenedoValidationException::forProperty($this,  KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file must not be bigger than %s KB.',$this->getPropertyDefinition('maxFileSizeKb')) );
				}

			}

			// Check file mime-type
			if ($this->getPropertyDefinition('allowedMimeTypes')) {

				$mimeType = KenedoFileHelper::getMimeType( $file['tmp_name'] );

				// Mime type determination may not be available on the system, only check if possible
				if ($mimeType && !in_array($mimeType, $this->getPropertyDefinition('allowedMimeTypes', array()))) {
					throw KenedoValidationException::forProperty($this,  KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file has an invalid MIME-Type. MIME-Type is %s. Allowed are %s.',$mimeType, implode(', ',$this->getPropertyDefinition('allowedMimeTypes', array()))) );
				}

			}

			if ($this->getPropertyDefinition('allowedExtensions')) {

				$extension = KenedoFileHelper::getExtension( $filename = $file['name'] );

				if (!in_array($extension,$this->getPropertyDefinition('allowedExtensions', array()))) {
					throw KenedoValidationException::forProperty($this,  KText::sprintf('The file for %s is not valid.',$this->getPropertyDefinition('label')). ' '.KText::sprintf('The file has an invalid extension of %s. Allowed are %s.',$extension, implode(', ',$this->getPropertyDefinition('allowedExtensions'))) );

				}

			}

		}

		return true;

	}

	/**
	 * Stores the file this property was given, and LETS GO OF IT either way.
	 *
	 * Same contract as KenedoPropertyImage::store(), and for the same reason: a file belongs to one
	 * store, the memoized property object does not, and a file left on it is written onto the next
	 * record stored in the request - or, once its source is gone, fails every store after it.
	 *
	 * @param $data
	 * @return bool
	 * @throws Exception In case a delete flag is sent even though prop is set not be deletable
	 * @see KenedoPropertyImage::store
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
		$currentFileName = $this->getCurrentFilename($data->id);
		$recordId = $data->{$this->model->getTableKey()};

		// Create the storage folder if needed
		if (!is_dir($storageFolder)) {
			$success = mkdir($storageFolder, 0777, true);
			if (!$success) {
				throw KenedoSystemException::logged(KText::sprintf('Could not create the file folder for %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $storageFolder));
			}
		}

		// Get the uploaded file's info (This is the typical array you'd get from $_FILES['your_file'])
		$file = $this->getFile();

		// If the user checked the 'delete' checkbox, delete the item
		if ($shouldDelete) {

			if (!$canDelete) {
				throw new Exception('User tried to delete a file that should not be deletable (by settings)');
			}

			$fileToRemove = $storageFolder.'/'.$currentFileName;

			// Go on and delete the file (if it exists, otherwise just let it be)
			if (is_file($fileToRemove)) {

				$success = unlink($fileToRemove);

				if (!$success) {
					throw KenedoSystemException::logged(KText::sprintf('Could not remove the file for field %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $fileToRemove));
				}

			}

			// Set the file name storage field to empty (if we store the file name)
			if ($this->savesFilename()) {
				$data->{$this->propertyName} = '';
				$this->updateFilenameBaseTable($recordId, '');
			}

			return true;

		}


		// If the user uploaded no file, all stays the same for our prop.
		if (empty($file['tmp_name'])) {

			// Just sneak in the file name in the data object (just in case the data is used after storing)
			$data->{$this->propertyName} = $this->getCurrentFilename($recordId);

			return true;

		}

		// A PRODUCT TRANSFER RE-DELIVERING THE SAME FILE CHANGES NOTHING. An exact import (staging to
		// live, or a product onto itself) hands every record its packaged file again; with 'appendSerial'
		// that minted a new name and removed the old file each time, so a picture's address - and every
		// link, cache entry and page pointing at it - changed although the picture had not.
		// Only for the record's OWN file: a record new to this site was written with the source's file name
		// (see isFileNameUsedByAnotherRecord), and where the source product is on the site too that name is
		// the original's file - keeping it made the import share it, and deleting the import deleted the
		// original's picture. Such a record gets a name of its own below.
		if (!empty($file['fromTransfer']) && $currentFileName !== '' && !$this->isFileNameUsedByAnotherRecord($currentFileName, $recordId)) {
			$existingPath = $storageFolder . '/' . $currentFileName;
			if (is_file($existingPath) && is_readable($file['tmp_name']) && hash_file('sha256', $existingPath) === hash_file('sha256', $file['tmp_name'])) {
				$data->{$this->propertyName} = $currentFileName;
				return true;
			}
		}

		// Prepare the filename (there are a few settings that control how the file name is 'built' together)
		$newFileName = $this->getNewFileName($data);

		// Figure out the full filesystem path for the file
		$destinationPath = $storageFolder . '/' . $newFileName;

		// THE SOURCE, when the source is what is wrong - see KenedoPropertyImage::storeFile for the
		// failure that taught this: a message about the data folder's permissions for a file that had
		// simply been cleaned up somewhere else.
		if (!is_readable($file['tmp_name'])) {
			throw KenedoSystemException::logged(KText::sprintf('The file for field %s could not be stored because it is no longer at %s.', $this->getPropertyDefinition('label'), $file['tmp_name']));
		}

		// Move the file from tmp to destination
		$moveSuccess = rename($file['tmp_name'], $destinationPath);

		// Send false and feedback if moving didn't go well
		if (!$moveSuccess) {
			throw KenedoSystemException::logged(KText::sprintf('Could not store file for field %s in %s. Please check if your data folder and its content are writable and try again.', $this->getPropertyDefinition('label'), $destinationPath));
		}

		// Put file permissions to 0775 (it allows for having shared write permissions when you organise unix groups nicely)
		chmod($destinationPath, 0775);

		// Save the file name in table if configured for that
		if ($this->savesFilename()) {
			$this->updateFilenameBaseTable($recordId, $newFileName);
		}

		// Add the file name to the data object (just in case someone uses this object right after storing)
		$data->{$this->propertyName} = $newFileName;

		// If the file name changed (because of the 'appendSerial' setting or anything else), remove the old file -
		// unless another record names it: then it is that record's file, not this one's previous one (the
		// import trap, @see KenedoProperty::isFileNameUsedByAnotherRecord).
		if ($currentFileName && $currentFileName != $newFileName && !$this->isFileNameUsedByAnotherRecord($currentFileName, $recordId)) {

			// After the commit: a rollback brings the old name back, and its file has to be there then
			$path = $storageFolder . '/' . $currentFileName;
			KenedoPlatform::getDb()->deferUntilCommit(function() use ($path) {
				$this->removeFiles(array($path));
			});

		}

		return true;

	}

	/**
	 * @param object $data
	 * @param int $newId
	 * @param int $oldId
	 * @return bool
	 */
	public function copy($data, $newId, $oldId) {

		$data = clone $data;

		$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';

		KLog::log($logPrefix.'Checking if there is a file. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

		$filename = $data->{$this->propertyName};

		// If there is no filename, there is nothing to copy
		if(empty($filename)) {
			KLog::log($logPrefix.'No file, moving on. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');
			return true;
		}

		// get newFilename
		$newFilename = $this->_getNewFileNameForCopy($data, $newId); // method rewrite without FILES array use
		$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';
		KLog::log($logPrefix.'Got a file, new filename will be "'.$newFilename.'". Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

		$directory = $this->getPropertyDefinition('dirBase');

		// If the source file is gone, then warn in log file, but don't abort (just don't copy)
		if (!is_file($directory.'/'.$filename)) {
			$msg = $logPrefix.'Issue with copying: Data shows there is a file, but we do not find it where it should be. Record ID was '.$oldId.'. Ignoring it for copying. Path was "'.$directory.'/'.$filename.'"';
			KLog::log($msg, 'warning');
			KLog::log($msg, 'custom_copying');

			// Do store in any case (because we might deal with a prop using storeExternally and the table has just this column and there must be a row for the record)
			$data->{$this->propertyName} = '';
			$data->{$this->model->getTableKey()} = $newId;

			return $this->copyFilenameInTable($data, $newId, $oldId);

		}

		if (!is_writable($directory)) {
			$feedback = 'Cannot copy the file for "'.$this->getPropertyDefinition('label').'" because folder "'.$directory.'" is not writable.';
			KLog::log($logPrefix.$feedback, 'custom_copying');
			throw KenedoSystemException::logged($feedback);
		}

		$result = copy($directory.'/'.$filename,$directory.'/'.$newFilename);

		if ($result === false) {

			$error = error_get_last();

			if ($error) {
				$msg = $logPrefix.'Copying file failed. Last PHP error message was '.$error['message'].'. Source path was "'.$directory.'/'.$filename.'". Destination path was '.$directory.'/'.$newFilename;
			}
			else {
				$msg = $logPrefix.'Copying file failed. No PHP error message was issued. Source path was "'.$directory.'/'.$filename.'". Destination path was '.$directory.'/'.$newFilename;
			}

			KLog::log($msg, 'custom_copying');

			throw KenedoSystemException::logged($msg);

		}

		// Prepare the data for copying the value in the DB table
		$data->{$this->propertyName} = $newFilename;
		$data->{$this->model->getTableKey()} = $newId;

		// This method handles setting an error if needed
		return $this->copyFilenameInTable($data, $newId, $oldId);

	}

	/**
	 * Helper function for copy to avoid code duplication
	 * @param object $data
	 * @param int $newId
	 * @param int $oldId
	 * @return bool
	 */
	protected function copyFilenameInTable($data, $newId, $oldId) {

		// If it's an externally stored prop, just let the parent handle storing
		if ($this->getPropertyDefinition('storeExternally')) {
			return parent::copy($data, $newId, $oldId);
		}

		// store locally otherwise
		$db = KenedoPlatform::getDb();

		$tableName = $this->model->getTableName();
		$keyName = $this->model->getTableKey();

		// Make sure that NULL values are in fact stored as NULL (just in case, normally we store an empty string when no file)
		if ($data->{$this->propertyName} === NULL) {
			$value = 'NULL';
		}
		else {
			$value = "'".$db->getEscaped($data->{$this->propertyName})."'";
		}

		try {
			// KenedoModel::copy() inserted the new base row before it called any property, so this is
			// an UPDATE. The upsert it used to be failed on any table with a NOT NULL column without a
			// default - MySQL checks the INSERT half even when the row exists - which is every
			// childentries table's parent key ("Field 'product_id' doesn't have a default value" on
			// copying a product whose gallery has a picture). Same reasoning as updateFilenameBaseTable().
			$query = "
			UPDATE `".$tableName."`
			SET `".$this->propertyName."` = ".$value."
			WHERE `".$keyName."` = '".$db->getEscaped($newId)."'";
			$db->setQuery($query);
			$db->query();
		}
		catch(Exception $e) {
			$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';
			KLog::log($logPrefix.'SQL error during data copying. Error was '.$db->getErrorMsg(), 'custom_copying');
			throw KenedoSystemException::logged($logPrefix.'SQL error during file data copying. Error was '.$db->getErrorMsg());
		}

		$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';
		KLog::log($logPrefix.'Copying successful - ' . KLog::time('ModelCopyMethod'), 'custom_copying');
		return true;
	}

	/**
	 * Method gets filename for new file object copy
	 * @param $data
	 * @param $newId
	 * @return string
	 */
	protected function _getNewFileNameForCopy($data, $newId) {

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
		else {
			$basedir = $this->getPropertyDefinition('dirBase');
			$originalFileBase = $newFilename;
			$i = 1;
			while (file_exists($basedir.'/'.$newFilename.'.'.$fileExtension)) {
				$newFilename = $originalFileBase.'-'.$i;
				$i++;
			}
		}

		return $newFilename.'.'.$fileExtension;

	}

	/**
	 * Checks settings and current file upload and figures out the right file name to store.
	 * @param object $data
	 * @return string
	 */
	protected function getNewFileName( $data ) {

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
			$newFilename = $data->id;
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

		return $newFilename.'.'.$fileExtension;

	}

	/**
	 * Gives you the file name that is currently stored in the DB
	 * @param mixed $id Model record ID
	 * @return string
	 */
	protected function getCurrentFilename($id) {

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
		$filename = (string)$db->loadResult();

		return $filename;

	}

	/**
	 * This updates the column storing the filename in the base table (necessary since properties store AFTER the
	 * KenedoModel stores 'base' data.
	 * @param mixed $id
	 * @param string $filename
	 * @throws Exception If $id is falseish
	 */
	protected function updateFilenameBaseTable($id, $filename) {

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

		if ($this->getPropertyDefinition('storeExternally')) {

			// A side-table row may not exist yet, so it is upserted.
			$query = "
				INSERT INTO `".$table."` 
				SET `".$keyColumn."` = '".$db->getEscaped($id)."', `".$this->propertyName."` = '".$db->getEscaped($filename)."' 
				ON DUPLICATE KEY UPDATE `".$this->propertyName."` = '".$db->getEscaped($filename)."' ";

		}
		else {

			// The column lives on the MODEL's own table, whose row KenedoModel::store() inserted
			// before it called any property - so this is an update, and writing it as one matters.
			// MySQL validates the INSERT half of "INSERT ... ON DUPLICATE KEY UPDATE" even when the
			// duplicate is certain and the update is what will run: every column the INSERT omits
			// must have a default. So a model with a NOT NULL column that has none - the parent key
			// of any childentries table, for one - could not save a file property at all
			// ("Field 'product_id' doesn't have a default value"), although the row it was updating
			// was sitting right there. Found on a customization's own summary-panel downloads.
			$query = "
				UPDATE `".$table."`
				SET `".$this->propertyName."` = '".$db->getEscaped($filename)."'
				WHERE `".$keyColumn."` = '".$db->getEscaped($id)."'";

		}

		$db->setQuery($query);
		$db->query();

	}

}