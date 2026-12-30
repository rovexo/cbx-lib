<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the shipped steps say about themselves: what a step is for, what happens when it is skipped, the words it
 * uses (SetupTerms) and its help page; and the one line a new step gets on an upgrader's welcome.
 *
 * A step that is a class of its own says these in its definition. A store changes them through
 * onConfigboxGetSetupSteps, or replaces this class with `CbxCustom\Store\SetupAssistant\StepGuides`.
 */
class StepGuides
{
    /** The guide article with a section per step (each step's "Read more" opens the help drawer at its section) */
    public const HELP_ARTICLE = 'getting-started/setup-assistant-step-by-step.md';

    /**
     * @return array<string, array<string, mixed>> step key => about, skip, terms (keys of SetupTerms), help
     */
    #[LegacyName('ConfigboxSetupAssistant::getStepGuides')]
    public function getAll(): array
    {
        return [

            'features' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_FEATURES', 'CBX can do a lot, and most stores need only part of it. What you tick here decides which steps follow, so you only see what your store needs. You can tick more later.'),
                'skip' => '',
                'terms' => ['commerce'],
                'help' => 'what-will-you-use',
            ],

            'country' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_COUNTRY', 'Consumer law, VAT and invoicing rules depend on where your business is, who buys from you and where you deliver. From your answers the assistant lists each legal and tax feature as required, recommended or your choice, with one line why. You switch them on or off here; the same switches are under Settings › Legal and tax.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_COUNTRY', 'Nothing is switched on or off. The dashboard keeps reminding you until you come back.'),
                'terms' => [],
                'help' => 'your-country-and-the-law',
            ],

