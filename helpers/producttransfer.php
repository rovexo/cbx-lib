<?php

use Rovexo\CbxCore\Catalog\Transfer\PackageClassNames;
use Rovexo\CbxCore\Cbx;

defined('CB_VALID_ENTRY') or die();

/**
 * Moving a product between ConfigBox installs - the package format, and the export half.
 * ====================================================================================
 *
 * A product is not one record. It is a product row, its configurator pages, their questions, those
 * questions' answers, the product's detail panes, every calculation any of them uses, the rules
 * wired through all of it, and the images and files hanging off any of those records. Exporting
 * "the product" means all of that, and importing it means putting all of it back somewhere the IDs
 * are already taken.
 *
 * WHAT THE PACKAGE IS
 *
 *   manifest.json              what is in here, and which CBX built it
 *   products/<id>.json         one product's whole graph
 *   files/<path>               the images and files, under their data-store-relative paths
 *
 * A zip, because the files have to travel with the records; JSON inside, because a package outlives
 * the release that wrote it and someone will need to read one.
 *
 * WHY THE EXPORT WALKS PROPERTIES RATHER THAN TABLES
 *
 * Kenedo models describe themselves - getProperties() returns the property objects, and that list
 * already includes whatever `model_property_customization/` added on this install. So an export
 * driven by properties carries a site's custom fields without knowing they exist, and a table-driven
 * one would have to be taught about each. Every question this exporter asks - what do you point at,
 * what files do you own, what child entries hang off you - is a question put to a property. The
 * import decides what it may CREATE by the same declarations: a record is admitted only through a
 * relation the target install's own models declare, never from a list of model names.
 *
 *   @see KenedoModel::getExportData          the per-record walk
 *   @see KenedoProperty::getExportReference  what a property points at
 *   @see KenedoProperty::getPropertyFilePaths what files it owns
 *   @see KenedoProperty::getTransferChildRelation what an import may create, mirrored per property
 *
 * THE THREE KINDS OF REFERENCE, which is the whole difficulty
 *
 *   1. INTO the package  - a page names its product, an answer names its question, a rule names an
 *      answer. On import these are re-aimed at the newly created records. Which reference is of this
 *      kind is decided by whether the thing it points at is IN THE PACKAGE, not by which model it
 *      is: a product that references another product as an add-on is referencing something outside.
 *
 *   2. OUT of the package - a tax class, a customer group, a product list. These are NEVER created by
 *      an import; the target install's own records are used. They are matched by a display name the
 *      two installs can agree on, and an unmatched one is reported rather than guessed at.
 *
 *   3. Not a reference at all - a pseudo join stores an option's own string key (a template folder
 *      name, a connector name). Nothing to re-aim; it either exists on the target or it does not.
 *
 * @see ConfigboxProductTransferImportHelper for the import half
 * @see ConfigboxProductTransferValidationHelper for what is checked before anything is written
 */
class ConfigboxProductTransferHelper {

	/**
	 * Package format version. Bumped when the on-disk shape changes in a way an older reader could
	 * not cope with; the importer refuses a package newer than it knows.
	 *
	 * Version 2 (CBX 4.2): a package names models by their classes under the namespace
	 * (Rovexo\CbxCore\Catalog\Models\ProductsModel) where version 1 had the names from before the namespaces
	 * (ConfigboxModelProducts): `modelName` of every node, `model` of every reference, the keys of `ownedIds`.
	 * Version 1 is still read - readProductPackage() hands out every package with today's names. A site that
	 * has not been updated refuses a version 2 package and says to update, as for any newer format.
	 *
	 * @see \Rovexo\CbxCore\Catalog\Transfer\PackageClassNames
	 */
	const FORMAT_VERSION = 2;

	const MANIFEST_NAME = 'manifest.json';

	// ---------------------------------------------------------------------------------------------
	// Diagnostics
	// ---------------------------------------------------------------------------------------------

	/**
	 * Where this feature's failures and silent adjustments go.
	 *
	 * Its own file rather than 'product_transfer', which KLog does not know and therefore drops into
	 * configbox_general.log alongside everything else. A custom_* level is the framework's own way of
	 * claiming a file without editing it (see ConfigboxChatAdvisorHelper).
	 */
	const LOG_CHANNEL = 'custom_product_transfer';

	/**
	 * One step of an export or an import, for the debug log.
	 *
	 * DEBUG LEVEL DELIBERATELY: KLog drops these unless the install has debug mode on, so a shop that
	 * transfers a product a month writes nothing, and a developer chasing a failure turns debug on and
	 * gets the whole sequence. What goes in here is what you would want to know AFTER a failure - the
	 * step reached, and the counts, since "it imported 0 answers" is the kind of thing no error message
	 * ever says and every diagnosis needs.
	 *
	 * Messages start with "Product export:" / "Product import:" so one grep finds the feature's whole
	 * story in a log file it shares with everything else.
	 *
	 * @param string $message
	 * @return void
	 */
	public static function trace($message) {
		KLog::log($message, 'debug');
	}

	/**
	 * Something that failed, or that was adjusted without asking.
	 *
	 * Always written, whatever the debug setting: this is the record that a transfer did something the
	 * operator would want to know about, and it is worth nothing if it only exists on installs that
	 * happened to have debug on at the time.
	 *
	 * @param string $message
	 * @return string The log identifier, so a caller can put it in the reason it reports
	 */
	public static function logProblem($message) {
		return (string) KLog::log($message, self::LOG_CHANNEL);
	}

	/**
	 * The one refusal for "the export could not be written", wherever it is noticed.
	 *
	 * A VALIDATION FAILURE, NOT A SYSTEM ONE, and the distinction is the whole point of having both types.
	 * The caller named this path, so the cause goes to the caller: as a system exception it arrived as "A
	 * system error occurred. See identifier abc" - an apology plus a log lookup, for a mistake in the
	 * argument they had just typed. The full detail (the libzip status, the stat results) goes to the
	 * transfer log as well, because that is where somebody looks afterwards.
	 *
	 * @param string $zipPath
	 * @param string $status  ZipArchive::getStatusString()
	 * @param string $what    What was being written, when it is worth naming
	 * @return KenedoValidationException
	 */
	protected static function writeFailure($zipPath, $status, $what = '') {

		self::logProblem('Product export: could not write '.($what !== '' ? $what.' into ' : '').'"'.$zipPath.'". '
			.'ZipArchive status: '.$status.'. '.self::describeWriteTarget($zipPath));

		return new KenedoValidationException(KText::sprintf('The export could not be written to %s. %s',
			$zipPath, self::describeWriteTarget($zipPath)));

	}

