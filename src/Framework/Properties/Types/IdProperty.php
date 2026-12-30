<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function defined;
use function intval;
use function ob_get_clean;
use function ob_start;
use function property_exists;

defined('CB_VALID_ENTRY') or die();

/**
 * The record's key. In a list it carries the row checkboxes and "select all" - for the list's tasks on several
 * records (delete, copy, publish). A list without such tasks (a log) leaves them out with 'listCheckboxes' => false;
 * the column then shows only where the id is the edit link (makeEditLink), and not at all otherwise.
 */
#[LegacyName('KenedoPropertyId')]
class IdProperty extends KenedoProperty
{
    /**
     * @return bool Whether the list shows row checkboxes (definition 'listCheckboxes', on unless set to false)
     */
    protected function hasListCheckboxes()
    {
        return ($this->getPropertyDefinition('listCheckboxes') !== false);
    }

    /**
     * @param array<array-key, array<string, mixed>> $orderingInstructions
     * @return string
     */
    public function getHeaderCellContentInListingTable($orderingInstructions)
    {
        ob_start();
        if ($this->hasListCheckboxes()) {
            ?>
		<input type="checkbox" name="checkall" class="cb-check-all" />
		<?php
        }
        // A bare id number tells a shop manager nothing, so it only shows where it is the edit link.
        // Elsewhere the column keeps just its checkboxes (admin.css hides .cb-list-id--plain), and the
        // id is still one hover away: every edit link carries it as its title.
        $labelClass = ($this->getPropertyDefinition('makeEditLink')) ? 'cb-list-id' : 'cb-list-id cb-list-id--plain';
        echo '<span class="'.$labelClass.'">'.parent::getHeaderCellContentInListingTable($orderingInstructions).'</span>';
        return (string) ob_get_clean();
    }

    /**
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        ob_start();
        if ($this->hasListCheckboxes()) {
            ?>
        <input type="checkbox" name="cid[]" class="cb-item-checkbox" value="<?php echo intval($record->{$this->propertyName});?>" />
		<?php
        }
        ?>
        <span class="<?php echo ($this->getPropertyDefinition('makeEditLink')) ? 'cb-list-id' : 'cb-list-id cb-list-id--plain';?>">
            <?php
            $content = (string) intval($record->{$this->propertyName});
        if ($this->getPropertyDefinition('makeEditLink')) {
            $content = $this->wrapWithEditLink($content, $record);
        }
        echo $content;
        ?>
        </span>
		<?php
        return (string) ob_get_clean();
    }

    /**
     * @return bool
     */
    public function isInListing()
    {
        // Without checkboxes a plain id (no edit link) would be an empty column
        return ($this->hasListCheckboxes() || $this->getPropertyDefinition('makeEditLink'));
    }

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return false;
    }

    public function getBodyAdmin()
    {
        return '';
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $input = KRequest::getString($this->propertyName, null);

        if ($input === '0') {
            $data->{$this->propertyName} = null;
        } else {
            $data->{$this->propertyName} = $input;
        }
    }

    public function getDataKeysForBaseTable($data)
    {
        $key = $this->model->getTableKey();
        if (property_exists($data, $key)) {
            return [$this->propertyName];
        } else {
            return [];
        }
    }

    /**
     * @return string Primary key, auto_increment.
     */
    public function getDefaultDataType()
    {
        return 'int unsigned';
    }
}
