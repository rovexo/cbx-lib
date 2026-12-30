<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Search\AffectedProducts;
use Rovexo\CbxCore\Catalog\Search\IndexUpdates;
use Rovexo\CbxCore\Cbx;

/**
 * Keeps the host's site search in step with the catalog.
 *
 * Translates record changes into "re-read these products" and leaves the rest to
 * Catalog\Search\IndexUpdates, which de-duplicates them and hands them to the host
 * once, at the end of the request. Platform-neutral: on a host without a search adapter the request
 * finds no listener and costs nothing.
 */
class ObserverSearchIndex {

	/**
	 * @param string $modelName
	 * @param object $data
	 */
	function onAfterStoreRecord($modelName, $data) {
		if (!empty($data->id)) {
			$this->update($modelName, array((int) $data->id));
		}
	}

	/**
	 * @param string $modelName
	 * @param object $newData
	 */
	function onAfterCopyRecord($modelName, $newData) {
		if (!empty($newData->id)) {
			$this->update($modelName, array((int) $newData->id));
		}
	}

	/**
	 * @param string $modelName
	 * @param int[] $ids
	 * @param bool $publish
	 */
	function onAfterPublishRecord($modelName, $ids, $publish) {
		$this->update($modelName, (array) $ids);
	}

	/**
	 * BEFORE, because afterwards a deleted question can no longer say which product it was on - and a
	 * deleted list which products it held. The update itself runs at the end of the request, after the
	 * delete committed: a deleted product is then simply no longer indexable and the host removes it.
	 *
	 * @param string $modelName
	 * @param int[] $ids
	 */
	function onBeforeDeleteRecord($modelName, $ids) {
		$this->update($modelName, (array) $ids);
	}

	/**
	 * @param string $modelName
	 * @param int[] $ids
	 */
	protected function update($modelName, array $ids) {

		$affected = Cbx::get(AffectedProducts::class);

		if (!in_array($modelName, $affected->getModelNames(), true)) {
			return;
		}

		try {
			Cbx::get(IndexUpdates::class)->request($affected->getIds((string) $modelName, array_map('intval', $ids)));
		}
		catch (Throwable $e) {
			// Never the save's problem: the record is stored, the index is merely behind until the next
			// full index run.
			KLog::log('Site search: could not work out which products a change to '.$modelName.' '.implode(', ', $ids).' affects: '.$e->getMessage(), 'warning');
		}

	}

}
