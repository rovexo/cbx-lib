<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * Which guide article explains which back-office screen.
 *
 * A screen is named by its controller (full page loads use the request's controller) or by its view (the AJAX
 * shell refreshes the panel with the injected view's data-view-id, e.g. 'adminproduct' for the form of controller
 * 'adminproducts'). View names resolve through the view class's controllerName property.
 */
class HelpScreens
{
    /**
     * Maps Kenedo admin controller names to the guide article that explains that screen (paths relative to
     * docs/admin-guide). Screens without a good match stay unmapped - the help panel then offers the guide's
     * landing page instead.
     *
     * @return array<string, string> controllerName => article path
     */
    #[LegacyName('ConfigboxHelpHelper::getScreenArticleMap')]
    public function getArticleMap(): array
    {
        return [
            'admindashboard'         => 'getting-started/check-the-dashboard.md',
            'adminpostinstall'         => 'getting-started/run-the-setup-wizard.md',
            'adminsetupassistant'     => 'getting-started/setup-assistant-step-by-step.md',

            'adminproducttree'         => 'products/how-a-product-fits-together.md',
            'adminproducts'         => 'products/add-a-product.md',
            'adminpages'             => 'products/add-pages-and-questions.md',
            'adminquestions'         => 'products/add-pages-and-questions.md',
            'adminanswers'             => 'products/add-answers.md',
            'adminlists'             => 'products/manage-product-lists.md',
            'adminproductdetailpanes' => 'products/product-detail-panes.md',
            'adminproductmedia'     => 'products/product-media-gallery.md',
            'adminproducttransfer'     => 'products/move-products-between-sites.md',

            'adminruleeditor'         => 'rules/build-a-rule.md',

            'admincalculations'     => 'pricing/build-a-calculation.md',
            'admincalcformulas'     => 'pricing/build-a-calculation.md',
            'admincalcmatrices'     => 'pricing/price-with-a-matrix.md',
            'admincalccodes'         => 'pricing/write-a-code-expression.md',

            'admincustomergroups'     => 'commerce/set-up-customer-groups.md',
            'admincurrencies'         => 'commerce/manage-currencies.md',
            'admintaxclasses'         => 'commerce/set-up-taxes.md',
            'admineuvatrates'         => 'commerce/set-up-taxes.md',
            'admintaxexemptions'     => 'commerce/set-up-taxes.md',
            'adminossreport'         => 'commerce/set-up-taxes.md',
            'admincountries'         => 'commerce/set-up-taxes.md',
            'adminstates'             => 'commerce/set-up-taxes.md',
            'admincounties'         => 'commerce/set-up-taxes.md',
            'admincities'             => 'commerce/set-up-taxes.md',
            'adminshippers'         => 'commerce/set-up-shipping.md',
            'adminzones'             => 'commerce/set-up-shipping.md',
            'adminshippingmethods'     => 'commerce/set-up-shipping.md',
            'admindispatch'            => 'orders/pack-and-ship.md',
            'admincarrieraccounts'     => 'commerce/show-carriers-prices.md',
            'adminpaymentmethods'     => 'commerce/set-up-payment-methods.md',
            'adminpaymentproviders' => 'commerce/set-up-payment-methods.md',
            'adminpayments'         => 'orders/track-payments.md',
            'commercepayments'         => 'orders/track-payments.md',

            'adminorders'             => 'orders/process-an-order.md',
            'adminorderslip'         => 'orders/process-an-order.md',
            'admincustomers'         => 'orders/manage-customers.md',
            'adminreviews'             => 'orders/moderate-reviews.md',
            'adminnotifications'     => 'orders/set-up-order-emails.md',

            // Commerce 2 screens (their controller names carry no admin prefix)
            'quotes'                 => 'orders/quotations-and-saved-carts.md',
            'salesorders'             => 'orders/process-an-order.md',
            'parties'                 => 'orders/manage-customers.md',
            'addresses'             => 'orders/manage-customers.md',
            'partyrelationships'     => 'orders/manage-customers.md',
            'companies'             => 'commerce/work-with-sales-partners.md',
            'companyusers'             => 'commerce/work-with-sales-partners.md',
            'salespartnermap'         => 'commerce/work-with-sales-partners.md',
            'regionalsalesmanagers' => 'commerce/work-with-sales-partners.md',
            'admindealstages'         => 'commerce/set-up-deal-stages.md',
            'salespartnerproducts'     => 'commerce/work-with-sales-partners.md',
            'productgrouprates'     => 'commerce/work-with-sales-partners.md',
            'salespartnerterritories' => 'commerce/work-with-sales-partners.md',
            'machineaccesses'         => 'commerce/give-purchasing-systems-access.md',
            'punchoutadmin'         => 'commerce/set-up-punchout-accounts.md',
            'invitations'             => 'commerce/invite-a-sales-partners-employee-or-a-customer.md',
            'managerhome'             => 'commerce/give-a-regional-sales-manager-their-own-view.md',

            'adminbackendassistant'  => 'ai-assistant/work-from-your-own-claude-app.md',
            'adminbuilderassistant'  => 'products/build-a-product-in-the-shop.md',
            'adminshopassistant'     => 'ai-assistant/set-up-the-assistant.md',
            'agentactivity'         => 'ai-assistant/see-what-assistants-did.md',
            'adminchatconversations' => 'ai-assistant/read-the-conversation-journal.md',
            'adminchatrecommendations' => 'ai-assistant/send-recommendations-to-your-team.md',

            'adminconfig'             => 'settings/tour-the-settings-sections.md',
            'adminpermissions'       => 'settings/decide-who-may-do-what.md',
            'adminshopdata'         => 'settings/keep-store-information-current.md',
            'adminuserfields'         => 'settings/tailor-the-customer-fields.md',
            'adminapitokens'         => 'settings/manage-api-tokens.md',
            'adminmykeys'            => 'settings/manage-api-tokens.md',
            'adminserverkeys'        => 'settings/manage-api-tokens.md',
            'admincustomerkeys'      => 'settings/manage-api-tokens.md',
            'adminkeyapps'           => 'settings/manage-api-tokens.md',
            'adminwebhooks'          => 'settings/connect-webhooks.md',
            'adminwebhookdeliveries' => 'settings/connect-webhooks.md',
            'admincustomerwebhooks'  => 'settings/customer-webhooks.md',
            'adminstaffaudit'        => 'settings/data-protection-gdpr.md',
            'admintrackingevents'    => 'settings/follow-your-conversions.md',
            'admingooglesetup'       => 'settings/follow-your-conversions.md',
            'adminlanguages'         => 'settings/add-a-language.md',

            'adminparts'             => 'materials/keep-the-parts-catalogue-in-sync.md',
            'adminpartsources'       => 'materials/keep-the-parts-catalogue-in-sync.md',
            'adminpartsyncruns'      => 'materials/keep-the-parts-catalogue-in-sync.md',
            'adminbomkits'           => 'materials/build-a-materials-list.md',
            'adminbomkititems'       => 'materials/build-a-materials-list.md',
            'adminbomgroups'         => 'materials/build-a-materials-list.md',
            'adminbomitems'          => 'materials/build-a-materials-list.md',
            'adminbomitemattributes' => 'materials/build-a-materials-list.md',
            'adminbomreferences'     => 'materials/check-a-materials-list.md',
            'adminbomchanges'        => 'materials/check-a-materials-list.md',
            'adminbompreview'        => 'materials/check-a-materials-list.md',
            'adminbomcheck'          => 'materials/check-a-materials-list.md',
        ];
    }