            'legal' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_LEGAL', 'Consumers in the EU have to get your terms, the withdrawal policy and the delivery costs before they order.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_LEGAL', 'The checkout still works, but a missing text is not shown, and the dashboard keeps reminding you.'),
                'terms' => [],
                'help' => 'legal-texts-and-withdrawal',
            ],

            'eutax' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_EUTAX', 'Whether EU businesses buy without VAT, and whose VAT applies to consumers in other EU countries.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_EUTAX', 'The shop keeps charging as it does now. The dashboard keeps reminding you.'),
                'terms' => [],
                'help' => 'taxes-in-the-eu',
            ],

            'invoices' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_INVOICES', 'CBX can make the invoice of every checkout order, as a PDF and as an e-invoice.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_INVOICES', 'Invoices are made as they are now. The dashboard keeps reminding you.'),
                'terms' => [],
                'help' => 'invoices-and-e-invoices',
            ],

            'privacy' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_PRIVACY', 'Where customers read how you handle their data, and how long CBX keeps the record of who in your team opened it.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_PRIVACY', 'The shop links to the privacy page it finds. The dashboard keeps reminding you.'),
                'terms' => [],
                'help' => 'data-protection',
            ],

            'accounts' => [
                'about' => KText::_('SETUP_STEP_ACCOUNTS_ABOUT', 'With a company account, several people of one customer company buy together: shared addresses, the company’s own prices, and approvals inside the company. Your website sorts its user accounts into groups; with one group for each kind of account you can show a page or menu item to one kind only, and the shop knows who may do what.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_GROUPS', 'Everybody sees the same menu, and the people who approve or price get no menu item of their own. The shop works all the same; you can make the groups later from the dashboard.'),
                'terms' => ['company_account', 'website_group', 'access_level', 'customer_group'],
                'help' => 'customer-accounts',
            ],

            'staff' => [
                'about' => KText::_('SETUP_STEP_STAFF_ABOUT', 'People get roles, such as Quote desk or Finance. A role opens the parts of CBX its people need; the rest is not shown to them. A person can have several roles.'),
                'skip' => KText::_('SETUP_STEP_STAFF_SKIP', 'Everybody who has access keeps it. You invite people and change roles any time under Permissions.'),
                'terms' => [],
                'help' => 'your-staff',
            ],

            'roles' => [
                'about' => KText::_('SETUP_STEP_ROLES_ABOUT', 'A dealer who wants to become a sales partner, a customer who wants a company account, a quote that waits for its prices, what visitors of the AI assistant asked for: each waits for a person at your store. Whoever you choose is told by e-mail and decides in the back office.'),
                'skip' => KText::_('SETUP_STEP_ROLES_SKIP', 'Requests still come in, but nobody is told. They wait until somebody opens the Approvals page.'),
                'terms' => ['account_request', 'approval', 'pricer', 'recommendation', 'supervisor'],
                'help' => 'who-handles-what',
            ],

            'bom' => [
                'about' => KText::_('SETUP_STEP_BOM_ABOUT', 'Every order gets its materials list and production sheet. Choose at which order status the list is mailed to you and handed to your ERP, and whether quotes, orders and invoices print the configuration code.'),
                'skip' => KText::_('SETUP_STEP_BOM_SKIP', 'The lists are made all the same; you open them on the order.'),
                'terms' => [],
                'help' => 'bill-of-materials',
            ],

            'quotes' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_QUOTES', 'A quote is a written offer with prices that the customer can accept online. With automatic pricing the customer sees the price at once. With manual pricing the request comes to you first, you set the prices, and then the customer gets the quote.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_QUOTES', 'Quotes keep the settings shown here. If they wait for prices and nobody is chosen to price them, requests wait without anybody being told.'),
                'terms' => ['quote', 'quote_pricing', 'pricer'],
                'help' => 'quotes-and-their-prices',
            ],

            'partners' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_PARTNERS', 'Sales partners – dealers, resellers, agents – sell your products to customers of their own. Here you set what they earn unless their own record says otherwise, and what they have to tell you about their customers.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_PARTNERS', 'Sales partners work with the settings shown here. You can give each partner its own commission and pricing on its record any time.'),
                'terms' => ['sales_partner', 'commission', 'territory'],
                'help' => 'sales-partners',
            ],

            'agents' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_AGENTS', 'More and more buyers let an AI program work for them. Here you decide whose AI agents may configure products, ask for quotes and order in your store, and whether their orders wait for your approval.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_AGENTS', 'The settings shown here apply. Agents can only act for customers who connected them to their account.'),
                'terms' => ['ai_agent', 'approval'],
                'help' => 'customers-ai-agents',
            ],

            'assistant' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_ASSISTANT', 'The AI assistant is a chat on your website. It knows your products, answers visitors’ questions and helps them find and configure the right product. It needs a key from an account with an AI provider; its use is billed to that account.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_ASSISTANT', 'Without a key the chat does not show on your website.'),
                'terms' => ['ai_assistant', 'api_key'],
                'help' => 'ai-assistant',
            ],

            'shop' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_SHOP', 'Customers who order from the cart choose at checkout how to pay and how their order reaches them. They can only choose what is active here.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_SHOP', 'Without an active payment method, customers cannot finish an order at checkout.'),
                'terms' => ['payment_method', 'shipping_method'],
                'help' => 'payment-and-shipping',
            ],

            'procurement' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_PROCUREMENT', 'Large companies often buy through a purchasing system. Their buyers come into your shop from that system, fill the cart, and the cart goes back to their system for approval; the purchase order that follows becomes an order here. Nothing needs setting up until the first customer asks for it.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_PROCUREMENT', 'Nothing changes – you set up each customer’s connection when they ask for it.'),
                'terms' => ['punchout'],
                'help' => 'purchasing-systems',
            ],

            'menu' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_MENU', 'Pages such as the cart, the sign-in page and the customer area only appear on your website once a menu item leads to them. The assistant adds the ones your store needs, each shown only to the accounts it is for.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_MENU', 'Visitors cannot find these pages from the menu. You can add the menu items yourself in the website’s menus, or later from the dashboard.'),
                'terms' => ['menu_item', 'access_level'],
                'help' => 'menu-items-for-the-shops-pages',
            ],

            'jobs' => [
                'about' => KText::_('SETUP_ASSISTANT_ABOUT_JOBS', 'Some work has to happen even when nobody visits the site: reading the AI assistant’s conversations, passing messages on to systems you connected, checking payments that are still open. Your web server starts this work at set times, once somebody has added the lines below to its scheduler.'),
                'skip' => KText::_('SETUP_ASSISTANT_SKIP_JOBS', 'The work waits until somebody starts it by hand. The dashboard shows a warning for each job that has not run.'),
                'terms' => ['scheduled_job'],
                'help' => 'scheduled-jobs',
            ],

            // The end: where each step stands, and what comes next.
            'summary' => [
                'about' => KText::_('SETUP_ASSISTANT_STEP_SUMMARY_INTRO', 'This is where each step stands. What is left also shows on the dashboard, under Store setup.'),
                'skip' => '',
                'terms' => [],
                'help' => '',
            ],

        ];
    }

    /**
     * What a new step sets up, in a few words, for the welcome of an upgrader ("New: <step> - <line>").
     *
     * @return array<string, mixed> step key => line
     */
    #[LegacyName('ConfigboxSetupAssistant::getNewsLines')]
    public function getNewsLines(): array
    {
        return [
            'aihelper' => KText::_('SETUP_NEWS_AIHELPER', 'an assistant that explains, fills in and drafts – your key from Settings › AI works'),
            'country' => KText::_('SETUP_NEWS_COUNTRY', 'which legal and tax features your store needs'),
            'legal' => KText::_('SETUP_NEWS_LEGAL_TEXTS', 'the withdrawal button and your legal texts'),
            'eutax' => KText::_('SETUP_NEWS_EUTAX', 'One-Stop Shop and VAT ID checks'),
            'invoices' => KText::_('SETUP_NEWS_INVOICES', 'e-invoices for business customers'),
            'privacy' => KText::_('SETUP_NEWS_PRIVACY', 'cookie consent, who opened customer data'),
            'staff' => KText::_('SETUP_NEWS_STAFF', 'what each person in the back office may do'),
            'roles' => KText::_('SETUP_NEWS_ROLES', 'who decides account requests and prices quotes'),
            'assistant' => KText::_('SETUP_NEWS_ASSISTANT', 'a chat that helps visitors configure'),
            'agents' => KText::_('SETUP_NEWS_AGENTS', 'what your customers’ AI agents may do'),
            'bom' => KText::_('SETUP_NEWS_BOM', 'a parts list for every order'),
            'procurement' => KText::_('SETUP_NEWS_PROCUREMENT', 'buyers who order from their purchasing system'),
        ];
    }
}
