<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use KText;
use stdClass;

/**
 * The tools every surface holds: suggest_replies (buttons under the reply) and add_wishlist_item (a note for
 * the store's team).
 */
class TeamTools
{
    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function suggestReplies(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $offered = [];

        if (isset($input['replies']) && \is_array($input['replies'])) {
            foreach ($input['replies'] as $reply) {
                $label = \trim(Loose::text($reply));
                // Capped in length as well as in number: these become buttons in a 360px
                // panel, and a sentence-long label wraps into something nobody reads.
                if ($label !== '' && \mb_strlen($label) <= 40) {
                    $offered[] = $label;
                }
            }
        }

        $offered = \array_slice(\array_values(\array_unique($offered)), 0, 3);

        if (\count($offered) < 2) {
            return ['ok' => false, 'error' => 'Offer 2 or 3 short answers (40 characters or less each), or none at all.'];
        }

        // THE BUTTONS SPEAK THE PAGE'S LANGUAGE. Seen in a German conversation: English labels under a
        // German answer. Labels are too short to tell their language reliably ("IP66", "Ja", "1000 mm"),
        // so the model names it and a label set in another language than the page's is refused - the
        // model offers them again or not at all. The price: a visitor who switched the conversation to
        // another language gets no buttons. Losing a shortcut is better than a wrong-language one.
        $languageTag = Loose::text(KText::getLanguageTag());
        $pageLanguage = \strtolower(\substr($languageTag, 0, 2));
        $labelLanguage = \strtolower(\substr(\trim(isset($input['language']) ? Loose::text($input['language']) : ''), 0, 2));

        if ($labelLanguage !== $pageLanguage) {
            return ['ok' => false, 'error' => 'The page is in ' . $languageTag . ': offer the answers in that language (and say so in `language`), or offer none.'];
        }

        // LAST call wins rather than accumulating: if the model reconsiders mid-turn, the
        // visitor must be offered the answers to the question it actually ended up asking.
        Collector::need($turn)->quickReplies = $offered;

        // THIS NOTE HAS TO AGREE WITH HOW THE REPLY IS ASSEMBLED: the reply is everything spoken in the
        // turn. The loop ends after a buttons-only round whose text asks the question; this note covers
        // the rounds that do go on (the question not written yet, or other tools in the same round).
        return ['ok' => true, 'note' => 'The visitor will see these as buttons under what you have written in this turn - and they DO see everything you have written, in order. If the question the buttons answer is already in that text, you are done: end the turn without writing anything more. If you have not written the question yet, write ONLY the question now. Never restate what you already wrote.'];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function addWishlistItem(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $knownCategories = ['content', 'feature-request', 'bug-report', 'translation', 'ux-friction', 'other'];
        $category = isset($input['category']) ? \trim(Loose::text($input['category'])) : '';
        $title = isset($input['title']) ? \trim(Loose::text($input['title'])) : '';
        $details = isset($input['details']) ? \trim(Loose::text($input['details'])) : '';
        $visitorRequest = isset($input['visitor_request']) ? \trim(Loose::text($input['visitor_request'])) : '';

        // Kept structured - the journal UI, the diagnostic log and the analysis all want
        // the parts apart, and a concatenated string cannot be split reliably later.
        if ($title !== '') {
            Collector::add(Collector::need($turn), 'wishes', [
                'category' => \in_array($category, $knownCategories, true) ? $category : 'other',
                'title' => $title,
                'details' => $details,
                'visitorRequest' => $visitorRequest,
            ]);
        }

        return ['noted' => true];
    }
}
