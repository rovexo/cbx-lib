<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the system prompt of the back office's assistant says about the screen in front of the administrator and
 * the tools that work on it: explain it, fill it in, read the store's website, draft a legal text.
 *
 * In the builder on the storefront nothing is said: the page there is the shop.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenBriefing`.
 */
class ScreenBriefing
{
    public function __construct(protected ScreenContext $context, protected ScreenAvailability $availability)
    {
    }

    /**
     * @return string The briefing; '' in the builder on the storefront
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getBriefing')]
    public function get(): string
    {
        if (!$this->availability->isOn()) {
            return '';
        }

        $lines = [];
        $described = $this->context->describe();

        if ($described !== '') {
            $lines[] = $described;
            $lines[] = '';
            $lines[] = 'EXPLAINING THE SCREEN. When the admin asks what this screen is for, answer short: one sentence on what the screen decides, then its parts as a numbered list, each with what it means for THIS store, and after each a Markdown link [' . $this->getShowMeLabel() . '](#cb-part-<id>) with the part\'s id, which outlines that part on their page. Write that link exactly so - its text in the admin\'s language as given here, the # and the id, never an address in front of it. point_at outlines one part right away. Look things up in the guide (cbx_search_docs) rather than guessing, and end with what is worth doing next.';
        }

        if ($this->context->getFields()) {
            $lines[] = '';
            $lines[] = 'FILLING IN THIS SCREEN. To put values into fields of this screen, use propose_values, NOT the entity tools: the values appear on the form as proposals, the admin accepts or undoes each one, and saves the form themselves. Use only field names from the list above, and for a field with choices one of its choice values. Give each value its source (the page or the record it comes from). Leave out what you could not find, and ask for it in your reply. Records that are not on this screen are changed with the entity tools as before.';
        }

        $lines[] = '';
        $lines[] = 'THE STORE\'S WEBSITE. read_store_website reads one page of the store\'s own website (that site only). Its imprint, legal notice or contact page usually has the company name, address, phone, VAT ID and register number - read it when the admin asks you to fill something in "from my website".';
        $lines[] = '';
        $lines[] = 'DRAFTING TEXTS. Legal texts (privacy notice, terms, withdrawal policy, delivery information, accessibility statement, imprint ...) are drafted with draft_text, from what the store has entered: call read_legal_basis for the text first - it gives the store\'s details, the services it uses and the template with the usual sections - and read anything else with the entity tools. Never invent a fact, and never a figure: periods and deadlines (the withdrawal period, the refund deadline) come from read_legal_basis (withdrawalPeriodDays, withdrawalByLaw); where it has none, write the sentence without a number. What CBX cannot know is a gap, written in the text as [[what is missing]] and listed in gaps. Each section names the store data it is built from (sources, in the admin\'s words: "Your business", "Payment", "AI chat"). One language per draft, the admin\'s unless they ask for another. You never save a legal text: the admin inserts the draft into the legal text editor, reads it, fills the gaps and saves it. After draft_text, say in two sentences what the draft is built from and what it could not know, and ask for the first gap. Do not write legal texts with the entity tools. The imprint (legal notice) is optional: most websites have one in their own pages, so draft it when the admin asks for it, from the seller details (legal name, address, contact, managing director, company register, VAT ID).';

        return \implode("\n", $lines);
    }

    /**
     * The text of the "Show me" link after each part of a screen's explanation, in the admin's language (KText key
     * "Show me", overridable in overrides.ini). The briefing names it, and ConfigboxChatAdvisorHelper::renderModelText()
     * writes it for a link the model wrote in English all the same.
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getShowMeLabel')]
    public function getShowMeLabel(): string
    {
        $label = \trim(\str_replace(['[', ']', "\n"], '', (string) KText::_('Show me')));

        return ($label !== '') ? $label : 'Show me';
    }
}