	/**
	 * Why a path could not be written, as far as the filesystem will say.
	 *
	 * Every "could not open the zip" support case is one of: the directory is not there, it is there
	 * and not writable, or the file itself exists and is not writable. Reporting which one turns a
	 * dead end into a fix, and it costs three stat calls at a moment that has already failed.
	 *
	 * @param string $path
	 * @return string
	 */
	protected static function describeWriteTarget($path) {

		$dir = dirname($path);

		if (!is_dir($dir)) {
			return 'Its directory "'.$dir.'" does not exist.';
		}

		if (!is_writable($dir)) {
			return 'Its directory "'.$dir.'" exists but is not writable by the web/CLI user ('
				.(function_exists('posix_getpwuid') && function_exists('posix_geteuid')
					? (string) (posix_getpwuid(posix_geteuid())['name'] ?? '?') : 'user unknown').').';
		}

		if (is_file($path) && !is_writable($path)) {
			return 'The file already exists and is not writable.';
		}

		return 'Its directory exists and is writable, so the cause is elsewhere - disk space and open-file limits are worth checking.';

	}

	/**
	 * Where to look, in one sentence - resolved through the platform, never hardcoded.
	 *
	 * This text ends up in what the CLI prints and what an MCP tool returns, and those run on Joomla,
	 * WordPress, Magento 2 and standalone, whose log directories are in four different places. Naming
	 * one of them would be right on a quarter of installs.
	 *
	 * @return string
	 */
	public static function getLogHint() {

		$dir = KenedoPlatform::p()->getLogPath().'/configbox';

		return 'Logs are in '.$dir.': custom_product_transfer.log (what this feature adjusted or refused), '
			.'configbox_errors.log (system failures, found by the identifier in the message above), and - with '
			.'ConfigBox debug mode on - configbox_debug.log for the step-by-step trace (grep "Product export:" '
			.'or "Product import:").';

	}

	// ---------------------------------------------------------------------------------------------
	// Version identity
	// ---------------------------------------------------------------------------------------------

	/**
	 * The two version numbers that decide whether a package fits this install.
	 *
	 * Both come from #__cbx_system_vars, because those are the numbers that say what the
	 * SCHEMA is - the file version of the component says what the code is, and a package cares about
	 * the shape of the tables it is going into. The customization one matters just as much: a site
	 * with a customization layer has columns and models the exporting site may not have had.
	 *
	 * @return array{core:string|null, customization:string|null}
	 * @see ConfigboxUpdateHelper::getUpdateStatus
	 */
	public static function getVersionInfo() {

		return array(
			'core'          => ConfigboxSystemVars::getVar('latest_update_version'),
			'customization' => ConfigboxSystemVars::getVar('latest_customization_update_version'),
		);

	}

	// ---------------------------------------------------------------------------------------------
	// Export
	// ---------------------------------------------------------------------------------------------

