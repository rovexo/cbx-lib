<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The words the steps use that somebody new to ConfigBox may not know, one line each.
 *
 * A store adds or rewords one by replacing this class with `CbxCustom\Store\SetupAssistant\SetupTerms` (the
 * texts themselves are KText keys, open to overrides.ini).
 */
class SetupTerms
{
    /**
     * @return array<string, array{term: mixed, text: mixed}> key => term, text
     */
    #[LegacyName('ConfigboxSetupAssistant::getTerms')]
    public function getAll(): array
    {
        return [
            'commerce' => [
                'term' => KText::_('SETUP_TERM_COMMERCE', 'Commerce'),
                'text' => KText::_('SETUP_TERM_COMMERCE_TEXT_CART', 'CBX’s system for quotes, company and partner accounts and their orders. Once it is on, also in evaluation, the cart offers its checkout and quote request in place of the present ones; Live in the Settings makes the switch final.'),
            ],
            'website_group' => [
                'term' => KText::_('SETUP_TERM_WEBSITE_GROUP', 'Website group'),
                'text' => KText::_('SETUP_TERM_WEBSITE_GROUP_TEXT', 'A user group of your website. It decides which pages and menu items an account sees, and what it may do.'),
            ],
            'access_level' => [
                'term' => KText::_('SETUP_TERM_ACCESS_LEVEL', 'Access level'),
                'text' => KText::_('SETUP_TERM_ACCESS_LEVEL_TEXT', 'Says who a page or menu item is shown to. Each website group the assistant makes gets an access level of the same name.'),
            ],
            'customer_group' => [
                'term' => KText::_('SETUP_TERM_CUSTOMER_GROUP', 'Customer group'),
                'text' => KText::_('SETUP_TERM_CUSTOMER_GROUP_TEXT', 'CBX’s own grouping for prices: every customer is in one, and a group can get a discount, prices shown with or without tax, or no prices at all.'),
            ],
            'account_request' => [
                'term' => KText::_('SETUP_TERM_ACCOUNT_REQUEST', 'Account request'),
                'text' => KText::_('SETUP_TERM_ACCOUNT_REQUEST_TEXT', 'Somebody asks to become a sales partner, to get a company account or to use an AI agent. It waits until a person at your store says yes or no.'),
            ],
            'approval' => [
                'term' => KText::_('SETUP_TERM_APPROVAL', 'Approval'),
                'text' => KText::_('SETUP_TERM_APPROVAL_TEXT', 'A yes or no from a person before something goes ahead, given on the Approvals page in the back office or on your website.'),
            ],
            'quote' => [
                'term' => KText::_('SETUP_TERM_QUOTE', 'Quote'),
                'text' => KText::_('SETUP_TERM_QUOTE_TEXT', 'A written offer with prices and a date until which it is valid. The customer can accept it online, and it then becomes an order.'),
            ],
            'quote_pricing' => [
                'term' => KText::_('SETUP_TERM_QUOTE_PRICING', 'Automatic or manual pricing'),
                'text' => KText::_('SETUP_TERM_QUOTE_PRICING_TEXT', 'Automatic: the quote is priced at once, the same way as the cart. Manual: the request waits until a person at your store has set the prices.'),
            ],
            'pricer' => [
                'term' => KText::_('SETUP_TERM_PRICER', 'People who price quotes'),
                'text' => KText::_('SETUP_TERM_PRICER_TEXT', 'The people at your store who set the prices of quotes that wait for prices. They get an e-mail for each one.'),
            ],
            'sales_partner' => [
                'term' => KText::_('SETUP_TERM_SALES_PARTNER', 'Sales partner'),
                'text' => KText::_('SETUP_TERM_SALES_PARTNER_TEXT', 'A dealer, reseller or agent who sells your products to customers of their own, with an area of their own on your website.'),
            ],
            'commission' => [
                'term' => KText::_('SETUP_TERM_COMMISSION', 'Commission'),
                'text' => KText::_('SETUP_TERM_COMMISSION_TEXT', 'The share of a sale’s net value that the sales partner earns.'),
            ],
            'territory' => [
                'term' => KText::_('SETUP_TERM_TERRITORY', 'Sales territory'),
                'text' => KText::_('SETUP_TERM_TERRITORY_TEXT', 'The countries or regions a sales partner looks after, drawn on a map.'),
            ],
            'company_account' => [
                'term' => KText::_('SETUP_TERM_COMPANY_ACCOUNT', 'Company account'),
                'text' => KText::_('SETUP_TERM_COMPANY_ACCOUNT_TEXT', 'One account for a customer company, shared by its colleagues, with the company’s addresses, prices and approvals.'),
            ],
            'ai_agent' => [
                'term' => KText::_('SETUP_TERM_AI_AGENT', 'AI agent'),
                'text' => KText::_('SETUP_TERM_AI_AGENT_TEXT', 'An AI program a customer uses – such as ChatGPT or Claude – that can configure products, ask for quotes and order on their behalf.'),
            ],
            'ai_assistant' => [
                'term' => KText::_('SETUP_TERM_AI_ASSISTANT', 'AI assistant'),
                'text' => KText::_('SETUP_TERM_AI_ASSISTANT_TEXT', 'The chat on your website that helps visitors choose and configure. It runs on the AI provider and model you choose.'),
            ],
            'api_key' => [
                'term' => KText::_('SETUP_TERM_API_KEY', 'API key'),
                'text' => KText::_('SETUP_TERM_API_KEY_TEXT', 'A long code from your account with the AI provider, like a password. It lets the assistant work, and its use is billed to that account.'),
            ],
            'recommendation' => [
                'term' => KText::_('SETUP_TERM_RECOMMENDATION', 'Recommendation'),
                'text' => KText::_('SETUP_TERM_RECOMMENDATION_TEXT', 'Something the AI assistant’s conversations brought up that a person at your store should act on, such as product information that was missing.'),
            ],
            'supervisor' => [
                'term' => KText::_('SETUP_TERM_SUPERVISOR', 'Supervisor'),
                'text' => KText::_('SETUP_TERM_SUPERVISOR_TEXT', 'One person who gets every recommendation first and hands each to the right colleague.'),
            ],
            'payment_method' => [
                'term' => KText::_('SETUP_TERM_PAYMENT_METHOD', 'Payment method'),
                'text' => KText::_('SETUP_TERM_PAYMENT_METHOD_TEXT', 'A way to pay at checkout: bank transfer, cash on delivery, or a card and wallet payment service you have an account with.'),
            ],
            'shipping_method' => [
                'term' => KText::_('SETUP_TERM_SHIPPING_METHOD', 'Shipping method'),
                'text' => KText::_('SETUP_TERM_SHIPPING_METHOD_TEXT', 'A way an order reaches the customer – a parcel service, a freight forwarder, collection – with its price.'),
            ],
            'punchout' => [
                'term' => KText::_('SETUP_TERM_PUNCHOUT', 'PunchOut'),
                'text' => KText::_('SETUP_TERM_PUNCHOUT_TEXT', 'A buyer starts in their company’s purchasing system (SAP Ariba, Coupa …), shops in your store, and the cart goes back to that system.'),
            ],
            'menu_item' => [
                'term' => KText::_('SETUP_TERM_MENU_ITEM', 'Menu item'),
                'text' => KText::_('SETUP_TERM_MENU_ITEM_TEXT', 'An entry in your website’s menu that opens a page.'),
            ],
            'scheduled_job' => [
                'term' => KText::_('SETUP_TERM_SCHEDULED_JOB', 'Scheduled job'),
                'text' => KText::_('SETUP_TERM_SCHEDULED_JOB_TEXT', 'Work the web server starts by itself at set times. Its scheduler is often called cron; your hosting control panel usually has a page for it.'),
            ],
        ];
    }
}
