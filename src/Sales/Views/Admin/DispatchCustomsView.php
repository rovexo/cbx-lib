<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Customs;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\CustomsDetails;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * What customs wants to know about an order.
 */
#[LegacyName('ConfigboxViewAdmindispatchcustoms')]
class DispatchCustomsView extends DispatchScreen
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatchcustoms';

    /** Set by the controller */
    public ?DispatchOrder $order = null;

    public CustomsDetails $details;

    /** @var array<string, string> Code => name of every country, for "Made in" */
    public array $countries = [];

    /** @return string */
    public function getPageTitle()
    {
        return KText::_('CBX_CUSTOMS_TITLE', 'Customs details');
    }

    public function prepareTemplateVars(): void
    {
        parent::prepareTemplateVars();
        if ($this->order === null) {
            return;
        }
        $this->details = Cbx::get(Customs::class)->getDetails($this->order);
        $names = Cbx::get(Countries::class);
        // Every country, not only those the store sells to: goods are made anywhere
        foreach (Cbx::get(Database::class)->getRows('SELECT `id`, `country_2_code` FROM `#__cbx_countries`') as $values) {
            $row = new Row($values);
            if ($row->string('country_2_code') !== '') {
                $this->countries[$row->string('country_2_code')] = $names->getName($row->int('id'));
            }
        }
        \asort($this->countries, \SORT_NATURAL | \SORT_FLAG_CASE);
    }

    /**
     * @return array<string, string>
     */
    public function getContentsChoices(): array
    {
        return [
            'merchandise' => KText::_('CBX_CUSTOMS_MERCHANDISE', 'Goods sold'),
            'sample' => KText::_('CBX_CUSTOMS_SAMPLE', 'Samples'),
            'gift' => KText::_('CBX_CUSTOMS_GIFT', 'Gift'),
            'returned_goods' => KText::_('CBX_CUSTOMS_RETURNED', 'Returned goods'),
            'documents' => KText::_('CBX_CUSTOMS_DOCUMENTS', 'Documents'),
            'other' => KText::_('CBX_CUSTOMS_OTHER', 'Something else'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getNonDeliveryChoices(): array
    {
        return [
            'return' => KText::_('CBX_CUSTOMS_RETURN', 'Send it back'),
            'abandon' => KText::_('CBX_CUSTOMS_ABANDON', 'Give it up'),
        ];
    }
}
