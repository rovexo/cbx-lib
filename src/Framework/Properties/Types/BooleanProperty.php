<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyBoolean')]
class BooleanProperty extends KenedoProperty
{
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/boolean.css'];
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        if ($record->{$this->propertyName} == 1) {
            return KText::_('CBYES');
        } else {
            return KText::_('CBNO');
        }
    }

    /**
     * @return array<array-key, string>
     */
    protected function getPossibleFilterValues()
    {
        $options = [];
        $options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());
        $options['1'] = KText::_('CBYES');
        $options['0'] = KText::_('CBNO');
        return $options;
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(1)';
    }
}
