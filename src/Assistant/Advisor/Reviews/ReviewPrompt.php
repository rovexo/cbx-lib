<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a review is asked with: the instructions and the tool the model answers with. Both go to the model as they
 * are written here, byte for byte.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ReviewPrompt`.
 */
class ReviewPrompt
{
    public function __construct(protected ReviewNeighbours $neighbours)
    {
    }

    /**
     * The categories a review sorts its findings into: the stakeholders of the recommendation backlog, in their
     * display order. One vocabulary for both, so a finding and the recommendation it feeds are filed under the
     * same name.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getLessonCategories')]
    public function getCategories(): array
    {
        return $this->neighbours->getStakeholders();
    }

    #[LegacyName('ConfigboxChatAdvisorHelper::buildAnalysisSystemPrompt')]
    public function getInstructions(): string
    {
        return 'You review one finished conversation between an AI product advisor and a store visitor '
            . 'in a web shop with a product configurator. The advisor answers from a product digest and acts through tools '
            . '(set_selection, explain_question, get_configuration, add_to_cart). Your review is read by the '
            . "shop's team on the conversation's page, and feeds the backlog of recommendations the team works from."
            . "\n\nRead the whole conversation - transcript, tool trace, refusals, errors, wishlist items - and "
            . "record your review by calling the record_review tool exactly once. Write nothing besides that call.\n\n"
            . "SUMMARY: two sentences. What the visitor wanted, and whether they got it.\n\n"
            . 'FINDINGS: each is one thing somebody on the team can act on, filed under the one category '
            . "whose people can act on it:\n"
            . '- catalog: product information the visitor asked for and the catalog did not have or had unclear '
            . "(for content managers - plain language, no tool or API names)\n"
            . "- product-owner: something legitimate the visitor wanted that the shop does not offer or could not fulfil\n"
            . "- developers: a likely defect - an error, a refusal that should not have happened, a selection that did not stick\n"
            . "- vendor: an ability the assistant, its tools or the API lack\n"
            . "- team: the visitor was clearly unhappy - one finding per distinct cause\n\n"
            . 'Cover every WISHLIST ITEM (judge it: is the gap real, where does it belong) and every gap the '
            . 'runtime tagging missed - anywhere the advisor could not do or answer something the visitor asked '
            . "for, or ignored part of a message. Where a fix is evident, say in the detail what it would be.\n\n"
            . 'Per finding: `headline` is one short line a person scanning a list understands on its own. `detail` is '
            . "one or two sentences: what happened and what would help. `quote` is THE VISITOR'S OWN WORDS that the "
            . 'finding rests on, verbatim from the transcript - leave it out when the finding rests on no visitor '
            . "wording; never put your paraphrase or the advisor's words there.\n\n"
            . 'A conversation that went fine has NO findings - an empty list is the right answer, and inventing '
            . "findings buries the real ones of other conversations. Do not file praise.\n\n"
            . "SATISFACTION: judge it from the VISITOR'S TONE AND WORDING ONLY (word choice, punctuation, emphasis, "
            . 'repetition, thanks, complaints, resignation) - not from whether the configuration '
            . "succeeded. Use 'no-indication' whenever the messages are short, purely instructional or "
            . 'otherwise carry no tonal signal - that is the HONEST answer for most task-shaped '
            . "conversations, and inventing a mood would poison the data. Use 'neutral' only for a "
            . 'conversation that does carry tone and it is even-tempered. `satisfaction_note` is one sentence of evidence.';
    }

    /**
     * The tool the analysis answers with - the review's shape as a schema.
     *
     * @return array<string, mixed>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getAnalysisToolDefinition')]
    public function getToolDefinition(): array
    {
        return [
            'name' => 'record_review',
            'description' => 'Records the review of the conversation. Call it exactly once.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'summary' => [
                        'type' => 'string',
                        'description' => 'Two sentences: what the visitor wanted, and whether they got it.',
                    ],
                    'satisfaction' => [
                        'type' => 'string',
                        'enum' => ['positive', 'negative', 'mixed', 'neutral', 'no-indication'],
                    ],
                    'satisfaction_note' => [
                        'type' => 'string',
                        'description' => 'One sentence of evidence for the satisfaction verdict.',
                    ],
                    'findings' => [
                        'type' => 'array',
                        'description' => 'What the team can act on. Empty when the conversation went fine.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'category' => ['type' => 'string', 'enum' => $this->getCategories()],
                                'headline' => ['type' => 'string', 'description' => 'One short line.'],
                                'detail' => ['type' => 'string', 'description' => 'One or two sentences.'],
                                'quote' => ['type' => 'string', 'description' => "The visitor's own words the finding rests on, verbatim. Omit when there are none."],
                            ],
                            'required' => ['category', 'headline', 'detail'],
                        ],
                    ],
                ],
                'required' => ['summary', 'satisfaction', 'findings'],
            ],
        ];
    }
}
