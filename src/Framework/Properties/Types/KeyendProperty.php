<?php

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Types\DatetimeProperty as KenedoPropertyDatetime;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

defined('CB_VALID_ENTRY') or die();

/**
 * When a key ends. A new key gets a span of time ("6 months"); the end of an existing key is shown and stays: somebody
 * who needs the key for longer makes a new one.
 */
#[LegacyName('KenedoPropertyKeyend')]
class KeyendProperty extends KenedoPropertyDatetime
{
    /**
     * The spans, as strtotime() reads them; '' is no end.
     *
     * @return array<string, string>
     */
    public function getSpans()
    {

        $spans = [
            '+30 days'  => KText::_('KEY_ENDS_30_DAYS', '30 days'),
            '+3 months' => KText::_('KEY_ENDS_3_MONTHS', '3 months'),
            '+6 months' => KText::_('KEY_ENDS_6_MONTHS', '6 months'),
            '+365 days' => KText::_('KEY_ENDS_1_YEAR', '1 year'),
        ];

        return $this->isForPersonalKey() ? $spans : ['' => KText::_('KEY_ENDS_NEVER', 'No end')] + $spans;
    }

    /** @return bool */
    public function isForPersonalKey()
    {
        return strtolower(KRequest::getKeyword('controller', '')) === 'adminmykeys';
    }

    /** @return string The end of an existing key, for people */
    public function getEndText()
    {
        $value = isset($this->data->{$this->propertyName}) ? (string) $this->data->{$this->propertyName} : '';
        return ($value === '') ? KText::_('KEY_ENDS_NEVER', 'No end') : KenedoTimeHelper::getFormatted($value, 'date');
    }

    /** Nothing is sent for an existing key: its end stays. */
    public function getDataFromRequest(&$data): void
    {

        $id = (int) KRequest::getInt('id', 0);

        if ($id !== 0) {
            $stored = $this->model ? $this->model->getRecord($id) : null;
            $data->{$this->propertyName} = $stored ? $stored->{$this->propertyName} : null;
            return;
        }

        parent::getDataFromRequest($data);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $value = (string) $record->{$this->propertyName};
        return ($value === '') ? KText::_('KEY_ENDS_NEVER', 'No end') : KenedoTimeHelper::getFormatted($value, 'date');
    }
}
