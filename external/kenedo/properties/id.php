<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyId extends KenedoProperty {

	function getHeaderCellContentInListingTable($orderingInstructions) {
		ob_start();
		?>
		<input type="checkbox" name="checkall" class="cb-check-all" />
		<?php
		// A bare id number tells a shop manager nothing, so it only shows where it is the edit link.
		// Elsewhere the column keeps just its checkboxes (admin.css hides .cb-list-id--plain), and the
		// id is still one hover away: every edit link carries it as its title.
		$labelClass = ($this->getPropertyDefinition('makeEditLink')) ? 'cb-list-id' : 'cb-list-id cb-list-id--plain';
		echo '<span class="'.$labelClass.'">'.parent::getHeaderCellContentInListingTable($orderingInstructions).'</span>';
		return ob_get_clean();
	}

	function getCellContentInListingTable($record) {
		ob_start();
		?>
        <input type="checkbox" name="cid[]" class="cb-item-checkbox" value="<?php echo intval($record->{$this->propertyName});?>" />
        <span class="<?php echo ($this->getPropertyDefinition('makeEditLink')) ? 'cb-list-id' : 'cb-list-id cb-list-id--plain';?>">
            <?php
			$content = intval($record->{$this->propertyName});
			if ($this->getPropertyDefinition('makeEditLink')) {
				$content = $this->wrapWithEditLink($content, $record);
			}
			echo $content;
			?>
        </span>
		<?php
		return ob_get_clean();
	}

	function isInListing() {
		return true;
	}

	function usesWrapper() {
		return false;
	}

	function getBodyAdmin() {
		return '';
	}

	function getDataFromRequest(&$data) {

		$input = KRequest::getString($this->propertyName, NULL);

		if ($input === '0') {
			$data->{$this->propertyName} = NULL;
		}
		else {
			$data->{$this->propertyName} = $input;
		}

	}

	function getDataKeysForBaseTable($data) {
		$key = $this->model->getTableKey();
		if (property_exists($data, $key)) {
			return array($this->propertyName);
		}
		else {
			return array();
		}
	}


	/**
	 * @return string Primary key, auto_increment.
	 */
	public function getDefaultDataType() {
		return 'int unsigned';
	}

}