    /**
     * The guide article for a given admin screen, or NULL if none is mapped.
     *
     * @param string $screenName Controller or view name, e.g. 'adminproducts' or 'adminproduct'
     * @return string|null Article path relative to docs/admin-guide
     */
    #[LegacyName('ConfigboxHelpHelper::getArticleForScreen')]
    public function getArticleOf(string $screenName): ?string
    {
        $screenName = $this->clean($screenName);

        if (!$screenName) {
            return null;
        }

        $map = $this->getArticleMap();

        if (isset($map[$screenName])) {
            return $map[$screenName];
        }

        // Try the screen name as a view name and look up its controller
        $controllerName = $this->readControllerOfView($screenName, 'Could not resolve view class for help screen key "' . $screenName . '": ');

        return ($controllerName !== null && isset($map[$controllerName])) ? $map[$controllerName] : null;
    }

    /**
     * Resolves a view name to its controller through the view class's controllerName property (e.g.
     * 'adminproduct' - the product form - belongs to controller 'adminproducts').
     */
    public function getControllerOfView(string $viewName): ?string
    {
        return $this->readControllerOfView($viewName, 'Could not resolve view class "' . $viewName . '" for help: ');
    }

    /**
     * @return string A screen's name as it is looked up: lower case, letters, digits and _ only
     */
    public function clean(string $screenName): string
    {
        return \strtolower((string) \preg_replace('/[^a-z0-9_]/i', '', $screenName));
    }

    /**
     * @param string $logPrefix What the log line starts with when the view's class cannot be loaded
     */
    protected function readControllerOfView(string $viewName, string $logPrefix): ?string
    {
        $className = 'ConfigboxView' . \ucfirst($viewName);

        try {
            if (\class_exists($className)) {
                $controllerName = \get_class_vars($className)['controllerName'] ?? null;

                if (!empty($controllerName) && (\is_string($controllerName) || \is_int($controllerName))) {
                    return (string) $controllerName;
                }
            }
        } catch (Throwable $e) {
            KLog::log($logPrefix . $e->getMessage(), 'debug');
        }

        return null;
    }
}