	/**
	 * Writes a transfer package for the given products.
	 *
	 * @param int[]  $productIds
	 * @param string $zipPath  Where to write. The file is replaced if it exists.
	 * @return array{path:string, products:array, fileCount:int}
	 * @throws KenedoSystemException if the package cannot be written
	 * @throws KenedoValidationException if a product does not exist
	 */
	public static function exportProducts(array $productIds, $zipPath) {

		if (!$productIds) {
			throw new KenedoValidationException(KText::_('Select at least one product to export.'));
		}

		if (!class_exists('ZipArchive')) {
			throw KenedoSystemException::logged('Product export needs the PHP zip extension, which is not installed.');
		}

		$dirDataStore = KenedoPlatform::p()->getDirDataStore();

		$zip = new ZipArchive();

		$opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

		if ($opened !== true) {

			// A VALIDATION FAILURE, NOT A SYSTEM ONE, and the distinction is the whole point of having
			// both types. The caller named this path; "the directory does not exist" is something they can
			// fix and therefore something they get told. As a system exception it came out as "A system
			// error occurred. See identifier abc" - with the actual answer sitting in a log file, for a
			// mistake the caller made in the argument they just typed.
			self::logProblem('Product export: could not open "'.$zipPath.'" for writing - ZipArchive::open '
				.'returned '.$opened.'. '.self::describeWriteTarget($zipPath));

			throw new KenedoValidationException(KText::sprintf('The export could not be written to %s. %s',
				$zipPath, self::describeWriteTarget($zipPath)));

		}

		self::trace('Product export: started for product(s) '.implode(', ', $productIds).' into "'.$zipPath.'".');

		$manifestProducts = array();

		// Collected across all products and de-duplicated: two products sharing an image should carry
		// it once, and the same file must not be added to the zip twice.
		$filePaths = array();

		foreach ($productIds as $productId) {

			$package = self::buildProductPackage((int)$productId);

			self::trace('Product export: built product '.(int)$productId.' - '.self::describePackageContents($package).'.');

			$json = json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

			if ($json === false) {
				throw KenedoSystemException::logged('Could not encode product '.$productId.' for export: '.json_last_error_msg());
			}

			$zip->addFromString('products/'.(int)$productId.'.json', $json);

			foreach ($package['filePaths'] as $relativePath) {
				$filePaths[$relativePath] = true;
			}

			$manifestProducts[] = array(
				'id'    => $package['productId'],
				'sku'   => $package['sku'],
				'title' => $package['title'],
			);

		}

		$missingFiles = array();

		foreach (array_keys($filePaths) as $relativePath) {

			$absolutePath = $dirDataStore.$relativePath;

			// A file that vanished between being listed and being read is recorded rather than fatal -
			// the operator gets a package they can still use, and a note about what is not in it.
			if (!is_file($absolutePath) || !is_readable($absolutePath)) {
				$missingFiles[] = $relativePath;
				self::logProblem('Product export: "'.$absolutePath.'" is referenced by a record but is '
					.(is_file($absolutePath) ? 'not readable' : 'not there').' - the package is written without it.');
				continue;
			}

			$zip->addFile($absolutePath, 'files'.$relativePath);

		}

		$manifest = array(
			'formatVersion' => self::FORMAT_VERSION,
			'exportedAt'    => gmdate('c'),
			'source'        => array(
				// The host's name, for whoever reads it
				'platform'      => KenedoPlatform::getName(),
				'versions'      => self::getVersionInfo(),
			),
			'products'      => $manifestProducts,
			'fileCount'     => count($filePaths) - count($missingFiles),
			'missingFiles'  => $missingFiles,
		);

		$zip->addFromString(self::MANIFEST_NAME, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		// THIS IS WHERE A BAD TARGET SURFACES, not at open(). ZipArchive::open with CREATE returns true
		// without touching the filesystem - libzip does the writing in close() - so a missing directory or
		// a read-only mount is reported here, and only here. Found by pointing the export at a directory
		// that does not exist and getting "A system error occurred" from a close() that was still typed as
		// a system failure while the open() above had been carefully fixed and never fires.
		if ($zip->close() !== true) {
			throw self::writeFailure($zipPath, $zip->getStatusString());
		}

		self::trace('Product export: wrote "'.$zipPath.'" - '.count($manifestProducts).' product(s), '
			.$manifest['fileCount'].' file(s), '.count($missingFiles).' missing, '
			.(is_file($zipPath) ? filesize($zipPath) : 0).' bytes.');

		return array(
			'path'      => $zipPath,
			'products'  => $manifestProducts,
			'fileCount' => $manifest['fileCount'],
		);

	}

	/**
	 * Adds ONE product to a package that is being built across several requests.
	 *
	 * WHY EXPORT IS INCREMENTAL AT ALL. `exportProducts()` writes the whole package inside one request.
	 * That is fine for one small product and a bad bet for anything else: a catalogue's worth of
	 * products, their calculations and their images can outlast the 60 seconds a CDN or reverse proxy
	 * in front of the site will wait, and the operator is left with a dead connection and no idea
	 * whether the export happened. So the polled path calls this once per product, the same way an
	 * import advances one product per request.
	 *
	 * The zip is opened and closed around every product rather than held open across requests: there is
	 * no request to hold it in. `ZipArchive::CREATE` without `OVERWRITE` appends to what is already
	 * there, which is what makes the accumulation work.
	 *
	 * Returns the product's manifest entry and the files it wanted, so the caller can accumulate both
	 * for `finishPackage()` - the manifest cannot be written until every product has been added.
	 *
	 * @param string $zipPath
	 * @param int    $productId
	 * @return array{entry:array, filePaths:string[], missingFiles:string[]}
	 * @throws KenedoValidationException if there is no such product
	 * @throws KenedoSystemException if the package cannot be written
	 */
	public static function addProductToPackage($zipPath, $productId) {

		if (!class_exists('ZipArchive')) {
			throw KenedoSystemException::logged('Product export needs the PHP zip extension, which is not installed.');
		}

		$zip = new ZipArchive();

		$opened = $zip->open($zipPath, ZipArchive::CREATE);

		if ($opened !== true) {

			// Same reasoning as exportProducts: the target came from the caller, so the cause goes to the
			// caller. @see exportProducts
			self::logProblem('Product export: could not open "'.$zipPath.'" to add product '.(int)$productId
				.' - ZipArchive::open returned '.$opened.'. '.self::describeWriteTarget($zipPath));

			throw new KenedoValidationException(KText::sprintf('The export could not be written to %s. %s',
				$zipPath, self::describeWriteTarget($zipPath)));

		}

		$package = self::buildProductPackage((int)$productId);

		self::trace('Product export: adding product '.(int)$productId.' to "'.$zipPath.'" - '
			.self::describePackageContents($package).'.');

		$json = json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		if ($json === false) {
			$zip->close();
			throw KenedoSystemException::logged('Could not encode product '.$productId.' for export: '.json_last_error_msg());
		}

		$zip->addFromString('products/'.(int)$productId.'.json', $json);

		$dirDataStore = KenedoPlatform::p()->getDirDataStore();
		$missingFiles = array();
		$added = array();

		foreach ($package['filePaths'] as $relativePath) {

			// Two products can share an image. `locateName` is what keeps the second one from adding a
			// duplicate entry - the single-request version de-duplicated with an array it held in memory,
			// which is not available to a caller that is one request per product.
			if ($zip->locateName('files'.$relativePath) !== false) {
				continue;
			}

			$absolutePath = $dirDataStore.$relativePath;

			if (!is_file($absolutePath) || !is_readable($absolutePath)) {
				$missingFiles[] = $relativePath;
				self::logProblem('Product export: "'.$absolutePath.'" is referenced by product '.(int)$productId
					.' but is '.(is_file($absolutePath) ? 'not readable' : 'not there').' - the package is written without it.');
				continue;
			}

			$zip->addFile($absolutePath, 'files'.$relativePath);
			$added[] = $relativePath;

		}

		if ($zip->close() !== true) {
			throw self::writeFailure($zipPath, $zip->getStatusString(), 'product '.(int)$productId);
		}

		self::trace('Product export: product '.(int)$productId.' written - '.count($added).' file(s) added, '
			.count($missingFiles).' missing.');

		return array(
			'entry' => array(
				'id'    => $package['productId'],
				'sku'   => $package['sku'],
				'title' => $package['title'],
			),
			'filePaths'    => $added,
			'missingFiles' => $missingFiles,
		);

	}

	/**
	 * Writes the manifest, which is what turns a directory of product JSON into a package.
	 *
	 * Called once, after the last product. Until it runs the zip has no manifest and `readManifest()`
	 * refuses it as "not a ConfigBox product package" - which is the behaviour we want for a half-built
	 * export somebody stumbles on.
	 *
	 * @param string  $zipPath
	 * @param array[] $manifestProducts  accumulated `entry` values from addProductToPackage()
	 * @param int     $fileCount
	 * @param array   $missingFiles
	 * @return array{path:string, products:array[], fileCount:int}
	 * @throws KenedoSystemException if the package cannot be written
	 */
	public static function finishPackage($zipPath, array $manifestProducts, $fileCount, array $missingFiles = array()) {

		$zip = new ZipArchive();

		if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
			throw KenedoSystemException::logged('Could not open "'.$zipPath.'" to finish the export.');
		}

		$manifest = array(
			'formatVersion' => self::FORMAT_VERSION,
			'exportedAt'    => gmdate('c'),
			'source'        => array(
				// The host's name, for whoever reads it
				'platform' => KenedoPlatform::getName(),
				'versions' => self::getVersionInfo(),
			),
			'products'      => $manifestProducts,
			'fileCount'     => (int)$fileCount,
			'missingFiles'  => array_values(array_unique($missingFiles)),
		);

		$zip->addFromString(self::MANIFEST_NAME, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		if ($zip->close() !== true) {
			throw self::writeFailure($zipPath, $zip->getStatusString(), 'the manifest');
		}

		return array(
			'path'      => $zipPath,
			'products'  => $manifestProducts,
			'fileCount' => (int)$fileCount,
		);

	}

	/**
	 * Builds one product's part of the package: its record graph, the calculations it uses, the list
	 * of files to carry, and every reference classified as into or out of the package.
	 *
	 * @param int $productId
	 * @return array
	 * @throws KenedoValidationException if there is no such product
	 */
	protected static function buildProductPackage($productId) {

		$productModel = KenedoModel::getModel('ConfigboxModelProducts');

		$product = $productModel->getRecord($productId);

		if (!$product) {
			throw new KenedoValidationException(KText::sprintf('Product %s does not exist.', $productId));
		}

		// The record graph: product -> pages -> questions, plus everything the properties hang off
		// them (answers via childentries, detail panes, images, files).
		$tree = $productModel->getExportData($productId);

		// Which records the package actually contains, per model. This is what decides whether a given
		// reference points into the package or out of it.
		$ownedIds = array();
		self::collectOwnedIds($tree, $ownedIds);

		// Calculations are reached through calculation properties rather than through the record tree,
		// so they are collected separately - and they bring their own type-specific payload.
		$calculations = self::collectCalculations($productId, $tree);

		foreach ($calculations as $calculation) {
			$ownedIds[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class][] = (int)$calculation['record']['id'];
		}

		// Now every reference in the tree can be classified, because we know what is in the package.
		$externalReferences = array();
		self::classifyReferences($tree, $ownedIds, 'product', $externalReferences);

		$filePaths = array();
		self::collectFilePaths($tree, $filePaths);

		return array(
			'productId'          => (int)$productId,
			'sku'                => $product->sku ?? '',
			'title'              => self::getRecordTitle($product),
			'tree'               => $tree,
			'calculations'       => $calculations,
			'ownedIds'           => $ownedIds,
			'externalReferences' => $externalReferences,
			'filePaths'          => array_values(array_unique($filePaths)),
		);

	}

	/**
	 * A fingerprint of a product with everything a package carries: it changes when any of that changes.
	 *
	 * @param int $productId
	 * @return string
	 */
	public static function getFingerprint($productId) {
		// Over the names as package format 1 had them: a fingerprint is kept (the working copy of the builder)
		// and compared later, and one made before the update must still match. @see PackageClassNames::inOldNames()
		return hash('sha256', (string) json_encode(self::getContentForHashes($productId)));
	}

	/**
	 * What a package of the product would hold, without what is only the outcome of a check.
	 *
	 * @param int $productId
	 * @return array As buildProductPackage()
	 */
	public static function getContent($productId) {

		$content = json_decode((string) json_encode(self::buildProductPackage((int) $productId)), true);

		$clean = function(array &$values) use (&$clean) {
			unset($values['last_run_at'], $values['last_result'], $values['last_diff']);
			foreach ($values as &$value) {
				if (is_array($value)) {
					$clean($value);
				}
			}
		};
		$clean($content);

		return $content;
	}

	/**
	 * getContent() for a hash that is kept and compared later: with the class names as package format 1 had
	 * them, so that a hash made by an older version of the component matches one made now.
	 *
	 * @param int $productId
	 * @return array
	 */
	public static function getContentForHashes($productId) {
		return Cbx::get(PackageClassNames::class)->inOldNames(self::getContent($productId));
	}

	/**
	 * The calculations a product uses or owns, those they use themselves included.
	 *
	 * @param int $productId
	 * @return int[]
	 */
	public static function getCalculationIds($productId) {

		$tree = KenedoModel::getModel('ConfigboxModelProducts')->getExportData((int) $productId);

		return array_map(function($calculation) {
			return (int) $calculation['record']['id'];
		}, self::collectCalculations((int) $productId, $tree));
	}

	/**
	 * What a built package holds, as one line for the log.
	 *
	 * Counts per model rather than a total, because the counts are what make a later failure legible:
	 * "13 questions, 0 answers" says the answers never made it out of the source, and no error message
	 * anywhere says that.
	 *
	 * @param array $package As buildProductPackage returned it
	 * @return string
	 */
	protected static function describePackageContents(array $package) {

		$parts = array();

		foreach ($package['ownedIds'] as $modelName => $ids) {
			$parts[] = count($ids).' '.self::getShortModelName($modelName);
		}

		$parts[] = count($package['externalReferences']).' outward reference(s)';
		$parts[] = count($package['filePaths']).' file(s)';

		return implode(', ', $parts);

	}

	/**
	 * Walks the record tree and notes every record's model and ID.
	 *
	 * @param object $node
	 * @param array  $ownedIds Collected as [modelClass => int[]]
	 * @return void
	 */
	protected static function collectOwnedIds($node, array &$ownedIds) {

		$model = KenedoModel::getModel($node->modelName);
		$key = $model->getTableKey();

		if (isset($node->record->{$key})) {
			$ownedIds[$node->modelName][] = (int)$node->record->{$key};
		}

		foreach ($node->childRecords as $childNode) {
			self::collectOwnedIds($childNode, $ownedIds);
		}

		foreach ($node->propertyChildEntries as $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::collectOwnedIds($entryNode, $ownedIds);
			}
		}

	}

