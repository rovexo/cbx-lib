<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The automatic safety copies the back-office authoring assistant takes before it changes a product
 * that already exists - naming them, finding them again, and throwing the old ones away.
 *
 * WHY A HELPER AND NOT THREE LINES IN THE ASSISTANT. Three surfaces need the same answer to "is this
 * file one of ours, and which product is it of": the assistant writes them, cbx_list_product_snapshots
 * reads them, and the pruner DELETES them. A filename convention understood in three places is a
 * convention that drifts in three places, and the one that drifts is the pruner.
 *
 * THE NAMING IS THE OWNERSHIP MODEL. Snapshots live in the ordinary product-transfer directory,
 * beside exports a human made by hand from the Product Transfer screen - so the pruner has to be able
 * to tell them apart, and it must never delete somebody's manual export. The prefix does that, and it
 * does it without touching ConfigboxMcpHelper::resolveTransferPath(): a subdirectory would have been
 * the tidier answer, but that resolver refuses any argument with a directory part over HTTP (which is
 * exactly what makes it safe), so a prefix is the answer that works on every transport.
 *
 * @see ConfigboxAdminAssistantHelper::ensureSnapshot  takes them
 * @see ConfigboxMcpHelper::toolRestoreProductSnapshot  puts one back
 */
class ConfigboxProductSnapshotHelper {

	/** Marks a package as one this component wrote automatically. Never rename it - see prune(). */
	const PREFIX = 'cbx-autosnapshot';

	/** How many snapshots per product to keep when the setting says nothing. */
	const DEFAULT_KEEP = 10;

	/**
	 * A fresh snapshot file name for a product. Plain, so it survives resolveTransferPath() on every
	 * transport; timestamped so a plain name sort is a chronological one.
	 *
	 * @param int $productId
	 * @return string
	 */
	public static function nameFor($productId) {
		return self::PREFIX.'-'.(int) $productId.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
	}

	/**
	 * The same as a full path on disk, which is what everything here actually works in.
	 *
	 * A tool ARGUMENT is a different thing and may need the bare name instead - see
	 * ConfigboxMcpHelper::transferArgument(), which is what a caller should wrap this in.
	 *
	 * @param int $productId
	 * @return string
	 */
	public static function pathFor($productId) {
		return ConfigboxMcpHelper::getTransferDirectory().'/'.self::nameFor($productId);
	}

	/**
	 * Takes a snapshot, for code of the store itself. It asks nobody for a permission: a person in the back office has
	 * no connection with scopes, which is what the tool cbx_export_product goes by.
	 *
	 * @param int $productId
	 * @return string The file, as a full path
	 * @throws Exception Where it cannot be written
	 */
	public static function take($productId) {

		$path = self::pathFor($productId);
		ConfigboxMcpHelper::ensureTransferDirectory();
		ConfigboxProductTransferHelper::exportProducts(array((int) $productId), $path);

		return $path;

	}

	/**
	 * The product a snapshot file belongs to, or 0 if the name is not one of ours.
	 *
	 * Deliberately strict: the pruner deletes what this recognises, so anything it is not certain
	 * about has to come back as "not ours".
	 *
	 * @param string $name A bare file name
	 * @return int
	 */
	public static function productIdFromName($name) {

		if (preg_match('/^'.preg_quote(self::PREFIX, '/').'-(\d+)-\d{8}-\d{6}-[0-9a-f]{6}\.zip$/', (string) $name, $matches)) {
			return (int) $matches[1];
		}

		return 0;

	}

	/**
	 * Every snapshot of one product, newest first.
	 *
	 * @param int $productId
	 * @return array[] [{name, path, bytes, takenAt}]
	 */
	public static function listForProduct($productId) {

		$productId = (int) $productId;
		$directory = ConfigboxMcpHelper::getTransferDirectory();

		if ($productId <= 0 || !is_dir($directory)) {
			return array();
		}

		$found = array();

		foreach ((array) scandir($directory) as $name) {

			if (self::productIdFromName($name) !== $productId) {
				continue;
			}

			$path = $directory.'/'.$name;

			if (!is_file($path)) {
				continue;
			}

			$found[] = array(
				'name'    => $name,
				'path'    => $path,
				'bytes'   => filesize($path),
				// From the file, not from the name: a copied or restored file should report when it
				// actually arrived here.
				'takenAt' => gmdate('Y-m-d H:i:s', filemtime($path)),
			);

		}

		// The stamp is fixed-width and zero-padded, so a reverse name sort IS newest-first.
		usort($found, function ($a, $b) {
			return strcmp($b['name'], $a['name']);
		});

		return $found;

	}

	/**
	 * Deletes all but the newest few snapshots of one product.
	 *
	 * ONE SNAPSHOT PER TURN THAT TOUCHES A PRODUCT ADDS UP. On a store where the assistant is used
	 * daily this directory would grow without limit, and nothing else prunes it. Only files this
	 * component named are considered - a human's export from the Product Transfer screen is not ours
	 * to remove, whatever it is called.
	 *
	 * @param int $productId
	 * @param int $keep How many to keep. Below 1 is treated as the default rather than as "delete all".
	 * @return string[] The names deleted
	 */
	public static function prune($productId, $keep = self::DEFAULT_KEEP) {

		$keep = ((int) $keep > 0) ? (int) $keep : self::DEFAULT_KEEP;

		$snapshots = self::listForProduct($productId);

		if (count($snapshots) <= $keep) {
			return array();
		}

		$deleted = array();

		foreach (array_slice($snapshots, $keep) as $snapshot) {

			// A snapshot that cannot be removed is not worth failing a build over - it is housekeeping,
			// and the next run tries again.
			if (@unlink($snapshot['path'])) {
				$deleted[] = $snapshot['name'];
			}

		}

		if ($deleted) {
			KLog::log('Pruned '.count($deleted).' automatic snapshot(s) of product '.(int) $productId.', keeping '.$keep.'.', 'info');
		}

		return $deleted;

	}

}
