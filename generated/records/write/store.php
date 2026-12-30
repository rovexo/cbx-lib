<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\ShopDataModel::getPropertyDefinitions()
 * Table:      #__cbx_shopdata
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\ShopDataModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_shopdata record - the storage-data object
 * Rovexo\CbxCore\Store\Models\ShopDataModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordStore.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $accessibilitystatement_de_DE de-DE text of `accessibilitystatement`; NULL when the request did not carry it
 * @property string|null     $accessibilitystatement_en_GB en-GB text of `accessibilitystatement`; NULL when the request did not carry it
 * @property int|string|null $country_id                   Country — Select the country from where sales in this store are made. This is used for VAT calculations.
 * @property string|null     $deliveryinfo_de_DE           de-DE text of `deliveryinfo`; NULL when the request did not carry it
 * @property string|null     $deliveryinfo_en_GB           en-GB text of `deliveryinfo`; NULL when the request did not carry it
 * @property int|string      $id                           Identifies the record on an update; empty or absent on a create.
 * @property string|null     $imprint_de_DE                de-DE text of `imprint`; NULL when the request did not carry it
 * @property string|null     $imprint_en_GB                en-GB text of `imprint`; NULL when the request did not carry it
 * @property string|null     $privacypolicy_de_DE          de-DE text of `privacypolicy`; NULL when the request did not carry it
 * @property string|null     $privacypolicy_en_GB          en-GB text of `privacypolicy`; NULL when the request did not carry it
 * @property string|null     $refundpolicy_de_DE           de-DE text of `refundpolicy`; NULL when the request did not carry it
 * @property string|null     $refundpolicy_en_GB           en-GB text of `refundpolicy`; NULL when the request did not carry it
 * @property string          $shopaddress1                 Address 1 — Street and number of the store's address, printed on quotes, invoices and e-mails.
 * @property string          $shopaddress2                 Address 2 — Additional line of the store's address.
 * @property string          $shopbankaccount              Bank account number — The national bank account number, printed on invoices where IBAN is not used.
 * @property string          $shopbankaccountholder        Bank Account Holder — The holder of the store's bank account, printed on invoices.
 * @property string          $shopbankcode                 Bank code — The national bank code (sort code, routing number), printed on invoices where BIC is not used.
 * @property string          $shopbankname                 Bank name — The name of the store's bank, printed on invoices for bank transfer.
 * @property string          $shopbic                      BIC — The BIC (SWIFT code) of the store's bank, printed on invoices.
 * @property string          $shopcity                     City — City of the store's address.
 * @property string          $shopcompanyname              Company name — The legal name of the company behind the store (for example "Fjordholm Möbelbau GmbH"), printed as the seller on invoices, order e-mails, documents and e-invoices. Empty means the shop name stands in for it.
 * @property string          $shopcomreg                   Company register — The register court and the company's number in the commercial register, printed in the seller details of mails and documents.
 * @property string|null     $shopdesc_de_DE               de-DE text of `shopdesc`; NULL when the request did not carry it
 * @property string|null     $shopdesc_en_GB               en-GB text of `shopdesc`; NULL when the request did not carry it
 * @property string          $shopemailcopies              Address for the store's copies — Where the store's own copies of new orders, quote requests and withdrawals go. Empty means the sales e-mail address (shopemailsales) receives them.
 * @property string          $shopemailsales               Email Sales — The sales e-mail address: shown to customers and used as the sender of the store's e-mails.
 * @property string          $shopemailsupport             Email Support — The support e-mail address shown to customers.
 * @property string          $shopfax                      Fax — The fax number, printed on documents when set. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property string          $shopiban                     IBAN — The IBAN of the store's bank account, printed on invoices.
 * @property string          $shoplegalvenue               Legal Venue — The place of jurisdiction, printed in the legal notice of documents.
 * @property string          $shoplogo                     Logo — The store's logo image, used on documents and e-mails. The file name; `shoplogo_href` is its URL. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property string          $shopname                     Shop Name — The shop name appears in various places like invoices, email and PDF footers, sender name of emails etc.
 * @property string          $shopowner                    Managing director — The name of the person who manages or represents the company, as printed in the seller details of mails and documents.
 * @property string          $shopphonesales               Phone Sales — The sales phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property string          $shopphonesupport             Phone Support — The support phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property string          $shoptaxregno                 Tax registration number outside the EU — The store's registration number for a tax other than EU VAT (e.g. a Canadian GST/HST number). Invoices print it beside the first named tax: "GST 5 % on … (GST no. …)". Empty when the store has none.
 * @property string          $shopuid                      VAT IN — The store's VAT identification number, printed on invoices.
 * @property string          $shopwebsite                  Shop Website — The URL will be displayed in email and PDF footers. The scheme (http or https) is optional.
 * @property string          $shopzipcode                  ZIP Code — Postal code of the store's address.
 * @property int|string|null $state_id                     State — Select the state from where sales in this store are made. This is used for VAT calculations.
 * @property string|null     $tac_de_DE                    de-DE text of `tac`; NULL when the request did not carry it
 * @property string|null     $tac_en_GB                    en-GB text of `tac`; NULL when the request did not carry it
 * @property string|null     $withdrawal_after_de_DE       de-DE text of `withdrawal_after`; NULL when the request did not carry it
 * @property string|null     $withdrawal_after_en_GB       en-GB text of `withdrawal_after`; NULL when the request did not carry it
 * @property string|null     $withdrawalform_de_DE         de-DE text of `withdrawalform`; NULL when the request did not carry it
 * @property string|null     $withdrawalform_en_GB         en-GB text of `withdrawalform`; NULL when the request did not carry it
 */
class ConfigboxWriteStore extends stdClass {}