	/**
	 * Gathers the calculations this product uses, with their type-specific payload.
	 *
	 * Two sources, because neither alone is complete: the calculations table knows which belong to
	 * the product, and the questions and answers know which they reference - and a referenced
	 * calculation may belong to no product at all (most of them do not; product_id is nullable and
	 * has been NULL for anything created before it was recorded).
	 *
	 * @param int    $productId
	 * @param object $tree
	 * @return array[]
	 */
	protected static function collectCalculations($productId, $tree) {

		$db = KenedoPlatform::getDb();

		$calculationIds = array();

		// Owned by the product
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_calculations` WHERE `product_id` = :productId", array('productId' => (int)$productId));
		foreach ($db->loadResultList() as $id) {
			$calculationIds[(int)$id] = true;
		}

		// Referenced from anywhere in the record tree
		self::collectReferencedCalculationIds($tree, $calculationIds);

		$calculations = array();

		// Referenced calculations can themselves reference further calculations (a formula with a
		// Calculation() term, a matrix with an axis calculation), so keep resolving until nothing new
		// turns up rather than assuming one level.
		$resolved = array();

		while ($pending = array_diff_key($calculationIds, $resolved)) {

			foreach (array_keys($pending) as $calculationId) {

				$resolved[$calculationId] = true;

				$calculation = self::readCalculation($calculationId);

				if ($calculation === NULL) {
					continue;
				}

				$calculations[] = $calculation;

				foreach ($calculation['referencedCalculationIds'] as $furtherId) {
					$calculationIds[$furtherId] = true;
				}

			}

		}

		return $calculations;

	}

	/**
	 * Reads one calculation and whichever type-specific table holds its definition.
	 *
	 * @param int $calculationId
	 * @return array|null NULL when the calculation is gone (a dangling reference on the source)
	 */
	protected static function readCalculation($calculationId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_calculations` WHERE `id` = :id", array('id' => (int)$calculationId));
		$record = $db->loadAssoc();

		if (!$record) {
			return NULL;
		}

		$payload = array();
		$referenced = array();

		if ($record['type'] === 'formula') {

			$db->setPreparedQuery("SELECT * FROM `#__cbx_calculation_formulas` WHERE `id` = :id", array('id' => (int)$calculationId));
			$payload['formula'] = $db->loadAssoc();

			if ($payload['formula']) {
				$referenced = self::findCalculationIdsInFormula($payload['formula']['calc'] ?? '');
			}

		}
		elseif ($record['type'] === 'matrix') {

			$db->setPreparedQuery("SELECT * FROM `#__cbx_calculation_matrices` WHERE `id` = :id", array('id' => (int)$calculationId));
			$payload['matrix'] = $db->loadAssoc();

			$db->setPreparedQuery("SELECT * FROM `#__cbx_calculation_matrices_data` WHERE `id` = :id ORDER BY `ordering`", array('id' => (int)$calculationId));
			$payload['matrixData'] = $db->loadAssocList();

			foreach (array('column_calc_id', 'row_calc_id', 'calcmodel_id_multi') as $key) {
				if (!empty($payload['matrix'][$key])) {
					$referenced[] = (int)$payload['matrix'][$key];
				}
			}

		}
		elseif ($record['type'] === 'code') {

			$db->setPreparedQuery("SELECT * FROM `#__cbx_calculation_codes` WHERE `id` = :id", array('id' => (int)$calculationId));
			$payload['code'] = $db->loadAssoc();

			if ($payload['code'] && preg_match_all('/Calculation\(\s*(\d+)\s*\)/i', $payload['code']['code'] ?? '', $matches)) {
				foreach ($matches[1] as $id) {
					$referenced[] = (int)$id;
				}
			}

		}

		return array(
			'record'                   => $record,
			'payload'                  => $payload,
			'referencedCalculationIds' => array_values(array_unique($referenced)),
		);

	}

