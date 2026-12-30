<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use ConfigboxAiModels;
use ConfigboxLegalTextVersions;
use ConfigboxSetupLegalTexts;
use ConfigboxWithdrawal;
use KenedoLanguageHelper;
use KenedoView;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Compliance\CountryRules;
use Rovexo\CbxCore\Store\Compliance\StoreAnswers;
use Rovexo\CbxCore\Store\SetupAssistant\CheckoutPayments;
use Rovexo\CbxCore\Store\StoreIdentity;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * read_legal_basis: everything the store has entered that a legal text is built from - its name, address and
 * contact, its tax numbers, its country and where it delivers, the withdrawal period and what the law of its country
 * sets, its languages, the ways to pay and to ship its checkout offers, its AI chat - plus the template of the text.
 * The model drafts from this and invents nothing.
 *
 * The ways to pay are what the checkout customers use offers (Commerce's payment providers while Commerce is on):
 * the classic payment methods alone left a Commerce store's terms saying it took no payment at all.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\LegalBasis`.
 */
class LegalBasis
{
    public function __construct(
        protected StoreRecords $storeRecords,
        protected StoreIdentity $storeIdentity,
        protected StoreAnswers $storeAnswers,
        protected CountryRules $countryRules,
        protected CheckoutPayments $checkoutPayments,
        protected AdvisorSettings $advisorSettings
    ) {
    }

    /**
     * @param array<array-key, mixed> $input text: which legal text (terms, privacy, withdrawal ...)
     * @return array{text: string, isError: bool, event: array<string, mixed>|null} text: the basis as JSON
     */
    public function read(array $input): array
    {
        $key = isset($input['text']) ? LooseInput::text($input['text']) : '';
        $labels = $this->getTextLabels();

        if (!isset($labels[$key])) {
            return ToolOutcomes::refuse('There is no legal text "' . $key . '". Texts: ' . \implode(', ', \array_keys($labels)) . '.');
        }

        $record = $this->storeRecords->get();
        $store = Row::of($record);
        $country = $this->storeAnswers->getCountryCode();
        $template = $this->getTemplateHtml($key);
        $languages = $this->getLanguageTags();
        $methods = $this->checkoutPayments->getMethodNames();
        $ai = $this->getAiFacts();
        $withdrawal = $this->getWithdrawalSettings();

        $basis = [
            'text' => $key,
            'title' => $labels[$key],
            'legalName' => $this->storeIdentity->getLegalName($record),
            'storeName' => ($store !== null) ? $store->string('shopname') : '',
            'address' => $this->getAddressLine($record),
            'email' => ($store !== null) ? \trim($store->string('shopemailsales')) : '',
            'phone' => ($store !== null) ? \trim($store->string('shopphonesales')) : '',
            'website' => ($store !== null) ? \trim($store->string('shopwebsite')) : '',
            'vatId' => ($store !== null) ? \trim($store->string('shopuid')) : '',
            'taxNumber' => ($store !== null) ? \trim($store->string('shoptaxregno')) : '',
            'managingDirector' => ($store !== null) ? \trim($store->string('shopowner')) : '',
            'companyRegister' => ($store !== null) ? \trim($store->string('shopcomreg')) : '',
            'country' => ($country !== '') ? $this->storeAnswers->getCountryName($country) : '',
            'deliversTo' => $this->getDeliveryCountriesText(),
            // The figures a withdrawal policy states: the store's own period, and what the law of its country sets (null: no
            // figure on file - the text then names none)
            'withdrawalPeriodDays' => $withdrawal['periodDays'],
            'withdrawalPeriodStarts' => $withdrawal['periodStarts'],
            // Not a figure of the policy: the days CBX adds to the dispatch for the way to the customer (no law sets them)
            'withdrawalDeliveryDays' => $withdrawal['deliveryDays'],
            'withdrawalByLaw' => $this->countryRules->getWithdrawalTerms(),
            'languages' => $languages,
            'writtenIn' => $this->getWrittenLanguages($key),
            'paymentMethods' => $methods['payment'],
            'shippingMethods' => $methods['shipping'],
            'checkoutMethodsNote' => ($methods['checkout'] === 'platform')
                ? 'The platform\'s own checkout takes the payments and the shipping: CBX does not know its payment and shipping methods - ask the admin, never write that there are none.'
                : '',
            'aiChatOnWebsite' => $ai['chatOnWebsite'],
            'aiProvider' => $ai['provider'],
            'aiOutsideEea' => $ai['outsideEea'],
            'aiAsksConsent' => $ai['asksConsent'],
            'template' => \trim((string) \preg_replace('/\s+/u', ' ', \strip_tags(\str_replace(['</h3>', '</p>', '</li>'], ["</h3>\n", "</p>\n", "</li>\n"], $template)))),
        ];

        return [
            'text' => (string) \json_encode($basis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'isError' => false,
            'event' => [
                'event_type' => 'tool_call',
                'tool_name' => 'read_legal_basis',
                'outcome' => 'ok',
                'detail' => 'Read what the store has entered for the ' . $labels[$key],
                'payload' => ['label' => 'Read your store: ' . $labels[$key]],
            ],
        ];
    }

    /**
     * The legal texts and their names (text key => name): asked from the legal texts' class from before the
     * namespaces, as is everything below this line from the class it names.
     *
     * @return array<array-key, string>
     */
    protected function getTextLabels(): array
    {
        return ConfigboxLegalTextVersions::getTextLabels();
    }

    /**
     * @return string HTML: the template of a text, as the setup assistant's legal step shows it; '' for none
     */
    protected function getTemplateHtml(string $key): string
    {
        // The template is a part of the setup assistant's view, so that a store's own part is found
        $view = KenedoView::getView('ConfigboxViewAdminsetupassistant');

        return \is_a($view, 'ConfigboxViewAdminsetupassistant') ? ConfigboxSetupLegalTexts::getTemplateHtml($key, $view) : '';
    }

    /**
     * @return string "Street 1, 1010 Vienna, Austria"
     */
    protected function getAddressLine(?object $store): string
    {
        return (string) ConfigboxSetupLegalTexts::getAddressLine($store);
    }

    /**
     * @return string Where the store delivers, as a phrase; '' while unanswered
     */
    protected function getDeliveryCountriesText(): string
    {
        return (string) ConfigboxSetupLegalTexts::getDeliveryCountriesText();
    }

    /**
     * @return array<array-key, mixed> The language tags the text is written in
     */
    protected function getWrittenLanguages(string $key): array
    {
        return LooseInput::items(ConfigboxSetupLegalTexts::getWrittenLanguages($key));
    }

    /**
     * @return list<array-key> The tags of the store's languages
     */
    protected function getLanguageTags(): array
    {
        return \array_keys(LooseInput::items(KenedoLanguageHelper::getActiveLanguages()));
    }

    /**
     * The withdrawal period as the store set it.
     *
     * @return array{periodDays: mixed, periodStarts: mixed, deliveryDays: mixed}
     */
    protected function getWithdrawalSettings(): array
    {
        return [
            'periodDays' => ConfigboxWithdrawal::getPeriodDays(),
            'periodStarts' => ConfigboxWithdrawal::getPeriodStart(),
            'deliveryDays' => ConfigboxWithdrawal::getDeliveryDays(),
        ];
    }

    /**
     * The store's AI chat: whether it is on the website, whose model answers, whether that provider processes outside
     * the EU/EEA (null: no model chosen, or one this version does not offer) and whether visitors are asked for
     * consent (null: not set).
     *
     * @return array{chatOnWebsite: bool, provider: mixed, outsideEea: mixed, asksConsent: bool|null}
     */
    protected function getAiFacts(): array
    {
        $ai = LooseInput::items($this->advisorSettings->get());
        $config = Row::of($this->advisorSettings->getRow());
        $model = LooseInput::text($ai['model'] ?? '');
        $route = !empty($model) ? ConfigboxAiModels::resolve($model) : null;

        return [
            'chatOnWebsite' => !empty($ai['enabled']) || !empty($ai['catalogEnabled']),
            'provider' => !empty($model) ? ConfigboxAiModels::getProviderName($model) : '',
            'outsideEea' => $route ? ConfigboxAiModels::processesOutsideEea($route['provider']['id']) : null,
            'asksConsent' => ($config !== null && $config->has('ai_ask_consent')) ? ($config->string('ai_ask_consent') === '1') : null,
        ];
    }
}
