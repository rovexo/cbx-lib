<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxSetupMenu;
use KText;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTexts;

/**
 * The steps that ship as definitions (the others are classes of their own, StepClasses), in the order they are
 * defined in: that order breaks a tie between two steps of one phase and position.
 *
 * A store changes a step through onConfigboxGetSetupSteps, or replaces this class with
 * `CbxCustom\Store\SetupAssistant\ShippedSteps`.
 */
class ShippedSteps
{
    /**
     * The version of the shipped step set. Raise it in the release that adds a step (and stamp that step with
     * `since`): a store whose assistant saw an older set is shown what came since.
     */
    public const VERSION = '3.8.956';

    /** The order the shipped definitions are in */
    protected const ORDER = [
        'features', 'country', 'legal', 'eutax', 'invoices', 'privacy', 'quotes', 'accounts', 'partners', 'staff', 'roles',
        'bom', 'agents', 'assistant', 'shop', 'procurement', 'menu', 'jobs', 'summary',
    ];

    public function __construct(
        protected LegalStepDefinitions $legalSteps,
        protected SellingStepDefinitions $sellingSteps,
        protected PeopleStepDefinitions $peopleSteps,
        protected AiStepDefinitions $aiSteps,
        protected JobTexts $jobTexts
    ) {
    }

    /**
     * @return array<string, array<string, mixed>> step key => definition
     */
    public function get(): array
    {
        $all = $this->getOwn() + $this->legalSteps->get() + $this->sellingSteps->get() + $this->peopleSteps->get() + $this->aiSteps->get();
        $steps = [];

        foreach (self::ORDER as $key) {
            if (isset($all[$key])) {
                $steps[$key] = $all[$key];
                unset($all[$key]);
            }
        }

        // What a replaced definition class adds comes after the shipped ones.
        return $steps + $all;
    }

    /**
     * @return array<string, array<string, mixed>> The first step, and the steps of the phase "Go live"
     */
    protected function getOwn(): array
    {
        return [

            'features' => [
                'type' => 'features',
                'phase' => 'store', 'position' => 50, 'required' => true,
                'features' => [SetupFeatures::EVERY_STORE],
                'title' => KText::_('SETUP_ASSISTANT_STEP_FEATURES', 'What will you use?'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_FEATURES_PURPOSE', 'Tick what your store offers. Only the steps these need follow.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_FEATURES_INTRO', 'Tick what your store will offer. The assistant then shows only the steps these need, and switches on what is off. Nothing you leave unticked is switched off – you can change that in the Settings any time.'),
            ],

            'menu' => [
                'type' => 'action',
                'phase' => 'live', 'position' => 10,
                'features' => [SetupFeatures::SHOP, SetupFeatures::QUOTES, SetupFeatures::PARTNERS, SetupFeatures::COMPANIES],
                'available' => $this->isMenuAvailable(),
                'title' => KText::_('SETUP_ASSISTANT_STEP_MENU_TITLE', 'Menu items'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_MENU_PURPOSE', 'Put the pages of your store into your website’s menu.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_MENU_INTRO_PRODUCTS', 'Visitors reach your products, the cart, the sign-in page and the areas of your shop through the website’s menu, and your legal pages through a menu in the footer. The assistant adds what is missing, in every language of the site – a product list with your products too, where there is none.'),
                'task' => 'createMenuItems',
                'taskLabel' => KText::_('SETUP_CHECK_MENU_FIX', 'Create the missing menu items'),
            ],

            'jobs' => [
                'type' => 'jobs',
                'phase' => 'live', 'position' => 20,
                'features' => [SetupFeatures::EVERY_STORE],
                'title' => KText::_('SETUP_ASSISTANT_STEP_JOBS', 'Scheduled jobs'),
                // Per platform: WordPress and Magento run the jobs with a scheduler of their own.
                'intro' => KText::_('SETUP_ASSISTANT_STEP_JOBS_PURPOSE', 'A few things must run on a schedule – your server’s scheduler starts them.'),
                'introMore' => $this->jobTexts->getOfScheduler()['intro'],
            ],

            'summary' => [
                'type' => 'summary',
                'phase' => 'live', 'position' => 30,
                'features' => [SetupFeatures::EVERY_STORE],
                'title' => KText::_('SETUP_ASSISTANT_STEP_READY', 'Ready to sell'),
                'intro' => '',
            ],

        ];
    }

    /**
     * @return mixed Whether the host has menus to put the store's pages in
     */
    protected function isMenuAvailable(): mixed
    {
        return ConfigboxSetupMenu::isAvailable();
    }
}
