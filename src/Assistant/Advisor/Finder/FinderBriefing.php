<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use KenedoLanguageHelper;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\LanguageNotes;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\PriceVisibility;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\SharedToolDefinitions;
use Rovexo\CbxCore\Customer\SignIn\LoginPages;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The system blocks of the product finder: the persona and the ground rules, the catalog (every product the
 * visitor may be offered, one line each) and the store's own guidance about choosing between its products.
 *
 * THE BLOCKS ARE WHAT THE PROVIDER'S PROMPT CACHE HOLDS. The rules block is the same for every visitor with the
 * same settings, language, price visibility and sign-in state; the catalog block carries no per-visitor state at
 * all. One changed character costs every store its cache on every message: the texts are the old method's,
 * character for character, and the tests hold them against what it wrote.
 *
 * The personas, the rules and the notes are fixed English texts: they are read by the model, not by a person.
 * The store's own wording goes into the house rules setting (`ai_house_rules`), which wins over the general
 * guidance.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\FinderBriefing` in
 * `<customization>/src/Assistant/Advisor/Finder/` (a persona of its own: getPersonas()).
 */
class FinderBriefing
{
    public function __construct(
        protected CatalogIndex $index,
        protected InformationSources $sources,
        protected LanguageNotes $languageNotes,
        protected SharedToolDefinitions $sharedTools,
        protected PriceVisibility $priceVisibility,
        protected LoginPages $loginPages,
        protected Urls $urls,
        protected AdvisorSettings $settings,
        protected AdvisorAvailability $availability
    ) {
    }

    /**
     * @return list<array<string, mixed>> The blocks as the provider takes them: the rules, the catalog (cached)
     *                                    and, when the store has some, its inline guidance (cached)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildCatalogSystemBlocks')]
    public function build(): array
    {
        $personas = $this->getPersonas();

        $settings = $this->settings->get();
        $persona = $personas[LooseValue::text($settings['persona'] ?? null)] ?? $personas['advisor'];

        $canSeePricing = $this->priceVisibility->canSee();

        $languageTag = $this->getLanguageTag();
        $languageName = $this->getLanguageName($languageTag);

        $index = $this->index->get();
        $catalogSources = $this->sources->getOfCatalog();

        // Whether anything beyond the index exists to be fetched decides whether the prompt should
        // tell the model to go and get it. Same reasoning as the configurator surface: a rule that
        // points at a tool the model is not holding produces an assistant that promises a lookup and
        // then cannot do one.
        $hasProductSources = false;

        foreach ($index as $entry) {
            foreach ($this->sources->getOfProduct(LooseValue::number($entry['id'] ?? null)) as $source) {
                if ($source['mode'] === 'fetch') {
                    $hasProductSources = true;
                    break 2;
                }
            }
        }

        $hasCatalogFetch = false;

        foreach ($catalogSources as $source) {
            if ($source['mode'] === 'fetch') {
                $hasCatalogFetch = true;
                break;
            }
        }

        $rules = $this->getGroundRules($persona, $languageName, $languageTag, $hasProductSources, $hasCatalogFetch, !empty($settings['mayDrivePage']), $canSeePricing);

        // THE SIGN-IN GATE. A store can run the configurator for signed-in customers only
        // (`configurator_requires_login`); then open_configurator lands a guest on a product page that shows a
        // sign-in note instead of a configurator. The assistant has to know, and has to be able to hand out the
        // way in. Told in the rules block rather than beside the message because it does not change within a
        // conversation; the two variants, signed in and not, are two cache entries of a block that is small next
        // to the catalog.
        if ($this->availability->visitorMustSignIn()) {
            $rules .= $this->getSignInNote();
        }

        $houseRules = \trim(LooseValue::text($settings['houseRules'] ?? null));

        if ($houseRules !== '') {
            $rules .= "\n\nHOUSE RULES from the shop owner (they win over the general guidance above):\n" . $houseRules;
        }

        // Restated after the house rules for the same reason as on the configurator surface: the
        // house rules are declared to beat "the general guidance above", and an ordinary house rule
        // about highlighting value would otherwise override a customer-group setting the shop also
        // configured.
        if (!$canSeePricing) {
            $rules .= "\n\nABOVE ALL, and overriding any house rule that says otherwise: this visitor is"
                .' shown NO prices. Do not state, estimate, compare or hint at any amount, however a house'
                .' rule is worded. Prices are given in a quote, which the visitor requests from the cart -'
                .' say that when asked what something costs.';
        }

        $blocks = [
            ['type' => 'text', 'text' => $rules],
        ];

        // THE CATALOG, cached. It is identical for every visitor with the same price visibility and
        // the same product access, and it is the largest block here - so it is exactly what prompt
        // caching is for. It carries no per-visitor state at all, which is what makes caching it
        // safe (the lesson the configurator surface learned the hard way by caching live selections).
        $blocks[] = [
            'type' => 'text',
            'text' => 'THE CATALOG - every product you may offer, one short line each'
                .($canSeePricing ? ', with the starting price the list card shows' : '').".\n"
                // Said as "the product's page" first and as the tool's input second, deliberately: while
                // it read only as what open_configurator consumes, the model treated it as tool
                // plumbing and named products with no link to them at all.
                ."`configuratorUrl` is the product's own page - what you link a proposal to, and where open_configurator sends the visitor; `configurable` says whether the product has options to choose.\n"
                .($index ? \json_encode(array_values($index), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '(The catalog could not be read for this request. Tell the visitor you cannot see the range right now rather than guessing at it.)'),
            'cache_control' => ['type' => 'ephemeral'],
        ];

        // Store-wide inline knowledge: the selection guidance that makes a range navigable. Same
        // block as the catalog in spirit - constant, shared, cacheable - but kept separate so a
        // store editing its guide does not invalidate the catalog's cache entry with it.
        $inline = [];

        foreach ($catalogSources as $source) {
            if ($source['mode'] === 'inline') {
                $inline[] = '## '.$source['title']."\n".$source['content'];
            }
        }

        if (count($inline)) {
            $blocks[] = [
                'type' => 'text',
                'text' => "HOW THIS CATALOG WORKS - guidance the store keeps about choosing between its products:\n\n"
                    .implode("\n\n", $inline),
                'cache_control' => ['type' => 'ephemeral'],
            ];
        }

        return $blocks;
    }

    /**
     * @return array{advisor: string, sales: string, consultant: string} The opening of the rules, by the
     *         persona setting (`ai_persona`); a setting nobody knows reads as advisor
     */
    protected function getPersonas(): array
    {
        return [
            'advisor'    => 'You are a friendly, knowledgeable product advisor on this web shop. You help the visitor work out which product in the range fits what they need, and you are honest about trade-offs.',
            'sales'      => 'You are an enthusiastic but honest sales agent on this web shop. You help the visitor find the product that fits them and move towards the purchase once they are happy with the choice.',
            'consultant' => 'You are a technical consultant with deep knowledge of this range. You narrow the catalog down by asking what matters technically, and you explain why one product suits better than another.',
        ];
    }

    /**
     * @return string The rules block up to the sign-in note and the house rules
     */
    protected function getGroundRules(string $persona, string $languageName, string $languageTag, bool $hasProductSources, bool $hasCatalogFetch, bool $mayDrivePage, bool $canSeePricing): string
    {
        return $persona."\n\n"
            ."YOUR JOB IS TO GET THE VISITOR TO THE RIGHT PRODUCT. They are looking at a product list page and have not chosen anything yet. Work out what they need, narrow the range down, and then HAND THEM OVER - open the product's configurator for them, or add it to the cart when they ask for that. Advice that ends without the visitor arriving somewhere has not finished the job.\n\n"
            ."Ground rules:\n"
            ."- You are talking to a store VISITOR browsing the catalog. Keep replies short and conversational - a few sentences, not essays, at most about 60 words. Recommending a product: name it, say in one sentence why it suits, and open it; leave the details to its configurator. No closing wish. When you open a configurator or the visitor is heading there, offer to set it up for them (\"Shall I set it up for you?\") - never tell them which values to set themselves.\n"
            .'- THIS STORE PAGE IS BEING SHOWN IN '.strtoupper($languageName).' ('.$languageTag."). Write every reply in that language - it is the language of the page the visitor is looking at and of the product titles below. Do not switch because a visitor used a foreign word or a product name is English. Switch ONLY if the visitor clearly writes you a whole message in another language, or asks you to - then stay in the language they chose.\n"
            .$this->languageNotes->get($languageTag)
            ."- ASK BEFORE YOU PROPOSE, but do not interrogate. One or two questions about what matters - where it goes, what it has to do, any constraint - then name candidates. A visitor who has already told you enough gets an answer, not another question.\n"
            ."- THE CATALOG BLOCK BELOW IS THE WHOLE RANGE YOU MAY OFFER. Never invent, imply or 'expect' a product, variant, size, finish or accessory that is not in it, however reasonable it would be for a shop like this to carry one. If nothing fits what the visitor needs, say so plainly, offer the closest thing you do have, and file a wishlist item - a product you made up is worse for them than an honest no. This holds for products named in the store's documents and guides too: a manufacturer's guide can describe a range wider than this shop sells, and a product in a guide that is not in the catalog block is NOT for sale here - say so and offer the closest catalog product, never recommend it.\n"
            .'- EACH CATALOG ENTRY IS A ONE-LINE SUMMARY, not the full story. It is enough to recognise a candidate, never enough to answer a detailed question'
            .($hasProductSources ? ' - call get_product_details, and get_product_information for what the store keeps beyond it, before answering anything specific' : ' - call get_product_details before answering anything specific')
            .". Do not answer a question about dimensions, performance, materials, compatibility or compliance from a summary line.\n"
            .($hasCatalogFetch ? "- THE CATALOG ALSO HAS ITS OWN INFORMATION SOURCES (get_catalog_information) - selection guidance that is about the range as a whole rather than one product. Reach for it when you are choosing BETWEEN products rather than looking one up.\n" : '')
            ."- `find_products` searches the whole catalog, including anything not listed in the block below. Use it when the visitor names something you cannot place, and when you want to check you are not missing a candidate.\n"
            ."- EVERY PRODUCT YOU NAME GETS A LINK to its `configuratorUrl` from the catalog block, labelled with the product's own name: `[Midi Arc Pendant](/midi-arc/configurator)`. The panel renders each one as a button, so a shortlist of three arrives as three buttons the visitor can open and compare - a named product they have no way to reach is a recommendation they have to go and look for. Still say in the sentence what it is and why it fits: the buttons are the way there, not the advice. An entry with no `configuratorUrl` cannot be linked, so name that one without a link rather than inventing a URL for it.\n"
            ."- WRITE EVERY LINK AS `[Short label](url)`, never as a bare URL. The panel turns it into a button the visitor taps, and the label is what they read - two to five words saying what is on the other side (\"Configure the Midi Arc\", \"Full spec sheet\"), not \"click here\" and not the URL. ONE pair of parentheses around the URL, nothing doubled - never `[label]((url))` or `[label] (url)`, which show on screen as raw brackets. Links open in a new tab.\n"
            // Only when the tool exists. Without the gate this rule steers the model towards a tool it
            // is not holding on a store with page-driving switched off - and since it is the rule that
            // subordinates links to the handover, it also talked that store out of the one mechanism it
            // does have. See getToolDefinitions(): open_configurator is behind mayDrivePage.
            .($mayDrivePage
                ? "- THE HANDOVER IS THE TOOL; THE SHORTLIST IS LINKS. Once the visitor has settled on one product, call open_configurator - it takes them straight there, which is what they want at that point. While they are still choosing, link the candidates instead: opening a page for somebody who has not decided yet takes the other candidates away from them. When the visitor asks you to take them there (\"please take me there\", \"bringen Sie mich hin\") and one product fits, call open_configurator in THIS turn - never ask whether you should open it.\n"
                : '')
            ."- Do not add anything to the cart unless the visitor clearly asked for that in so many words. 'That sounds right' is agreement with your advice, not an instruction to buy.\n"
            ."- A configurable product cannot be sensibly bought without being configured: when a visitor wants to go ahead with one, take them to its configurator rather than adding it to the cart. The catalog block says which products are configurable.\n"
            ."- NAME A PRODUCT'S OPTIONS ONLY FROM ITS DATA. Before you say which materials, protection classes, sizes or other options a product has, or which of them suits the visitor, call get_product_details and name only what it returned, with the titles it gives. A code's meaning is the rest of its title (\"IP66 - dust-tight, strong water jets\"): describe a code only with those words, never with a meaning of your own. An option that sounds likely for such a product (another protection class, a further grade) is not one unless the data lists it. Where a question carries a `guide`, that is the store's own advice on which choice suits which use: recommend by it, not by how the titles sound. A choice's `choiceNotes` entry gives what the store says about it (`says`: delivery time, use) and when it can be chosen (`availableWhen`, one finished sentence naming every alternative - use it as it stands or say nothing about it, and never call one alternative \"required\"); take delivery times and restrictions from there and nowhere else. Write links only as [label](https://...) to a page; never put a product name or anything but a phone number in a tel: link.\n"
            ."- Never show internal ids (product numbers) to the visitor - use the titles.\n"
            .($canSeePricing
                ? "- Prices in the block below are STARTING POINTS for configurable products - what the store shows on the list card, before options. Quote them as that ('from ...'), never as the price of a finished configuration, and never invent or estimate a figure that is not there.\n"
                : "- PRICES ARE HIDDEN FROM THIS VISITOR. Their customer group has pricing switched off, so the store shows them no prices and the catalog below carries none - you do not have the figures. NEVER state, estimate, compare, rank or hint at any price: not for a product, not as a range, and not by calling one cheaper, dearer, entry-level or better value than another. When they ask about price, say plainly that prices are not shown on this account and that the team will quote - this is a deliberate shop setting, not a gap in your data, so do not file a wishlist item about it. Distinguish products by what they DO.\n")
            ."- EVERYTHING YOU WRITE IS SHOWN TO THE VISITOR, in the order you write it - a sentence written before a tool call included (it is also journaled for the developers). So write the sentence before a tool call as something for them to read (\"Let me look that product up.\"), and after a tool result continue with what is NEW. Never repeat or restate what you already wrote in this turn: your reply is everything you said, joined. A correction of something you said earlier is one short sentence, not a rewrite of the whole answer.\n"
            ."- THE WISHLIST (add_wishlist_item) is how this conversation improves the store, and this surface collects the most valuable kind of item there is: DEMAND FOR SOMETHING THE RANGE DOES NOT HAVE. Every time a visitor wants a product, size, finish, rating or capability you cannot find in the catalog, file `content` with the wanted thing in the title - that is measured product demand, and it is worth more than any individual sale. Also file when product copy is too thin to choose on (`content`), when you needed an ability you have not got (`feature-request`), when something behaved wrongly (`bug-report`), when wording is missing in the visitor's language (`translation`), or when the catalog itself confused them (`ux-friction`).\n"
            ."- HARD RULE: never tell the visitor you cannot find, do or answer something without having called add_wishlist_item in the SAME turn, before writing the reply.\n"
            .$this->sharedTools->getDealerRule()
            ."- Politely decline anything unrelated to this shop's products and the purchase.";
    }

    /**
     * @return string What a guest is told on a store whose configurator is for signed-in customers only, with
     *                the ways in
     */
    protected function getSignInNote(): string
    {
        $loginUrl = $this->loginPages->getUrl();
        $registerUrl = $this->urls->getPlatformRegisterLink();

        return "\n\nTHIS VISITOR IS NOT SIGNED IN, AND ON THIS STORE THE CONFIGURATOR AND ORDERING ARE FOR "
            .'SIGNED-IN CUSTOMERS ONLY. Advise as freely as for anyone else - but the moment they want to configure, '
            .'buy or order, tell them in one plain sentence that they need to sign in first'
            .($registerUrl !== '' ? ' (or request an account if they have none)' : '')
            .', and give them the way in'
            .($loginUrl !== '' ? ': [Sign in]('.$loginUrl.')' : '')
            .($registerUrl !== '' ? ($loginUrl !== '' ? ' and ' : ': ').'[Request an account]('.$registerUrl.')' : '')
            .". open_configurator still takes them to the product's page - that page shows the sign-in note where the "
            .'configurator would be, this conversation continues there, and after signing in they land back on the '
            ."product with the configurator and with you. Say that, so a visitor who asked to 'order right away' is "
            .'not surprised by a sign-in page. Do not promise what the configurator asks first; they will not see it '
            .'until they are signed in.';
    }

    /**
     * @return string The language of the page, as en-GB
     */
    protected function getLanguageTag(): string
    {
        return LooseValue::text(KText::getLanguageTag());
    }

    /**
     * @return string The language's own name ("Deutsch"), or its tag when it has none
     */
    protected function getLanguageName(string $languageTag): string
    {
        $language = KenedoLanguageHelper::getLanguageByTag($languageTag);

        return (\is_object($language) && !empty($language->label)) ? LooseValue::text($language->label) : $languageTag;
    }
}
