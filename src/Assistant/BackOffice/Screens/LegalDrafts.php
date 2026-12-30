<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use ConfigboxLegalTextVersions;
use KenedoLanguageHelper;
use KenedoTimeHelper;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ModelTextRenderer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\StoreIdentity;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * draft_text: hands the administrator a draft of a legal text the model wrote from what the store has entered. They
 * see it as a card with its sources and its gaps, preview it and insert it into the legal text editor, where they
 * read it, fill the gaps and save it. The assistant never saves a legal text.
 *
 * A gap - what CBX cannot know - is written [[what is missing]] in the Markdown and shows marked in the draft.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\LegalDrafts`.
 */
class LegalDrafts
{
    public function __construct(protected StoreRecords $storeRecords, protected StoreIdentity $storeIdentity, protected ModelTextRenderer $modelTextRenderer)
    {
    }

    /**
     * Markdown of the model with its gaps marked: [[…]] becomes <mark class="cb-legal-gap">.
     *
     * @return string Safe HTML
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::renderDraftText')]
    public function render(string $markdown): string
    {
        return (string) \preg_replace('/\[\[([^\[\]]{1,200})\]\]/u', '<mark class="cb-legal-gap">[$1]</mark>', $this->renderModelText($markdown));
    }

    /**
     * @param array<array-key, mixed> $input text, language, sections (heading, body, sources), gaps (label, why)
     * @return array{text: string, isError: bool, event: array<string, mixed>|null}
     */
    public function draft(array $input): array
    {
        $key = isset($input['text']) ? LooseInput::text($input['text']) : '';
        $labels = $this->getTextLabels();

        if (!isset($labels[$key])) {
            return ToolOutcomes::refuse('There is no legal text "' . $key . '".');
        }

        $language = isset($input['language']) ? LooseInput::text($input['language']) : '';
        $active = $this->getActiveLanguages();

        if (!isset($active[$language])) {
            return ToolOutcomes::refuse('"' . $language . '" is not a language of this store. Its languages: ' . \implode(', ', \array_keys($active)) . '.');
        }

        $sections = [];
        $sources = [];

        foreach (LooseInput::items($input['sections'] ?? []) as $section) {
            if (!\is_array($section) || !isset($section['body'])) {
                continue;
            }

            $sectionSources = [];
            foreach (LooseInput::items($section['sources'] ?? []) as $source) {
                $source = \trim(\substr(LooseInput::text($source), 0, 40));
                if ($source !== '') {
                    $sectionSources[] = $source;
                    $sources[$source] = true;
                }
            }

            $sections[] = [
                'heading' => \trim(\substr(isset($section['heading']) ? LooseInput::text($section['heading']) : '', 0, 200)),
                'html' => $this->render(\substr(LooseInput::text($section['body']), 0, 20000)),
                'sources' => $sectionSources,
            ];
        }

        if (!$sections) {
            return ToolOutcomes::refuse('A draft needs at least one section.');
        }

        $gaps = [];
        foreach (LooseInput::items($input['gaps'] ?? []) as $gap) {
            if (\is_array($gap) && !empty($gap['label'])) {
                $gaps[] = ['label' => \substr(LooseInput::text($gap['label']), 0, 120), 'why' => \substr(isset($gap['why']) ? LooseInput::text($gap['why']) : '', 0, 120)];
            }
        }

        $html = '';
        foreach ($sections as $section) {
            $html .= ($section['heading'] !== '' ? '<h3>' . \hsc($section['heading']) . '</h3>' : '') . $section['html'];
        }

        $draft = [
            'label' => 'Wrote a draft: ' . $labels[$key],
            'text' => $key,
            'title' => $labels[$key],
            'language' => $language,
            'languageLabel' => $this->getLanguageLabel($active[$language]),
            'storeName' => $this->storeIdentity->getLegalName($this->storeRecords->get()),
            'date' => (string) KenedoTimeHelper::getFormattedOnly('now', 'date'),
            'sections' => $sections,
            'sources' => \array_keys($sources),
            'gaps' => $gaps,
            'html' => $html,
        ];

        return [
            'text' => 'The draft is shown to the admin as a card: what it is built from, the ' . \count($gaps) . ' gaps, a preview, and "Insert into the editor". It is not saved.',
            'isError' => false,
            'event' => [
                'event_type' => 'draft',
                'tool_name' => 'draft_text',
                'detail' => $draft['label'],
                'payload' => $draft,
            ],
        ];
    }

    /**
     * The model's Markdown as safe HTML.
     */
    protected function renderModelText(string $markdown): string
    {
        return $this->modelTextRenderer->render($markdown);
    }

    /**
     * The legal texts and their names (text key => name): asked from the legal texts' class from before the
     * namespaces.
     *
     * @return array<array-key, string>
     */
    protected function getTextLabels(): array
    {
        return ConfigboxLegalTextVersions::getTextLabels();
    }

    /**
     * @return array<array-key, object> The store's languages by their tag
     */
    protected function getActiveLanguages(): array
    {
        return KenedoLanguageHelper::getActiveLanguages();
    }

    /**
     * @param object $language A language of getActiveLanguages()
     * @return string Its name in the reader's language
     */
    protected function getLanguageLabel(object $language): string
    {
        return KenedoLanguageHelper::getLabel($language);
    }
}