	/**
	 * Pulls the calculation IDs out of a stored formula.
	 *
	 * The formula is the same JSON term tree ConfigboxCalculation reads, and a `calculation` term
	 * holds the referenced ID in `value`. Nested function terms hold their own parameter lists, so
	 * this recurses rather than scanning the top level.
	 *
	 * PUBLIC because "which calculations does this formula name" is not a question only an export
	 * asks. A cascading product delete has to answer it too, from the other direction: before it
	 * removes a product's calculation it must know whether some OTHER product's formula still
	 * refers to it. @see ConfigboxProductDeleteHelper::getSharedCalculationBlockers
	 *
	 * @param string $formulaJson
	 * @return int[]
	 */
	public static function findCalculationIdsInFormula($formulaJson) {

		if (trim((string)$formulaJson) === '') {
			return array();
		}

		$terms = json_decode($formulaJson, true);

		if (!is_array($terms)) {
			return array();
		}

		$found = array();

		$walk = function($items) use (&$walk, &$found) {

			foreach ($items as $item) {

				if (!is_array($item)) {
					continue;
				}

				if (!isset($item['type'])) {
					$walk($item);
					continue;
				}

				if ($item['type'] === 'calculation' && !empty($item['value'])) {
					$found[] = (int)$item['value'];
				}

				if (isset($item['parameters']) && is_array($item['parameters'])) {
					$walk($item['parameters']);
				}

			}

		};

		$walk($terms);

		return array_values(array_unique($found));

	}

