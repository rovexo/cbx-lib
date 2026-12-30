<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function defined;
use function is_callable;
use function is_string;
use function preg_match;
use function strlen;
use function strpos;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyDatetime')]
class DatetimeProperty extends KenedoProperty
{
    // Uses a native <input type="date"> (Slice 5) - no JS widget needed, so no getJsInitCalls*.

    /**
     * The form's date input carries the day only (tmpl/datetime.php). Sent back unchanged, that day
     * replaced the stored time with midnight: every save of an order or quote moved its "Created" to
     * 00:00, which dropped it from "Latest quotes and orders" and reordered every list sorted by date.
     * A posted day that is the stored value's day keeps the stored value, time included; another day
     * is a change and is taken as posted.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        parent::getDataFromRequest($data);

        $posted = $data->{$this->propertyName};

        if (!is_string($posted) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $posted) || $this->getStorageKind() !== 'column' || !$this->model) {
            return;
        }

        $key = $this->model->getTableKey();
        $id = $key ? KRequest::getInt($key, 0) : 0;

        if (!$id) {
            return;
        }

        // The stored value is where the property keeps it: the model's table, or the side table of a property
        // with 'storeExternally' (a store's own field on a component model, for example)
        $table = $this->model->getTableName();
        $keyColumn = $key;

        if ($this->getPropertyDefinition('storeExternally')) {
            $table = Settings::of($this)->getText('foreignTableName');
            $keyColumn = Settings::of($this)->getText('foreignTableKey');
            if ($table === '' || $keyColumn === '') {
                return;
            }
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `'.$this->propertyName.'` FROM `'.$table.'` WHERE `'.$keyColumn.'` = :id', ['id' => $id]);
        $stored = (string) $db->loadResult();

        if (strlen($stored) > 10 && strpos($stored, $posted.' ') === 0) {
            $data->{$this->propertyName} = $stored;
        }
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage(&$data)
    {
        if (empty($data->{$this->propertyName})) {
            $data->{$this->propertyName} = null;
        }

        return true;
    }

    /**
     * The date as text, escaped (a `listValue` callback still draws its own HTML) - a varchar column read
     * as a date may hold anything that was written to it.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        // `listValue` (a callable) draws the list cell itself, as for a join or a dropdown.
        $callback = $this->getPropertyDefinition('listValue');

        if ($callback && is_callable($callback)) {
            return StoreCall::call($callback, $record);
        }

        $value = (string) $record->{$this->propertyName};
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }
        if (strlen($value) <= 10) {
            return $value;
        }
        return KenedoTimeHelper::getFormatted($value);
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'datetime';
    }

    /**
     * Stored as NULL when never set, rather than as a zero date.
     * @return bool
     */
    public function getDefaultNullable()
    {
        return true;
    }
}
