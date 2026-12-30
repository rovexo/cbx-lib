<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxCountryHelper;
use ConfigboxLegalTextVersions;
use ConfigboxRecordStore;
use ConfigboxShopData;
use ConfigboxStoreHelper;
use ConfigboxWriteStore;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

/**
 * @method ConfigboxWriteStore getDataFromRequest()
 * @method ($countOnly is true ? int : ConfigboxRecordStore[]) getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 */
#[LegacyName('ConfigboxModelShopData')]
class ShopDataModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'shopdata';

    /**
     * The store's identity record - a SINGLETON: one row (id 1), seeded at install. Its records are
     * the property-driven ones (the getRecord() override only adds the legacy `shopcountry` key), so
     * the property definitions do describe them and type generation applies. Create and delete are
     * withheld - see getApiOperations().
     *
     * @return string
     */
    public function getEntityName()
    {
        return 'store';
    }

    /**
     * A singleton: reading and updating the one row makes sense, a second row or none does not.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read', 'update'];
    }

    /**
     * getRecord() adds `shopcountry` imperatively (legacy support - it used to be a stored string
     * input); declaring it keeps the generated artifacts honest about the record.
     *
     * @return array<string, string>
     */
    public function getAugmentedRecordKeys()
    {
        return [
            'shopcountry' => 'Legacy: the display name of the country `country_id` points at, kept for old templates and invoice placeholders. Write `country_id`, never this.',
        ];
    }

    /**
     * The one store record is not deletable - by anything, not just the API. The store cannot run
     * without it.
     *
     * @param int $id
     * @return bool
     * @throws KenedoValidationException always
     */
    public function canDelete($id)
    {
        throw new KenedoValidationException(KText::_('The store record cannot be deleted.'));
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_shopdata';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 1,
            'positionForm' => 100,
        ];

        $propDefs['shopname'] = [
            'name' => 'shopname',
            'label' => KText::_('Shop Name'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_SHOPNAME'),
            'type' => 'string',
            'required' => 1,
            'positionForm' => 200,
        ];

        $propDefs['shopcompanyname'] = [
            'name' => 'shopcompanyname',
            'label' => KText::_('SHOPDATA_COMPANY_NAME', 'Company name'),
            'tooltip' => KText::_('SHOPDATA_COMPANY_NAME_HELP', 'The legal name, for invoices and legal texts. Empty: the shop name is used.'),
            'apiTitle' => 'Company name',
            'apiDescription' => 'The legal name of the company behind the store (for example "Fjordholm Möbelbau GmbH"), printed as the seller on invoices, order e-mails, documents and e-invoices. Empty means the shop name stands in for it.',
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 250,
        ];

        $propDefs['shopwebsite'] = [
            'name' => 'shopwebsite',
            'label' => KText::_('Shop Website'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_SHOPWEBSITE'),
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 300,
        ];

        $propDefs['shoplogo'] =  [
            'name' => 'shoplogo',
            'label' => KText::_('Logo'),
            'apiDescription' => 'The store\'s logo image, used on documents and e-mails. The file name; `shoplogo_href` is its URL.',
            'type' => 'image',
            'appendSerial' => 1,
            'allowedExtensions' => ['jpg','jpeg','gif','tif','bmp','png'],
            'allowedMimeTypes' => ['image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png'],
            'maxFileSizeKb' => '3000',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/shoplogos',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/shoplogos',
            'required' => 0,
            'options' => 'FILENAME_TO_RECORD_ID',
            'positionForm' => 400,
        ];

        $propDefs['shopaddress1'] = [
            'name' => 'shopaddress1',
            'label' => KText::_('Address 1'),
            'apiDescription' => 'Street and number of the store\'s address, printed on quotes, invoices and e-mails.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 500,
        ];

        $propDefs['shopaddress2'] = [
            'name' => 'shopaddress2',
            'label' => KText::_('Address 2'),
            'apiDescription' => 'Additional line of the store\'s address.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 600,
        ];

        $propDefs['shopzipcode'] = [
            'name' => 'shopzipcode',
            'label' => KText::_('ZIP Code'),
            'apiDescription' => 'Postal code of the store\'s address.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 700,
        ];

        $propDefs['shopcity'] = [
            'name' => 'shopcity',
            'label' => KText::_('City'),
            'apiDescription' => 'City of the store\'s address.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 800,
        ];

        //		$propDefs['shopcountry'] = array(
        //			'name'=>'shopcountry',
        //			'label'=>KText::_('Country'),
        //			'type'=>'string',
        //			'required'=>0,
        //			'positionForm'=>900,
        //		);

        $propDefs['country_id'] = [
            'name' => 'country_id',
            'label' => KText::_('LABEL_SHOPDATA_COUNTRY_ID'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_COUNTRY_ID'),
            'type' => 'countryselect',
            'stateFieldName' => 'state_id',
            'defaultlabel' => KText::_('Choose Country'),
            'required' => 1,
            'positionForm' => 950,
        ];

        $propDefs['state_id'] = [
            'name' => 'state_id',
            'label' => KText::_('LABEL_SHOPDATA_STATE_ID'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_STATE_ID'),
            'type' => 'stateselect',
            'countryFieldName' => 'country_id',
            'positionForm' => 960,
        ];

        $propDefs['shopphonesales'] = [
            'name' => 'shopphonesales',
            'label' => KText::_('Phone Sales'),
            'apiDescription' => 'The sales phone number shown to customers.',
            'type' => 'phone', 'countryField' => 'country_id', 'maxLength' => 100,
            'required' => 0,
            'positionForm' => 1000,
        ];

        $propDefs['shopphonesupport'] = [
            'name' => 'shopphonesupport',
            'label' => KText::_('Phone Support'),
            'apiDescription' => 'The support phone number shown to customers.',
            'type' => 'phone', 'countryField' => 'country_id', 'maxLength' => 100,
            'required' => 0,
            'positionForm' => 1100,
        ];

        $propDefs['shopemailsales'] = [
            'name' => 'shopemailsales',
            'label' => KText::_('Email Sales'),
            'apiDescription' => 'The sales e-mail address: shown to customers and used as the sender of the store\'s e-mails.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1200,
        ];

        $propDefs['shopemailcopies'] = [
            'name' => 'shopemailcopies',
            'label' => KText::_('SHOPDATA_EMAIL_COPIES', 'Send the copies to'),
            'tooltip' => KText::_('SHOPDATA_EMAIL_COPIES_HELP', 'Your copies of new orders and quote requests go here. Empty: to the sales e-mail address.'),
            'apiTitle' => 'Address for the store\'s copies',
            'apiDescription' => 'Where the store\'s own copies of new orders, quote requests and withdrawals go. Empty means the sales e-mail address (shopemailsales) receives them.',
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 1250,
        ];

        $propDefs['shopemailsupport'] = [
            'name' => 'shopemailsupport',
            'label' => KText::_('Email Support'),
            'apiDescription' => 'The support e-mail address shown to customers.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1300,
        ];

        $propDefs['shopfax'] = [
            'name' => 'shopfax',
            'label' => KText::_('Fax'),
            'apiDescription' => 'The fax number, printed on documents when set.',
            'type' => 'phone', 'countryField' => 'country_id', 'maxLength' => 100,
            'required' => 0,
            'positionForm' => 1400,
        ];

        $propDefs['shopbankname'] = [
            'name' => 'shopbankname',
            'label' => KText::_('Bank name'),
            'apiDescription' => 'The name of the store\'s bank, printed on invoices for bank transfer.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1500,
        ];

        $propDefs['shopbankaccountholder'] = [
            'name' => 'shopbankaccountholder',
            'label' => KText::_('Bank Account Holder'),
            'apiDescription' => 'The holder of the store\'s bank account, printed on invoices.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1600,
        ];

        $propDefs['shopbankaccount'] = [
            'name' => 'shopbankaccount',
            'label' => KText::_('Bank account number'),
            'apiDescription' => 'The national bank account number, printed on invoices where IBAN is not used.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1700,
        ];

        $propDefs['shopbankcode'] = [
            'name' => 'shopbankcode',
            'label' => KText::_('Bank code'),
            'apiDescription' => 'The national bank code (sort code, routing number), printed on invoices where BIC is not used.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1800,
        ];

        $propDefs['shopbic'] = [
            'name' => 'shopbic',
            'label' => KText::_('BIC'),
            'apiDescription' => 'The BIC (SWIFT code) of the store\'s bank, printed on invoices.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1900,
        ];

        $propDefs['shopiban'] = [
            'name' => 'shopiban',
            'label' => KText::_('IBAN'),
            'apiDescription' => 'The IBAN of the store\'s bank account, printed on invoices.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 2000,
        ];

        $propDefs['shopuid'] = [
            'name' => 'shopuid',
            'label' => KText::_('VAT IN'),
            'apiDescription' => 'The store\'s VAT identification number, printed on invoices.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 2100,
        ];

        // A tax outside the EU VAT (GST/HST in Canada, a sales tax permit ...): printed on invoices beside that tax
        $propDefs['shoptaxregno'] = [
            'name' => 'shoptaxregno',
            'label' => KText::_('SHOPDATA_TAX_REGISTRATION_NUMBER', 'Tax registration number outside the EU'),
            'tooltip' => KText::_('SHOPDATA_TAX_REGISTRATION_NUMBER_TOOLTIP_PLAIN', 'Your number for a tax other than EU VAT, e.g. your GST/HST number in Canada. Invoices print it beside that tax, e.g. GST (GST no. 123456789 RT0001). Leave it empty if you have none.'),
            'apiTitle' => 'Tax registration number outside the EU',
            'apiDescription' => 'The store\'s registration number for a tax other than EU VAT (e.g. a Canadian GST/HST number). Invoices print it beside the first named tax: "GST 5 % on … (GST no. …)". Empty when the store has none.',
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 2150,
        ];

        $propDefs['shopcomreg'] = [
            'name' => 'shopcomreg',
            'label' => KText::_('SELLER_COMPANY_REGISTER', 'Company register'),
            'tooltip' => KText::_('SELLER_COMPANY_REGISTER_TOOLTIP', 'The register court and the company\'s number in it, e.g. Linz Regional Court, FN 123456a. Printed in the seller details of mails and documents.'),
            'apiTitle' => 'Company register',
            'apiDescription' => 'The register court and the company\'s number in the commercial register, printed in the seller details of mails and documents.',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 2200,
        ];

        $propDefs['shopowner'] = [
            'name' => 'shopowner',
            'label' => KText::_('SELLER_MANAGING_DIRECTOR', 'Managing director'),
            'apiTitle' => 'Managing director',
            'apiDescription' => 'The name of the person who manages or represents the company, as printed in the seller details of mails and documents.',
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 2300,
        ];

        $propDefs['shoplegalvenue'] = [
            'name' => 'shoplegalvenue',
            'label' => KText::_('Legal Venue'),
            'apiDescription' => 'The place of jurisdiction, printed in the legal notice of documents.',
            'type' => 'string',
            'required' => 0,
            'nullable' => true,
            'positionForm' => 2400,
        ];

        $propDefs['shopdesc'] = [
            'name' => 'shopdesc',
            'label' => KText::_('Shop Description'),
            'apiDescription' => 'A short description of the store, per language. ConfigBox shows it nowhere itself; templates and integrations can read it.',
            'type' => 'translatable',
            'langType' => 38,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 2900,
        ];

        $propDefs['tac'] = [
            'name' => 'tac',
            'label' => KText::_('Terms and conditions'),
            'apiTitle' => 'Terms and conditions',
            'apiDescription' => 'The terms and conditions, per language - their own page in the shop, which the checkout links to for the customer to accept.',
            'type' => 'translatable',
            'langType' => 33,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3000,
        ];

        $propDefs['tac_versions'] = [
            'name' => 'tac_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'terms',
            'hideAdminLabel' => true,
            'positionForm' => 3010,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        $propDefs['privacypolicy'] = [
            'name' => 'privacypolicy',
            'label' => KText::_('LABEL_SHOPDATA_PRIVACYPOLICY', 'Privacy policy'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_PRIVACYPOLICY', 'How your shop handles personal data. It gets a page of its own, and the checkout links to it next to the terms.'),
            'apiTitle' => 'Privacy notice',
            'apiDescription' => 'The privacy notice, per language - its own page in the shop (view privacypolicy), which the checkout links to and AI agent platforms receive as the privacy policy link.',
            'type' => 'translatable',
            'langType' => 160,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3050,
        ];

        $propDefs['privacypolicy_versions'] = [
            'name' => 'privacypolicy_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'privacy',
            'hideAdminLabel' => true,
            'positionForm' => 3060,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        // The column kept its old name: what it holds is the withdrawal policy (the cancellation policy of a consumer)
        $propDefs['refundpolicy'] = [
            'name' => 'refundpolicy',
            'label' => KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_WITHDRAWALPOLICY', 'Your customers\' right of withdrawal (cancellation policy): the period, how to withdraw, the consequences and exceptions. Its own page in the shop; the checkout links to it and the order confirmation includes it.'),
            'apiTitle' => 'Withdrawal policy',
            'apiDescription' => 'The withdrawal (cancellation) policy, per language - formerly called the refund policy. Its own page in the shop (view refundpolicy), which the checkout links to and the order confirmation carries.',
            'type' => 'translatable',
            'langType' => 35,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3100,
        ];

        $propDefs['refundpolicy_versions'] = [
            'name' => 'refundpolicy_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'withdrawal',
            'hideAdminLabel' => true,
            'positionForm' => 3110,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        $propDefs['withdrawal_after'] = [
            'name' => 'withdrawal_after',
            'label' => KText::_('LABEL_SHOPDATA_WITHDRAWAL_AFTER', 'What happens after a withdrawal'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_WITHDRAWAL_AFTER', 'Shown to the customer when they withdraw in the customer area, and after it: how to send the goods back and when you refund. Leave it empty for the standard wording.'),
            'apiTitle' => 'What happens after a withdrawal',
            'apiDescription' => 'Per language: what the customer reads when they withdraw on the order\'s page and after it (return instructions, refund). Empty: the standard wording (KText WITHDRAWAL_AFTER_DAYS with the deadlines of the store country\'s law, or WITHDRAWAL_AFTER_PROMPTLY where the country rules have none). Versioned like the legal texts (text key withdrawalafter).',
            'type' => 'translatable',
            'langType' => 163,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3120,
        ];

        $propDefs['withdrawal_after_versions'] = [
            'name' => 'withdrawal_after_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'withdrawalafter',
            'hideAdminLabel' => true,
            'positionForm' => 3130,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        $propDefs['withdrawalform'] = [
            'name' => 'withdrawalform',
            'label' => KText::_('LABEL_SHOPDATA_WITHDRAWALFORM', 'Model withdrawal form'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_WITHDRAWALFORM', 'The form a customer can fill in to withdraw. Leave it empty to use the statutory model form with your shop\'s address. It has a printable page of its own and goes with the order confirmation.'),
            'apiTitle' => 'Model withdrawal form',
            'apiDescription' => 'The model withdrawal form, per language. Empty: the statutory model form (EU Directive 2011/83/EU, Annex I(B)) with the store\'s name and address. Its own printable page (view withdrawalform) and part of the order confirmation.',
            'type' => 'translatable',
            'langType' => 161,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3150,
        ];

        $propDefs['withdrawalform_versions'] = [
            'name' => 'withdrawalform_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'withdrawalform',
            'hideAdminLabel' => true,
            'positionForm' => 3160,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        $propDefs['deliveryinfo'] = [
            'name' => 'deliveryinfo',
            'label' => KText::_('LABEL_SHOPDATA_DELIVERYINFO', 'Delivery information'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_DELIVERYINFO', 'Delivery costs, countries you deliver to and delivery times. Its own page in the shop; the checkout links to it.'),
            'apiTitle' => 'Delivery information',
            'apiDescription' => 'Delivery costs, destinations and times, per language - its own page in the shop (view deliveryinfo), which the checkout links to.',
            'type' => 'translatable',
            'langType' => 162,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3200,
        ];

        $propDefs['deliveryinfo_versions'] = [
            'name' => 'deliveryinfo_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'deliveryinfo',
            'hideAdminLabel' => true,
            'positionForm' => 3210,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        $propDefs['accessibilitystatement'] = [
            'name' => 'accessibilitystatement',
            'label' => KText::_('LABEL_SHOPDATA_ACCESSIBILITY', 'Accessibility statement'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_ACCESSIBILITY', 'How accessible your shop is, what is not yet, and how visitors reach you about it. Its own page in the shop; the setup assistant has a template.'),
            'apiTitle' => 'Accessibility statement',
            'apiDescription' => 'The store\'s accessibility statement, per language - its own page in the shop (view accessibilitystatement). Required of many shops selling to consumers in the EU (European Accessibility Act).',
            'type' => 'translatable',
            'langType' => 171, // was 165 until 3.8.590 - questions' info_unit_1 has that one
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3220,
        ];

        $propDefs['accessibilitystatement_versions'] = [
            'name' => 'accessibilitystatement_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'accessibility',
            'hideAdminLabel' => true,
            'positionForm' => 3230,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        // Optional: most websites keep their imprint in their own content. Written here, it gets a page of its own and
        // the checkout and the e-mails link it; empty, nothing in the shop shows it.
        $propDefs['imprint'] = [
            'name' => 'imprint',
            'label' => KText::_('LABEL_SHOPDATA_IMPRINT', 'Imprint'),
            'tooltip' => KText::_('TOOLTIP_SHOPDATA_IMPRINT', 'Optional - leave it empty when your website has its imprint (legal notice) already. Written here, it gets a page of its own, and the checkout and the e-mails link to it.'),
            'apiTitle' => 'Imprint',
            'apiDescription' => 'The imprint (legal notice, "Impressum") per language - optional: most websites keep it in their own content. Written, it has its own page in the shop (view imprint), which the checkout and the e-mail footer link to; empty, no page and no link. Versioned like the legal texts (text key imprint).',
            'type' => 'translatable',
            'langType' => 172, // was 166 until 3.8.590 - questions' info_unit_2 has that one
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 0,
            'positionForm' => 3240,
        ];

        $propDefs['imprint_versions'] = [
            'name' => 'imprint_versions',
            'label' => KText::_('LEGAL_VERSIONS_LABEL', 'Earlier versions'),
            'type' => 'legaltextversions',
            'textKey' => 'imprint',
            'hideAdminLabel' => true,
            'positionForm' => 3245,
            'apiTitle' => 'Versions of the text',
            'apiDescription' => 'Back-office form chrome only (the read-only list of the kept versions of this text, ConfigboxLegalTextVersions); no value.',
        ];

        // The sections of the form (the board's tabs: Company, Address, Bank, Legal texts), each folding. A store's own
        // fields go into one by their position (model_property_customization/shopdata.php); positions between the
        // ranges stand outside every section.
        $propDefs['company_start'] = ['name' => 'company_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_COMPANY', 'Company'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 150];
        $propDefs['company_end'] = ['name' => 'company_end', 'type' => 'groupend', 'positionForm' => 450];
        $propDefs['contact_start'] = ['name' => 'contact_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_CONTACT', 'Address and contact'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 460];
        $propDefs['contact_end'] = ['name' => 'contact_end', 'type' => 'groupend', 'positionForm' => 1450];
        $propDefs['bank_start'] = ['name' => 'bank_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_BANK', 'Bank'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 1460];
        $propDefs['bank_end'] = ['name' => 'bank_end', 'type' => 'groupend', 'positionForm' => 2050];
        $propDefs['register_start'] = ['name' => 'register_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_REGISTER', 'Tax and register'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 2060];
        $propDefs['register_end'] = ['name' => 'register_end', 'type' => 'groupend', 'positionForm' => 2450];
        $propDefs['description_start'] = ['name' => 'description_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_DESCRIPTION', 'Shop description'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 2850];
        $propDefs['description_end'] = ['name' => 'description_end', 'type' => 'groupend', 'positionForm' => 2950];
        $propDefs['legal_start'] = ['name' => 'legal_start', 'type' => 'groupstart', 'title' => KText::_('SHOPDATA_GROUP_LEGAL', 'Legal texts'), 'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 2960];
        $propDefs['legal_end'] = ['name' => 'legal_end', 'type' => 'groupend', 'positionForm' => 3250];

        return $propDefs;
    }

    /**
     * @param int $id
     * @param string $languageTag
     * @return ConfigboxRecordStore|ConfigboxShopData|null Hydrated ConfigboxRecordStore, plus the legacy `shopcountry` key
     * @throws Exception
     */
    public function getRecord($id, $languageTag = '')
    {
        /** @var ConfigboxRecordStore|null $record */
        $record = parent::getRecord($id, $languageTag);

        if (!$record) {
            return $record;
        }

        // Just for legacy support (shopcountry used to be a string input, now stored as country_id)
        if ($record->country_id) {
            $country = ConfigboxCountryHelper::getCountry($record->country_id);
            $record->shopcountry = $country ? $country->country_name : '';
        } else {
            $record->shopcountry = '';
        }

        return $record;
    }

    /**
     * Stores the record and makes ConfigboxStoreHelper read it again - it keeps the store record for
     * the rest of the request.
     *
     * @param stdClass $data
     * @return mixed What KenedoModel::store() returns
     * @throws Exception
     */
    public function store($data)
    {
        $response = parent::store($data);
        ConfigboxStoreHelper::forgetStoreRecords();
        // A dated copy of every legal text that changed (ConfigboxLegalTextVersions) - a failure never stops the save
        if ($response) {
            try {
                ConfigboxLegalTextVersions::snapshotStore(!empty($data->id) ? (int) $data->id : ConfigboxStoreHelper::getStoreId());
            } catch (Exception $e) {
                KLog::log('The versions of the legal texts could not be kept: '.$e->getMessage(), 'error');
            }
        }
        return $response;
    }
}
