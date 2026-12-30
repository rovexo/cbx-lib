<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use ConfigboxLegalTextVersions;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * The tools the model gets for the screen in front of the administrator, as Messages API tool definitions: explain
 * it (point_at), fill it in (propose_values), read the store's own website (read_store_website), draft a legal text
 * (read_legal_basis, draft_text), and the two that move the browser (scroll_screen, refresh_screen).
 *
 * CUSTOMIZING. A store adds tools of its own, takes one away or rewords one with the event
 * `onConfigboxAssistantScreenTools (array &$tools)`; ScreenToolRunner runs a store's tool through
 * `onConfigboxAssistantScreenTool`. The event fires every time the tools are asked for.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenToolDefinitions`.
 *
 * @see docs/customization/com_configbox_back_office_assistant.md
 */
class ScreenToolDefinitions
{
    /** The event a store changes the tools with */
    public const EVENT = 'onConfigboxAssistantScreenTools';

    public function __construct(protected ScreenAvailability $availability)
    {
    }

    /**
     * The tools that move the browser without changing anything, in the back office and in the builder alike.
     *
     * @return list<array<string, mixed>> Messages API tool definitions
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getMovingToolDefinitions')]
    public function getMoving(): array
    {
        return [
            [
                'name' => 'scroll_screen',
                'description' => 'Scroll the administrator\'s page, as they would: to the top, to the bottom, or up or down by most of a window. In the back office also to one part of the screen or one field of the form, without the outline of point_at.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'to' => ['type' => 'string', 'enum' => ['top', 'bottom', 'up', 'down', 'part', 'field']],
                        'part' => ['type' => 'string', 'description' => 'With "part": a part id of the screen, like "p2".'],
                        'field' => ['type' => 'string', 'description' => 'With "field": a field name of the screen.'],
                    ],
                    'required' => ['to'],
                ],
            ],
            [
                'name' => 'refresh_screen',
                'description' => 'Draw what the administrator is looking at again, so that it shows what is stored now: the screen in the back office with the product tree beside it, or the shop page in the builder. Use it after changing a record they have open, or a list they are looking at. A form with unsaved changes is left alone, and the answer says so.',
                'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
        ];
    }

    /**
     * The tools of this turn: in the builder on the storefront only the two that move the browser (and no event),
     * in the back office all of them, as a store's observers left them.
     *
     * @param bool $evenInBuilder A connected app gets one list for both places (ConfigboxAssistantAppTools)
     * @return array<array-key, mixed> Messages API tool definitions. What an observer made of the list that is no
     *                                 list any more is not taken: the tools are then the component's
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getToolDefinitions')]
    public function get(bool $evenInBuilder = false): array
    {
        if (!$this->availability->isOn() && !$evenInBuilder) {
            return $this->getMoving();
        }

        $texts = $this->getLegalTextKeys();

        $tools = [
            [
                'name' => 'point_at',
                'description' => 'Outline one part of the screen in front of the admin, labelled "Shown by the assistant", and scroll it into view. Use the part ids of the screen description. It changes nothing.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'part' => ['type' => 'string', 'description' => 'A part id of the screen, like "p2".'],
                        'why' => ['type' => 'string', 'description' => 'One short sentence for the activity line.'],
                    ],
                    'required' => ['part'],
                ],
            ],
            [
                'name' => 'propose_values',
                'description' => 'Put values into fields of the screen in front of the admin, as proposals: each shows on the form with the old value and its source, and the admin accepts or undoes it. Nothing is saved - the admin saves the form. Only for fields of the screen description.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'values' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'field' => ['type' => 'string', 'description' => 'The field name, from the screen description.'],
                                    'value' => ['type' => 'string', 'description' => 'The new value; for a field with choices, a choice value.'],
                                    'source' => ['type' => 'string', 'description' => 'Where it comes from, short: "fjordholm.example/impressum", "your order of 12 May".'],
                                ],
                                'required' => ['field', 'value'],
                            ],
                        ],
                    ],
                    'required' => ['values'],
                ],
            ],
            [
                'name' => 'read_store_website',
                'description' => 'Read one page of the store\'s own website as text (the website of Store information, else this site). Only that site.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => 'A path on the site ("/impressum", "/contact") or a full address on it. Empty for the home page.'],
                    ],
                ],
            ],
            [
                'name' => 'read_legal_basis',
                'description' => 'Everything the store has entered that a legal text is built from: its legal name, address, contact, website, VAT ID and tax number, managing director, company register, country, where it delivers, the languages, the payment and shipping methods its checkout offers, its AI chat and the consent settings, plus the template of the text with its usual sections. Call it before draft_text.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'text' => ['type' => 'string', 'enum' => $texts, 'description' => 'Which text.'],
                    ],
                    'required' => ['text'],
                ],
            ],
            [
                'name' => 'draft_text',
                'description' => 'Hand the admin a draft of a legal text: they see it as a card with its sources and gaps, can preview it, and insert it into the legal text editor, where they read it and save it. Nothing is saved by this.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'text' => ['type' => 'string', 'enum' => $texts],
                        'language' => ['type' => 'string', 'description' => 'The language tag of the draft, like "en-GB" - one of the store\'s languages.'],
                        'sections' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'heading' => ['type' => 'string'],
                                    'body' => ['type' => 'string', 'description' => 'Markdown. A gap is written [[what is missing - please add]].'],
                                    'sources' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The store data the section is built from, in the admin\'s words.'],
                                ],
                                'required' => ['heading', 'body'],
                            ],
                        ],
                        'gaps' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'label' => ['type' => 'string', 'description' => 'What is missing: "Data protection contact".'],
                                    'why' => ['type' => 'string', 'description' => 'Short: "not entered", "not known to CBX".'],
                                ],
                                'required' => ['label'],
                            ],
                        ],
                    ],
                    'required' => ['text', 'language', 'sections'],
                ],
            ],
        ];

        $tools = \array_merge($this->getMoving(), $tools);
        $left = $this->askStore($tools);

        return \is_array($left) ? $left : $tools;
    }

    /**
     * Fires the event a store changes the tools with.
     *
     * @param list<array<string, mixed>> $tools The component's tools
     * @return mixed What the observers left of them
     */
    protected function askStore(array $tools): mixed
    {
        KenedoObserver::triggerEvent(self::EVENT, [&$tools]);

        return $tools;
    }

    /**
     * @return bool Whether the tool is one of the screen's (or a store's, through the event). An entry of the list
     *              that is no tool definition (no list, no name) is passed over
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::isOwnTool')]
    public function has(string $name): bool
    {
        foreach ($this->get() as $tool) {
            if (\is_array($tool) && ($tool['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the live line says while a tool of the screen runs.
     *
     * @param array<array-key, mixed> $input The tool call's input (not looked at so far)
     * @return string '' for a tool that is none of the component's
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::describeNow')]
    public function describeNow(string $name, array $input): string
    {
        return match ($name) {
            'point_at' => 'Pointing at a part of your screen',
            'propose_values' => 'Proposing values on the form',
            'read_store_website' => 'Reading your website',
            'read_legal_basis' => 'Reading what your store has entered',
            'draft_text' => 'Writing the draft',
            'scroll_screen' => 'Scrolling your page',
            'refresh_screen' => 'Drawing your screen again',
            default => '',
        };
    }

    /**
     * The legal texts a draft can be for (terms, privacy ...): asked from the legal texts' class from before the
     * namespaces.
     *
     * @return list<string>
     */
    protected function getLegalTextKeys(): array
    {
        return \array_keys(ConfigboxLegalTextVersions::TEXTS);
    }
}
