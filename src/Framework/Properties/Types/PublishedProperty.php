<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function defined;
use function intval;
use function ob_get_clean;
use function ob_start;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyPublished')]
class PublishedProperty extends KenedoProperty
{
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/boolean.css'];
    }

    /**
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        ob_start();

        if ($record->{$this->propertyName}) {
            ?>
			<span class="trigger-toggle-record-activation" data-active="1" data-id="<?php echo intval($record->{$this->model->getTableKey()});?>">
				<span class="fa fa-check-circle"></span>
				<?php echo KText::_('CBYES');?>
			</span>
			<?php
        } else {
            ?>
			<span class="trigger-toggle-record-activation" data-active="0" data-id="<?php echo intval($record->{$this->model->getTableKey()});?>">
				<span class="fa fa-ban"></span>
				<?php echo KText::_('CBNO');?>
			</span>
			<?php
        }

        return (string) ob_get_clean();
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
     * The list filter's choices: Yes and No, or what the property definition names them (`filterChoices`, '1' and
     * '0' => label) - for reviews, "Approved" and "Waiting for approval".
     *
     * @return array<array-key, string>
     */
    protected function getPossibleFilterValues()
    {
        $labels = Settings::of($this)->getTexts('filterChoices');

        return [
            'all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel()),
            '1' => $labels['1'] ?? KText::_('CBYES'),
            '0' => $labels['0'] ?? KText::_('CBNO'),
        ];
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(1)';
    }
}
