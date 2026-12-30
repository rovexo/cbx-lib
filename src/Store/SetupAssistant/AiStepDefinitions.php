<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalSettings;

/**
 * The steps of the phase "AI" as they ship: customers' AI agents and the AI assistant on the website.
 *
 * A store changes a step through onConfigboxGetSetupSteps, or replaces this class with
 * `CbxCustom\Store\SetupAssistant\AiStepDefinitions`.
 */
class AiStepDefinitions
{
    public function __construct(protected AssistantModels $assistantModels)
    {
    }

    /**
     * @return array<string, array<string, mixed>> step key => definition (the keys are said at StepList::getAll())
     */
    public function get(): array
    {
        return [

            'agents' => [
                'type' => 'fields',
                'phase' => 'ai', 'position' => 20,
                'features' => [SetupFeatures::AGENTS],
                'title' => KText::_('SETUP_ASSISTANT_STEP_AGENTS', 'Customers’ AI agents'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_AGENTS_PURPOSE', 'Whether customers’ own AI tools may configure and order for them.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_AGENTS_MORE', 'Who may connect an AI agent to your store, and whether the orders an agent places wait for your approval. What you set here is the rule for the whole store: a customer group, a customer’s company or sales partner, and the customer’s own record can each say something else – the most specific one decides. On request means: not until a request is approved.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['agent_access_personal', 'agent_access_company', 'agent_access_partners', 'agent_order_approval'],
                // The three kinds of account as one table (kind × Always allowed / On request / Not allowed)
                'fieldsInPart' => ['agent_access_personal' => 'agents_table', 'agent_access_company' => 'agents_table', 'agent_access_partners' => 'agents_table'],
                'fieldLabels' => ['agent_order_approval' => KText::_('SETUP_AGENTS_ORDERS_LABEL', 'Orders placed by AI agents')],
                'fieldHelps' => ['agent_order_approval' => ''],
                'fieldChoices' => [
                    'agent_order_approval' => [
                        StoreApprovalSettings::AUTO => ['label' => KText::_('SETUP_AGENTS_ORDERS_AUTO', 'Are accepted'), 'hint' => KText::_('SETUP_AGENTS_ORDERS_AUTO_HINT', 'like any other order')],
                        StoreApprovalSettings::HOLD => ['label' => KText::_('SETUP_AGENTS_ORDERS_HOLD', 'Wait until you approve them'), 'hint' => KText::_('SETUP_AGENTS_ORDERS_HOLD_HINT', 'in Approvals; the agent is told')],
                    ],
                ],
            ],

            'assistant' => [
                'type' => 'fields',
                'phase' => 'ai', 'position' => 10,
                'features' => [SetupFeatures::ASSISTANT],
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT', 'AI assistant on your website'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT_PURPOSE', 'A chat that helps visitors find and configure a product.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT_INTRO', 'The assistant runs on the AI provider and model you choose, with your store’s key. Choose where it shows. Its persona, greeting and house rules are in the Settings under AI assistants.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                // The model decides the provider; of the keys only that provider's shows (getAiKeyChoices()).
                'fields' => \array_merge(['ai_advisor_enabled', 'ai_catalog_advisor_enabled', 'ai_model'], \array_keys($this->assistantModels->getKeyChoices())),
                'fieldLabels' => [
                    'ai_advisor_enabled' => KText::_('SETUP_AI_HELP_IN_CONFIGURATOR', 'Help in the configurator'),
                    'ai_catalog_advisor_enabled' => KText::_('SETUP_AI_PRODUCT_FINDER', 'Product finder on product lists and product pages'),
                ],
                'fieldSwitches' => [
                    'ai_advisor_enabled' => ['hint' => KText::_('SETUP_AI_HELP_IN_CONFIGURATOR_HINT', 'Visitors ask while they configure; the assistant can choose answers for them.')],
                    'ai_catalog_advisor_enabled' => ['hint' => KText::_('SETUP_AI_PRODUCT_FINDER_HINT', 'Visitors describe what they need and get matching products.')],
                ],
            ],

        ];
    }
}
