<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Knowledge;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Throwable;

/**
 * Reads a store's information source: its inline content, or what its callback answers.
 *
 * Always an answer and never an exception: a source that is unknown, throws or comes back empty is reported as
 * exactly that, because a caller told "the lookup failed" can say so, while one handed nothing fills the gap
 * from memory. The store's callback may do anything, also contact another server.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Knowledge\InformationReader` in
 * `<customization>/src/Assistant/Advisor/Knowledge/`.
 *
 * @phpstan-import-type Source from InformationSources
 */
class InformationReader
{
    /** What a fetched source answers is cut at this many bytes */
    public const FETCH_MAX_BYTES = 120000;

    /** A product's summary line is cut at this many characters */
    public const SUMMARY_MAX_CHARS = 420;

    public function __construct(
        protected InformationSources $sources,
        protected PromptText $promptText
    ) {
    }

    /**
     * Reads one source of a product, whatever its mode. Mode-agnostic because the advisor is not the only caller:
     * an agent arriving over the storefront MCP has no cached prompt prefix and just wants the content.
     *
     * @param string $query Free text the source may use to narrow what it returns
     * @param array<array-key, mixed> $context Passed to a fetch callback; `cartPositionId` and `surface` are filled in
     * @param bool $includeInline Whether an `inline` source may be read this way
     * @return array<string, mixed> {source, title, content[, truncated, note]} or {error, available} or {source, error}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readProductInformation')]
    public function readOfProduct(string $id, string $query, int $productId, array $context = [], bool $includeInline = true): array
    {
        $readable = [];

        foreach ($this->sources->getOfProduct($productId) as $candidate) {
            if ($includeInline || $candidate['mode'] === 'fetch') {
                $readable[$candidate['id']] = $candidate;
            }
        }

        if (!isset($readable[$id])) {
            // Naming what IS available turns a dead end into a second attempt: a caller that guessed the id can
            // correct itself without another round trip through the listing
            return [
                'error' => 'There is no information source called "' . $id . '" for this product.',
                'available' => \array_keys($readable),
            ];
        }

        $source = $readable[$id];

        if ($source['mode'] === 'inline') {
            return ['source' => $id, 'title' => $source['title'], 'content' => $source['content']];
        }

        $context = \array_merge(['cartPositionId' => 0, 'surface' => 'api'], $context);

        try {
            $content = StoreCall::call($source['callback'], $productId, $query, $context);
        } catch (Exception $e) {
            KLog::log('Chat advisor product information source "' . $id . '" threw: ' . $e->getMessage(), 'error');

            return [
                'source' => $id,
                'error' => 'That lookup failed. Say you could not retrieve it rather than answering from memory.',
            ];
        }

        if (\is_array($content)) {
            $content = \json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $content = \trim(LooseValue::text($content));

        if ($content === '') {
            return [
                'source' => $id,
                'title' => $source['title'],
                'content' => '',
                'note' => 'This source has nothing for this product. Say so plainly rather than guessing.',
            ];
        }

        if (\strlen($content) > static::FETCH_MAX_BYTES) {
            KLog::log('Chat advisor product information source "' . $id . '" returned ' . \strlen($content) . ' bytes and was '
                . 'truncated to ' . static::FETCH_MAX_BYTES . '.', 'warning');

            return [
                'source' => $id,
                'title' => $source['title'],
                'content' => \substr($content, 0, static::FETCH_MAX_BYTES),
                'truncated' => true,
                'note' => 'Truncated. If the answer needs more, narrow it with a query and fetch again.',
            ];
        }

        return ['source' => $id, 'title' => $source['title'], 'content' => $content];
    }

    /**
     * The advisor's reader, for the get_product_information tool: an inline source is refused rather than
     * served. The tool's enum only lists fetchable ids, so a model asking for an inline one has misread its own
     * prompt, and that content is already in front of it.
     *
     * @return array<string, mixed> As readOfProduct()
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readProductInformationSource')]
    public function readForAdvisor(string $id, string $query, int $productId, int $cartPositionId, string $surface): array
    {
        return $this->readOfProduct($id, $query, $productId, [
            'cartPositionId' => $cartPositionId,
            'surface' => $surface,
        ], false);
    }

    /**
     * Reads one store-wide source through its callback.
     *
     * @param array<array-key, mixed> $context Merged into the callback's context (`surface` is productlist unless it says otherwise)
     * @return array{ok: bool, text: string, error: string}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readCatalogInformation')]
    public function readOfCatalog(string $id, string $query = '', array $context = []): array
    {
        $sources = $this->sources->getOfCatalog();

        if (!isset($sources[$id])) {
            return ['ok' => false, 'text' => '', 'error' => 'There is no catalog information source called "' . $id . '".'];
        }

        $source = $sources[$id];

        if ($source['mode'] === 'inline') {
            // Already in the prefix. Saying so is better than returning it twice, which teaches the model that
            // calling the tool is how you get at it
            return ['ok' => false, 'text' => '', 'error' => 'The source "' . $id . '" is already in your briefing above; there is nothing further to fetch.'];
        }

        $context = \array_merge(['surface' => 'productlist'], $context);

        try {
            $value = StoreCall::call($source['callback'], $query, $context);
        } catch (Exception $e) {
            KLog::log('Chat advisor catalog information source "' . $id . '" threw: ' . $e->getMessage(), 'warning');

            return ['ok' => false, 'text' => '', 'error' => 'The source "' . $id . '" could not be read.'];
        }

        if (\is_array($value)) {
            $value = \json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        $value = LooseValue::text($value);

        if (\strlen($value) > static::FETCH_MAX_BYTES) {
            $value = \substr($value, 0, static::FETCH_MAX_BYTES) . "\n\n[truncated]";
        }

        return ['ok' => true, 'text' => $value, 'error' => ''];
    }

    /**
     * Calls one source's `summary` callback, bounded and never fatal. The language goes along as a second
     * argument: a callback declared with one parameter does not see it and reads the current language.
     *
     * @param array<array-key, mixed> $source A checked declaration
     * @param string $languageTag '' for the language of the request
     * @return string '' when the source has no summary, returned nothing useful, or failed
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readProductInformationSummary')]
    public function readSummary(array $source, int $productId, string $languageTag = ''): string
    {
        if (empty($source['summary']) || !\is_callable($source['summary'])) {
            return '';
        }

        try {
            $value = StoreCall::call($source['summary'], $productId, $languageTag !== '' ? $languageTag : $this->getLanguageTag());
        } catch (Exception $e) {
            KLog::log('Chat advisor product information source "' . LooseValue::text($source['id'] ?? null) . '" threw while summarising product '
                . $productId . ': ' . $e->getMessage(), 'warning');

            return '';
        }

        if (\is_array($value)) {
            $value = \json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return $this->promptText->shorten(LooseValue::text($value), static::SUMMARY_MAX_CHARS);
    }

    /**
     * The store's summary line of a product in one language, from the first source with a `summary` that
     * answers. For the search index, which builds every language in one request: the component's current
     * language is switched to it for the call, so that a callback reading translated texts gets that language
     * too, and is put back afterwards, whatever happens.
     *
     * @param string $languageTag As de-DE
     * @return string '' when no source summarises this product
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getProductSummaryLine')]
    public function getSummaryLine(int $productId, string $languageTag): string
    {
        $previous = $this->getLanguageTag();

        try {
            if ($languageTag !== $previous) {
                $this->setLanguage($languageTag);
            }

            foreach ($this->sources->getOfProduct($productId) as $source) {
                if (empty($source['summary'])) {
                    continue;
                }

                $summary = $this->readSummary($source, $productId, $languageTag);

                if ($summary !== '') {
                    return $summary;
                }
            }

            return '';
        } catch (Throwable $e) {
            KLog::log('Product summary line for product ' . $productId . ' (' . $languageTag . ') could not be read: ' . $e->getMessage(), 'warning');

            return '';
        } finally {
            if ($this->getLanguageTag() !== $previous) {
                $this->setLanguage($previous);
            }
        }
    }

    /**
     * @return string The language of the request, as en-GB
     */
    protected function getLanguageTag(): string
    {
        return LooseValue::text(KText::getLanguageTag());
    }

    /**
     * Switches the language the component's texts are read in.
     */
    protected function setLanguage(string $languageTag): void
    {
        KText::setLanguage($languageTag);
    }
}
