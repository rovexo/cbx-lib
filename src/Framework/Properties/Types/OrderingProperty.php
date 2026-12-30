<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function defined;
use function intval;
use function ob_get_clean;
use function ob_start;
use function strtolower;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyOrdering')]
class OrderingProperty extends KenedoProperty
{
    /**
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        ob_start();
        ?>
		<span class="cb-sort-handle fa fa-bars" data-unset-pagination-text="<?php echo KText::_('ADMIN_FEEDBACK_UNSET_PAGINATION_BEFORE_SORTING');?>"></span>
		<?php
        return (string) ob_get_clean();
    }

    /**
     * The column is as narrow as its drag handles, so its heading is an icon - the same grip the rows
     * carry - with the label kept for screen readers (admin.css hides it visually only).
     *
     * Unlike other sortable headings, its icon shows whether or not the list is sorted by it: sorting
     * by another column hides the drag handles, and this icon is the way back to the hand-made order.
     * Muted while another column sorts, full colour while the order is the hand-made one; the tooltip
     * says which.
     *
     * @param array<array-key, array<string, string>> $orderingInstructions
     * @return string
     */
    public function getHeaderCellContentInListingTable($orderingInstructions)
    {
        $label = $this->getListLabel();

        $isActive = false;
        $direction = '';
        foreach ($orderingInstructions as $orderingInfoItem) {
            if ($orderingInfoItem['propertyName'] == $this->propertyName) {
                $isActive = true;
                $direction = (strtolower($orderingInfoItem['direction']) == 'desc') ? 'desc' : 'asc';
                break;
            }
        }

        $title = KText::_($isActive ? 'LIST_ORDERING_HEADER_TITLE' : 'LIST_ORDERING_HEADER_TITLE_INACTIVE');

        if ($this->getPropertyDefinition('canSortBy') != true) {
            return '<span class="cb-ordering-header" title="'.hsc($title).'">'
                .'<span class="property-listing-label">'.hsc($label).'</span>'
                .'<i class="fa fa-bars" aria-hidden="true"></i>'
                .'</span>';
        }

        return '<span class="cb-ordering-header">'
            .'<a data-property-name="'.hsc($this->propertyName).'" data-current-direction="'.hsc($direction).'"'
            .' class="trigger-order-list cb-ordering-sort '.($isActive ? 'active' : 'inactive').'" title="'.hsc($title).'">'
            .'<span class="property-listing-label">'.hsc($label).'</span>'
            .'<i class="fa fa-bars" aria-hidden="true"></i>'
            .'</a>'
            .'</span>';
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
        ?>
		<div><input type="hidden" id="<?php echo hsc($this->propertyName);?>" name="<?php echo hsc($this->propertyName);?>" value="<?php echo intval($this->data->{$this->propertyName});?>" /></div>
		<?php
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage(&$data)
    {
        $key = $this->model->getTableKey();

        // In case of an insert, we bump up the ordering number
        if (empty($data->{$key})) {
            $db = KenedoPlatform::getDb();

            $tableName = $this->model->getTableName();
            $groupKey = Settings::of($this)->getText('group');
            $where = ($groupKey === '') ? '' : 'WHERE `'.$groupKey."` = '".$db->getEscaped($data->{$groupKey})."'";

            $query = 'SELECT `'.$this->propertyName.'` FROM `'.$tableName.'` '.$where.' ORDER BY `'.$this->propertyName.'` DESC LIMIT 1';
            $db->setQuery($query);

            $data->{$this->propertyName} = intval($db->loadResult()) + 10;
        }

        return parent::prepareForStorage($data) !== false;
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'int unsigned';
    }

    /**
     * An ordering position is never absent - a row that has not been sorted yet is 0, not NULL,
     * and the ordering queries compare numerically.
     *
     * @return bool
     */
    public function getDefaultNullable()
    {
        return false;
    }
}
