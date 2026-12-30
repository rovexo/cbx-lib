<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxQuotePricing;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerAccounts;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The accounts chosen to price quotes that wait for prices (manual pricing) - "Who prices requested
 * quotes". Any account of the site: being listed lets it price (ConfigboxQuotePricing::mayPrice()), and
 * puts it into the website group for quote pricing. No column of its own: kept by ConfigboxQuotePricing
 * in the Commerce settings (`quote_pricers`).
 *
 * On a record the value is a list of platform user ids; a write replaces it.
 *
 * @see ConfigboxQuotePricing
 * @see assets/javascript/properties/accountList.js
 */
#[LegacyName('KenedoPropertyQuotepricers')]
class QuotepricersProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/accountList::initOnce'];
    }

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => 'array',
            'description' => 'Platform user ids of the accounts that price requested quotes - any account of the site; being listed lets the account price quotes and puts it into the website group for quote pricing. On Magento: admin users whose role opens CBX, no customers.',
            'items' => ['type' => 'number'],
        ];
    }

    /**
     * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
     *
     * @return string
     */
    public function getRequestMarkerName()
    {
        return $this->propertyName.'_sent';
    }

    /**
     * The form posts `<name>[]` and `<name>_sent`. Nothing sent means "not part of this request".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->getRequestMarkerName(), null) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = Cbx::get(QuotePricerSettings::class)->cleanAccountIds(Cbx::get(Request::class)->getArray($this->propertyName));
    }

    /**
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $ids = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        if ($ids === null) {
            return true;
        }

        $ids = Cbx::get(QuotePricerSettings::class)->cleanAccountIds((array) $ids);

        if ($ids !== Cbx::get(QuotePricerSettings::class)->getAccountIds()) {
            Cbx::get(QuotePricerAccounts::class)->set($ids);
        }

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(QuotePricerSettings::class)->getAccountIds();
    }
}