	/**
	 * Collects calculation IDs referenced by calculation properties and by calculation-override
	 * columns anywhere in the record tree.
	 *
	 * @param object $node
	 * @param array  $calculationIds Collected as [id => true]
	 * @return void
	 */
	protected static function collectReferencedCalculationIds($node, array &$calculationIds) {

		$model = KenedoModel::getModel($node->modelName);

		foreach ($model->getProperties() as $property) {

			$value = $node->record->{$property->propertyName} ?? NULL;

			if (is_a($property, 'KenedoPropertyCalculation')) {
				if (!empty($value)) {
					$calculationIds[(int)$value] = true;
				}
			}
			elseif (is_a($property, 'KenedoPropertyCalculationOverride')) {
				foreach (self::decodeOverrides($value) as $override) {
					if (!empty($override['calculation_id'])) {
						$calculationIds[(int)$override['calculation_id']] = true;
					}
				}
			}

		}

		foreach ($node->childRecords as $childNode) {
			self::collectReferencedCalculationIds($childNode, $calculationIds);
		}

		foreach ($node->propertyChildEntries as $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::collectReferencedCalculationIds($entryNode, $calculationIds);
			}
		}

	}

	/**
	 * Decodes an override column into a list of override rows.
	 *
	 * Both an empty column and unparseable JSON decode to nothing rather than raising: these columns
	 * predate their own validation and a malformed one must not stop an export.
	 *
	 * @param string|null $value
	 * @return array[]
	 */
	public static function decodeOverrides($value) {

		if (empty($value) || $value === '[]') {
			return array();
		}

		$decoded = json_decode($value, true);

		return is_array($decoded) ? $decoded : array();

	}

	/**
	 * Walks the tree and splits every reference into "points into the package" (left alone here; the
	 * importer re-aims it) and "points out of it" (recorded, so validation can look for it on the
	 * target and the operator hears about anything missing).
	 *
	 * @param object $node
	 * @param array  $ownedIds
	 * @param string $path     Human-readable location, for the validation report
	 * @param array  $external Collected external references
	 * @return void
	 */
	protected static function classifyReferences($node, array $ownedIds, $path, array &$external) {

		$model = KenedoModel::getModel($node->modelName);
		$recordId = $node->record->{$model->getTableKey()} ?? NULL;
		$nodePath = $path.' #'.$recordId;

		foreach ($node->references as $propertyName => $reference) {

			// A pseudo join stores a string key, not a foreign key. It never points into the package,
			// so it is always an external check: does the target have this template / connector?
			if (!empty($reference['isPseudo'])) {
				$external[] = self::describeExternalReference($node, $nodePath, $propertyName, $reference);
				continue;
			}

			// A multiselect holds many references. They are always external - a product's lists exist
			// on their own terms - so each assignment becomes its own reference, resolved by name.
			// Carrying the raw IDs across would put the product in whatever list happens to hold that
			// number on the target, which is silently wrong rather than visibly broken.
			if (!empty($reference['isMulti'])) {

				foreach ($reference['ids'] as $assignedId) {
					$single = $reference;
					$single['id'] = $assignedId;
					$single['displayValue'] = self::getDisplayValue($reference['model'], $reference['displayKey'], $assignedId);
					$external[] = self::describeExternalReference($node, $nodePath, $propertyName, $single);
				}

				continue;

			}

			$isOwned = isset($ownedIds[$reference['model']])
				&& in_array((int)$reference['id'], $ownedIds[$reference['model']], true);

			if ($isOwned) {
				// Into the package - the importer re-aims it. Nothing to validate.
				continue;
			}

			$external[] = self::describeExternalReference($node, $nodePath, $propertyName, $reference);

		}

		// Customer groups named by price and calculation overrides are external references too, and
		// they are the ones most likely to differ between a staging and a live install.
		self::classifyOverrideGroups($node, $nodePath, $external);

		foreach ($node->childRecords as $childNode) {
			self::classifyReferences($childNode, $ownedIds, $nodePath.' > '.self::getShortModelName($childNode->modelName), $external);
		}

		foreach ($node->propertyChildEntries as $propertyName => $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::classifyReferences($entryNode, $ownedIds, $nodePath.' > '.$propertyName, $external);
			}
		}

	}

	/**
	 * Records the customer groups named by this record's override columns as external references.
	 *
	 * @param object $node
	 * @param string $nodePath
	 * @param array  $external
	 * @return void
	 */
	protected static function classifyOverrideGroups($node, $nodePath, array &$external) {

		$model = KenedoModel::getModel($node->modelName);

		foreach ($model->getProperties() as $property) {

			$isOverride = is_a($property, 'KenedoPropertyCalculationOverride') || is_a($property, 'KenedoPropertyGroupPrice');

			if (!$isOverride) {
				continue;
			}

			$overrides = self::decodeOverrides($node->record->{$property->propertyName} ?? NULL);

			foreach ($overrides as $override) {

				if (empty($override['group_id'])) {
					continue;
				}

				$external[] = array(
					'path'         => $nodePath,
					'property'     => $property->propertyName,
					'model'        => \Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::class,
					'id'           => (int)$override['group_id'],
					'displayKey'   => 'title',
					'displayValue' => self::getCustomerGroupName((int)$override['group_id']),
					'isPseudo'     => false,
					'required'     => false,
				);

			}

		}

	}

	/**
	 * @param object $node
	 * @param string $nodePath
	 * @param string $propertyName
	 * @param array  $reference
	 * @return array
	 */
	protected static function describeExternalReference($node, $nodePath, $propertyName, array $reference) {

		return array(
			'path'         => $nodePath,
			'property'     => $propertyName,
			'model'        => $reference['model'],
			'modelMethod'  => $reference['modelMethod'] ?? NULL,
			'id'           => $reference['id'],
			'keyField'     => $reference['keyField'] ?? NULL,
			'displayKey'   => $reference['displayKey'],
			'displayValue' => $reference['displayValue'],
			'isPseudo'     => !empty($reference['isPseudo']),
			'required'     => !empty($reference['required']),
		);

	}

	/**
	 * The display value of a record in another model, for a reference described by name rather than ID.
	 *
	 * @param string $modelClass
	 * @param string $displayKey
	 * @param mixed  $id
	 * @return string|null
	 */
	protected static function getDisplayValue($modelClass, $displayKey, $id) {

		try {
			$model = KenedoModel::getModel($modelClass);
			$record = $model->getRecord($id);
		}
		catch (Throwable $e) {
			return NULL;
		}

		if (!$record) {
			return NULL;
		}

		if ($displayKey && !empty($record->{$displayKey})) {
			return $record->{$displayKey};
		}

		// Translatable display fields arrive under a per-language key rather than the plain one.
		return self::getRecordTitle($record) ?: NULL;

	}

	/**
	 * @param int $groupId
	 * @return string|null
	 */
	protected static function getCustomerGroupName($groupId) {

		static $names = NULL;

		if ($names === NULL) {
			$names = array();
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id`, `title` FROM `#__cbx_groups`");
			foreach ($db->loadObjectList() as $group) {
				$names[(int)$group->id] = $group->title;
			}
		}

		return $names[$groupId] ?? NULL;

	}

	/**
	 * Collects every file path named anywhere in the tree.
	 *
	 * @param object   $node
	 * @param string[] $filePaths
	 * @return void
	 */
	protected static function collectFilePaths($node, array &$filePaths) {

		foreach ($node->propertyFilePaths as $paths) {
			foreach ($paths as $path) {
				$filePaths[] = $path;
			}
		}

		foreach ($node->childRecords as $childNode) {
			self::collectFilePaths($childNode, $filePaths);
		}

		foreach ($node->propertyChildEntries as $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::collectFilePaths($entryNode, $filePaths);
			}
		}

	}

	/**
	 * A record's title in whichever language is to hand - translatable fields arrive as `title_en_GB`
	 * (KenedoLanguageHelper::getTranslationKey()) rather than `title`, so a plain read finds nothing on
	 * exactly the records worth naming.
	 *
	 * @param object $record
	 * @return string
	 */
	public static function getRecordTitle($record) {

		if (!empty($record->title)) {
			return (string)$record->title;
		}

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $languageTag) {
			$key = KenedoLanguageHelper::getTranslationKey('title', $languageTag);
			if (!empty($record->{$key})) {
				return (string)$record->{$key};
			}
		}

		return '';

	}

	/**
	 * @param string $modelName Full model class name
	 * @return string The readable part, e.g. 'Pages' for ConfigboxModelPages
	 */
	public static function getShortModelName($modelName) {
		return \Rovexo\CbxCore\Framework\Mvc\ClassNames::nameOf((string) $modelName, 'Model');
	}

	// ---------------------------------------------------------------------------------------------
	// Reading a package
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether importing this package would put PHP on this server that it is not already running.
	 *
	 * THE QUESTION THE SCOPE CHECK ACTUALLY ASKS. code:manage exists because importing a package can
	 * install PHP the engine then evaluates, and catalog:manage must not cover that. But an EXACT-mode
	 * import of a package whose code calculations are byte-identical to the ones already stored under
	 * those same ids installs nothing: the engine runs exactly what it ran a second earlier.
	 *
	 * That is not a hypothetical case, it is the ordinary one. The authoring assistant snapshots a
	 * product before it writes to it, and the snapshot is taken under catalog:manage - so a product
	 * carrying a code calculation got a backup that could never be restored, and the way back was
	 * closed on precisely the products where a mistake costs most. The refusal even arrived as a
	 * complaint about importing foreign PHP, which is not what was happening.
	 *
	 * A package whose code DIFFERS still needs the scope, including when the difference is that this
	 * install has no such calculation any more. Deleting code is not installing it - but an exact
	 * import that both deletes and re-adds is indistinguishable from one that changes it, and the
	 * conservative reading is the right one for a scope gate.
	 *
	 * `new` mode always needs it: the calculations land under fresh ids with their code rewritten to
	 * match, so whatever the package holds, what gets stored is new. So does `exact` mode WITH
	 * `new_ids` - a calculation is one of the record kinds that renumbering can reach
	 * (getOwnershipQueries()), and a renumbered code calculation is a new executable row however
	 * familiar its body. The comparison below is about ids, and asking for the ids to be changed puts
	 * it out of reach.
	 *
	 * @param string $zipPath
	 * @param string $mode ConfigboxProductTransferImportHelper::MODE_NEW or MODE_EXACT
	 * @param bool $reassignIds Whether the caller asked for conflicting ids to be renumbered
	 * @return bool
	 * @throws KenedoValidationException if the file is not a readable package
	 */
	public static function packageInstallsForeignCode($zipPath, $mode, $reassignIds = false) {

		if (self::packageCarriesCode($zipPath) === false) {
			return false;
		}

		if ($mode !== ConfigboxProductTransferImportHelper::MODE_EXACT || $reassignIds) {
			return true;
		}

		$carried = self::collectPackageCodeCalculations($zipPath);

		// The structural read found no calculation rows while the shape test above found code
		// somewhere: the package is laid out in a way this cannot vouch for, so it does not.
		if (!$carried) {
			return true;
		}

		$db = KenedoPlatform::getDb();

		foreach ($carried as $calculation) {

			$db->setPreparedQuery("SELECT `code` FROM `#__cbx_calculation_codes` WHERE `id` = :id", array('id' => $calculation['id']));
			$stored = $db->loadResult();

			if ($stored === null || $calculation['code'] === null || (string) $stored !== $calculation['code']) {
				return true;
			}

		}

		return false;

	}

	/**
	 * The code a package carries, each with the calculation it is for.
	 *
	 * Structural, unlike packageCarriesCode()'s shape test: it reads the `calculations` list each
	 * product graph carries, because the answer here has to be WHICH code under WHICH id, and a row
	 * it cannot place is a row it must not vouch for.
	 *
	 * @param string $zipPath
	 * @return list<array{id: int, code: string|null}>
	 * @throws KenedoValidationException if the file is not a readable package
	 */
	protected static function collectPackageCodeCalculations($zipPath) {

		$zip = self::openPackage($zipPath);

		$codes = array();

		for ($i = 0; $i < $zip->numFiles; $i++) {

			$name = $zip->getNameIndex($i);

			if (!preg_match('#^products/\d+\.json$#', (string) $name)) {
				continue;
			}

			$graph = json_decode((string) $zip->getFromIndex($i), true);

			if (is_array($graph)) {
				$codes = array_merge($codes, Cbx::get(\Rovexo\CbxCore\Catalog\Transfer\PackageCode::class)->collect($graph));
			}

		}

		$zip->close();

		return $codes;

	}

	/**
	 * Whether a package carries any CODE calculation - PHP the engine evaluates - and therefore
	 * whether importing it is installing code.
	 *
	 * Read for the scope check (importing needs code:manage on top of catalog:manage when this is true),
	 * so it has to be answerable BEFORE anything is imported and without trusting the manifest to say
	 * so: every product graph in the package is walked, and code is recognised by what the import writes
	 * (PackageCode) wherever it sits in the graph. That is
	 * deliberately looser than knowing the exact nesting - the check must keep working if the package
	 * layout changes, and a false positive only asks for a scope the caller may already hold.
	 *
	 * @param string $zipPath
	 * @return bool
	 * @throws KenedoValidationException if the file is not a readable package
	 */
	public static function packageCarriesCode($zipPath) {

		$zip = self::openPackage($zipPath);

		$carries = false;

		for ($i = 0; $i < $zip->numFiles && !$carries; $i++) {

			$name = $zip->getNameIndex($i);

			if (!preg_match('#^products/\d+\.json$#', (string) $name)) {
				continue;
			}

			$graph = json_decode((string) $zip->getFromIndex($i), true);

			if (is_array($graph)) {
				$carries = Cbx::get(\Rovexo\CbxCore\Catalog\Transfer\PackageCode::class)->isIn($graph);
			}

		}

		$zip->close();

		return $carries;

	}

	/**
	 * Reads a package's manifest without unpacking anything else.
	 *
	 * @param string $zipPath
	 * @return array
	 * @throws KenedoValidationException if the file is not a readable package
	 */
	public static function readManifest($zipPath) {

		$zip = self::openPackage($zipPath);

		$json = $zip->getFromName(self::MANIFEST_NAME);

		$zip->close();

		if ($json === false) {
			throw new KenedoValidationException(KText::_('This file is not a ConfigBox product package - it has no manifest.'));
		}

		$manifest = json_decode($json, true);

		if (!is_array($manifest)) {
			throw new KenedoValidationException(KText::_('The package manifest is damaged and could not be read.'));
		}

		return $manifest;

	}

	/**
	 * Reads one product's graph out of a package.
	 *
	 * @param string $zipPath
	 * @param int    $productId The product's ID AS IT WAS ON THE SOURCE - packages are keyed by that
	 * @return array
	 * @throws KenedoValidationException
	 */
	public static function readProductPackage($zipPath, $productId) {

		$zip = self::openPackage($zipPath);

		$json = $zip->getFromName('products/'.(int)$productId.'.json');

		$zip->close();

		if ($json === false) {
			throw new KenedoValidationException(KText::sprintf('The package does not contain product %s.', $productId));
		}

		$package = json_decode($json, true);

		if (!is_array($package)) {
			throw new KenedoValidationException(KText::sprintf('The data for product %s in the package is damaged.', $productId));
		}

		// Every model by its class under the namespace, whichever format the package was written in
		return Cbx::get(PackageClassNames::class)->inNewNames($package);

	}

	/**
	 * Extracts the package's files into a directory, so the importer can read them as ordinary files.
	 *
	 * Only entries under `files/` are extracted, and each target path is checked to stay inside the
	 * destination: a zip entry may name anything at all, including `../`, and extracting one
	 * unchecked would let a crafted package write outside the directory.
	 *
	 * @param string $zipPath
	 * @param string $destinationDir
	 * @return int Number of files extracted
	 * @throws KenedoSystemException
	 */
	public static function extractFiles($zipPath, $destinationDir) {

		$zip = self::openPackage($zipPath);

		if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
			$zip->close();
			throw KenedoSystemException::logged('Could not create the directory "'.$destinationDir.'" for the package files.');
		}

		$realDestination = realpath($destinationDir);
		$extracted = 0;

		for ($i = 0; $i < $zip->numFiles; $i++) {

			$entryName = $zip->getNameIndex($i);

			if (strpos($entryName, 'files/') !== 0 || substr($entryName, -1) === '/') {
				continue;
			}

			$relativePath = substr($entryName, strlen('files/'));

			// Reject anything that would escape the destination once resolved. Checked on the
			// normalised path rather than on the raw name, so `a/../../b` is caught as well as `../b`.
			$targetPath = $realDestination.'/'.$relativePath;
			$normalised = self::normalisePath($targetPath);

			if (strpos($normalised, $realDestination.'/') !== 0) {
				self::logProblem('Product import: refusing to extract package entry "'.$entryName.'" - it resolves outside the destination directory.');
				continue;
			}

			$targetDir = dirname($normalised);

			if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
				continue;
			}

			$contents = $zip->getFromIndex($i);

			if ($contents === false) {
				continue;
			}

			if (file_put_contents($normalised, $contents) !== false) {
				$extracted++;
			}

		}

		$zip->close();

		return $extracted;

	}

	/**
	 * Resolves `.` and `..` in a path textually - realpath() cannot be used because the target does
	 * not exist yet, which is exactly when the check has to happen.
	 *
	 * @param string $path
	 * @return string
	 */
	protected static function normalisePath($path) {

		$parts = explode('/', str_replace('\\', '/', $path));
		$resolved = array();

		foreach ($parts as $part) {

			if ($part === '' || $part === '.') {
				// Keep a leading empty part so an absolute path stays absolute.
				if ($part === '' && !$resolved) {
					$resolved[] = '';
				}
				continue;
			}

			if ($part === '..') {
				if (count($resolved) > 1) {
					array_pop($resolved);
				}
				continue;
			}

			$resolved[] = $part;

		}

		return implode('/', $resolved);

	}

	/**
	 * @param string $zipPath
	 * @return ZipArchive
	 * @throws KenedoValidationException
	 */
	protected static function openPackage($zipPath) {

		if (!class_exists('ZipArchive')) {
			throw KenedoSystemException::logged('Product import needs the PHP zip extension, which is not installed.');
		}

		// SAY WHICH OF THE THREE IT IS. "The package file could not be read" is true of a path that is
		// not there, a path that is a directory, and a file the process may not read - and the fix is
		// different in each case. A caller with shell access can act on the distinction; one without it
		// at least has something to quote in a support mail.
		// NO DOUBLE QUOTES IN THESE STRINGS. They are KText keys, and a key is what a translator's
		// language file has on the left of the =, where parse_ini_file will not have a quote. Parens and
		// colons survive (KText escapes the former and trims the latter); a quote takes the whole file
		// down with it. Paths therefore go in bare.
		if (!file_exists($zipPath)) {
			throw new KenedoValidationException(KText::sprintf('There is no file at %s.', $zipPath));
		}

		if (is_dir($zipPath)) {
			throw new KenedoValidationException(KText::sprintf('%s is a directory, not a package file.', $zipPath));
		}

		if (!is_readable($zipPath)) {
			throw new KenedoValidationException(KText::sprintf('%s exists but this process may not read it.', $zipPath));
		}

		if (filesize($zipPath) === 0) {
			throw new KenedoValidationException(KText::sprintf('%s is empty - the file it was copied or uploaded from did not arrive.', $zipPath));
		}

		$zip = new ZipArchive();

		$opened = $zip->open($zipPath);

		if ($opened !== true) {
			self::logProblem('Product import: could not open package "'.$zipPath.'" ('
				.filesize($zipPath).' bytes) - ZipArchive::open returned '.$opened.'.');

			throw new KenedoValidationException(KText::sprintf('%s could not be opened as a zip archive - %s',
				$zipPath, self::describeZipOpenError($opened)));
		}

		return $zip;

	}

	/**
	 * What a ZipArchive::open error code means, in words.
	 *
	 * The distinction that matters and that "not a valid zip archive" threw away: a file that was never
	 * a zip is the wrong file, while a zip that is inconsistent or CRC-broken is the RIGHT file that did
	 * not survive the trip. One is corrected by picking another file, the other by transferring again.
	 *
	 * @param int $code As returned by ZipArchive::open()
	 * @return string
	 */
	protected static function describeZipOpenError($code) {

		// libzip 1.10 added ZIP_ER_TRUNCATED_ZIP (35) and PHP exposes it only on builds new enough to
		// have it - which is exactly the code a half-copied package produces, so it is handled by number
		// as well as by constant. Found by truncating a real package and reading what came back: "error
		// code 35", which told the operator nothing at all.
		if ($code === 35 || (defined('ZipArchive::ER_TRUNCATED_ZIP') && $code === ZipArchive::ER_TRUNCATED_ZIP)) {
			return KText::_('the zip stops part way through. It is very likely the right file but an incomplete copy - transfer it again and check the byte count matches the source.');
		}

		switch ($code) {

			case ZipArchive::ER_NOZIP:
				return KText::_('it is not a zip file at all. A package is the .zip written by the export - not a product image, a database dump or an unzipped folder.');

			case ZipArchive::ER_INCONS:
			case ZipArchive::ER_CRC:
				return KText::_('the zip is damaged. It is very likely the right file but an incomplete copy - transfer it again and check the byte count matches the source.');

			case ZipArchive::ER_NOENT:
				return KText::_('the file disappeared while it was being opened.');

			case ZipArchive::ER_MEMORY:
				return KText::_('the server ran out of memory opening it.');

			case ZipArchive::ER_READ:
			case ZipArchive::ER_SEEK:
				return KText::_('the file could not be read through to the end - a partial upload or a failing disk does this.');

			default:
				return KText::sprintf('ZipArchive reported error code %s.', $code);

		}

	}

}
