<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use CbSettings;
use ConfigboxApiResponse;
use KLog;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierTrial;
use Rovexo\CbxCore\Sales\Shipping\Carriers\SellingTerms;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The store's accounts with carriers: the list, the form, and "Try it" in the form.
 */
#[LegacyName('ConfigboxControllerAdmincarrieraccounts')]
class CarrierAccountsController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admincarrieraccounts';

    /** @return KenedoModel */
    protected function getDefaultModel()
    {
        return KenedoModel::getModel('ConfigboxModelCarrierAccounts');
    }

    /** @return KenedoView */
    protected function getDefaultView()
    {
        return $this->getDefaultViewList();
    }

    /** @return KenedoView */
    protected function getDefaultViewList()
    {
        return KenedoView::getView('ConfigboxViewAdmincarrieraccounts');
    }

    /** @return KenedoView */
    protected function getDefaultViewForm()
    {
        return KenedoView::getView('ConfigboxViewAdmincarrieraccount');
    }

    /**
     * "Try it": asks the carrier for one parcel with the settings as they are typed. Stores no settings.
     *
     * Request: account_id, module_key, settings (JSON: the module's settings), is_test, markup_percent, markup_fixed,
     * country_id, zipcode, city, weight.
     * Answer: {ok: bool, message: string, rates: [{service, title, carrier, days, price, sells}]}
     */
    public function tryCarrier(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();

        $typed = \json_decode($this->getText('settings'), true);
        $settings = [];
        foreach (\is_array($typed) ? $typed : [] as $name => $value) {
            if (\is_scalar($value)) {
                $settings[(string) $name] = (string) $value;
            }
        }
        $country = Cbx::get(Countries::class)->getCode((int) KRequest::getInt('country_id', 0));
        if ($country === null || $country === '') {
            ConfigboxApiResponse::badRequest('CARRIER_COUNTRY_MISSING', KText::_('CBX_CARRIER_TRY_COUNTRY', 'Choose a country.'))->send();

            return;
        }

        try {
            $trial = Cbx::get(CarrierTrial::class);
            $terms = new SellingTerms([], $this->getNumber('markup_percent'), $this->getNumber('markup_fixed'));
            $account = $trial->getTypedAccount((int) KRequest::getInt('account_id', 0), $this->getText('module_key'), $settings, KRequest::getInt('is_test', 0) === 1, $terms);
            $answer = $trial->run(
                $account,
                new Address($country, \trim($this->getText('zipcode')), \trim($this->getText('city'))),
                $this->getNumber('weight'),
                $this->getSetting('weightunits'),
                $this->getSetting('dimensionunits')
            );
        } catch (\Throwable $error) {
            $identifier = KLog::logException($error);
            ConfigboxApiResponse::serverError('CARRIER_TRY_FAILED', 'See the ConfigBox error log, identifier ' . $identifier . '.')->send();

            return;
        }

        ConfigboxApiResponse::ok($answer)->send();
    }

    protected function getText(string $name): string
    {
        $value = KRequest::getVar($name, '', 'METHOD', 'raw');

        return \is_scalar($value) ? (string) $value : '';
    }

    protected function getNumber(string $name): float
    {
        return (float) \str_replace(',', '.', \trim($this->getText($name)));
    }

    protected function getSetting(string $name): string
    {
        $value = CbSettings::getInstance()->get($name);

        return \is_scalar($value) ? (string) $value : '';
    }
}
