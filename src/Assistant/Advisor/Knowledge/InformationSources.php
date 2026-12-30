<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Knowledge;

use Exception;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The information a store has plugged in, on top of what the catalog itself carries: photometric data, manuals,
 * a compatibility matrix, a selection guide. A store's observer declares sources, per product
 * (`onConfigboxGetProductInformationSources($productId)`) and for the catalog as a whole
 * (`onConfigboxGetCatalogInformationSources()`); each source chooses how it reaches the model:
 *
 * - `inline`: the content is written into the cached system block. Small and nearly always relevant.
 * - `fetch`: the source is only described up front and the model reads it through a tool when the conversation
 *   turns that way. Anything long, rarely needed or expensive to produce.
 *
 * A bad declaration is skipped with a log line: a source is extra knowledge, and failing to add it must never
 * cost the visitor their conversation. An id is claimed once, the first registration wins.
 *
 * WHAT IS REMEMBERED: the sources of each product that was asked for and the store-wide sources, once each, for
 * as long as this object lives (the request). Not per language and not per customer group: an observer that
 * answers by either is asked once and its first answer stands, as it always did.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Knowledge\InformationSources` in
 * `<customization>/src/Assistant/Advisor/Knowledge/`.
 *
 * @phpstan-type Source array{id: string, title: string, description: string, mode: 'inline', summary?: callable, content: string}|array{id: string, title: string, description: string, mode: 'fetch', summary?: callable, callback: callable, query: string}
 */
class InformationSources
{
    /** An inline source sits in every message's prefix: its content is cut at this many bytes */
    public const INLINE_MAX_BYTES = 20000;

    public const EVENT_PRODUCT = 'onConfigboxGetProductInformationSources';
    public const EVENT_CATALOG = 'onConfigboxGetCatalogInformationSources';

    /** @var array<int, array<string, Source>> The sources of the products asked for, by product id */
    protected array $ofProducts = [];

    /** @var array<string, Source>|null The store-wide sources, once they were asked for */
    protected ?array $ofCatalog = null;

    /**
     * The sources a store declared for a product, checked.
     *
     * @return array<string, Source> By id, in the order of the observers' answers
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getProductInformationSources')]
    public function getOfProduct(int $productId): array
    {
        if (isset($this->ofProducts[$productId])) {
            return $this->ofProducts[$productId];
        }

        try {
            $returns = KenedoObserver::triggerEvent(static::EVENT_PRODUCT, [$productId]);
        } catch (Exception $e) {
            KLog::log('Chat advisor product information sources: an observer threw, so there are none this request. ' . $e->getMessage(), 'warning');
            $returns = [];
        }

        return $this->ofProducts[$productId] = $this->collect($returns, 'product');
    }

    /**
     * The store-wide sources: how the catalog works, what distinguishes the ranges. Declared as the product ones
     * are; a fetch callback is called as `callback($query, $context)`, without a product id.
     *
     * @return array<string, Source> By id, in the order of the observers' answers
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCatalogInformationSources')]
    public function getOfCatalog(): array
    {
        if ($this->ofCatalog !== null) {
            return $this->ofCatalog;
        }

        try {
            $returns = KenedoObserver::triggerEvent(static::EVENT_CATALOG, []);
        } catch (Exception $e) {
            KLog::log('Chat advisor catalog information sources: an observer threw, so there are none this request. ' . $e->getMessage(), 'warning');
            $returns = [];
        }

        return $this->ofCatalog = $this->collect($returns, 'catalog');
    }

    /**
     * Checks one declaration of an observer.
     *
     * @param mixed  $declaration   What the observer returned for one source
     * @param string $observerClass For the log line: a site with several observers needs to know which
     * @return Source|null NULL for a declaration that cannot be used (logged)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::normalizeProductInformationSource')]
    public function normalize(mixed $declaration, string $observerClass): ?array
    {
        if (!\is_array($declaration)) {
            KLog::log('Chat advisor product information source from ' . $observerClass . ' was skipped: a declaration must be an array.', 'warning');

            return null;
        }

        $id = isset($declaration['id']) ? LooseValue::text($declaration['id']) : '';

        // The id becomes an enum value of the get_product_information tool, so it sits in the cached prompt
        // prefix and the model types it back verbatim. Keep it boring.
        if (!\preg_match('/^[a-z][a-z0-9_]{0,39}$/', $id)) {
            KLog::log('Chat advisor product information source from ' . $observerClass . ' was skipped: "' . $id . '" is not a '
                . 'usable id (a lowercase letter, then letters, digits or underscores, up to 40 characters).', 'warning');

            return null;
        }

        $description = isset($declaration['description']) ? \trim(LooseValue::text($declaration['description'])) : '';

        // Without a description the model has a name and no reason to use it, which is worse than not offering
        // the source at all: it either ignores it or guesses what is inside
        if ($description === '') {
            KLog::log('Chat advisor product information source "' . $id . '" (' . $observerClass . ') was skipped: it has no '
                . 'description, which is the only thing the assistant reads to decide whether to use it.', 'warning');

            return null;
        }

        $mode = isset($declaration['mode']) ? LooseValue::text($declaration['mode']) : '';

        if ($mode === '') {
            $mode = isset($declaration['callback']) ? 'fetch' : 'inline';
        }

        if ($mode !== 'inline' && $mode !== 'fetch') {
            KLog::log('Chat advisor product information source "' . $id . '" (' . $observerClass . ') was skipped: mode "' . $mode
                . '" is neither "inline" nor "fetch".', 'warning');

            return null;
        }

        $title = isset($declaration['title']) ? \trim(LooseValue::text($declaration['title'])) : '';

        $title = $title !== '' ? $title : $id;
        $summary = null;

        // THE SHORT SET, optional and independent of the mode: `summary` is called as summary($productId,
        // $languageTag) and returns one line for a list of the whole catalog. Declaring it on a `fetch` source
        // is the intended combination: one line per product for choosing, the depth on demand.
        if (isset($declaration['summary'])) {
            if (\is_callable($declaration['summary'])) {
                $summary = $declaration['summary'];
            } else {
                // The source still works; only its short form is dropped. Worth a line, because a mistyped
                // callback is invisible otherwise
                KLog::log('Chat advisor product information source "' . $id . '" (' . $observerClass . ') declares a "summary" '
                    . 'that is not callable; the source is kept and its short form ignored.', 'warning');
            }
        }

        if ($mode === 'inline') {
            $content = $declaration['content'] ?? null;

            if (\is_array($content)) {
                $content = \json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $content = \trim(LooseValue::text($content));

            if ($content === '') {
                KLog::log('Chat advisor product information source "' . $id . '" (' . $observerClass . ') was skipped: it is '
                    . 'inline but has no content.', 'warning');

                return null;
            }

            // An inline source sits in EVERY message's prefix, so one that runs away takes the conversation's
            // budget with it. Capped here rather than discovered on the bill.
            if (\strlen($content) > static::INLINE_MAX_BYTES) {
                KLog::log('Chat advisor inline product information source "' . $id . '" is ' . \strlen($content) . ' bytes and was '
                    . 'truncated to ' . static::INLINE_MAX_BYTES . '. Something this big belongs in a "fetch" source, '
                    . 'where it costs tokens only when the conversation needs it.', 'warning');
                $content = \substr($content, 0, static::INLINE_MAX_BYTES) . "\n[truncated]";
            }

            $source = ['id' => $id, 'title' => $title, 'description' => $description, 'mode' => 'inline'];

            if ($summary !== null) {
                $source['summary'] = $summary;
            }

            $source['content'] = $content;

            return $source;
        }

        $callback = $declaration['callback'] ?? null;

        if (!\is_callable($callback)) {
            KLog::log('Chat advisor product information source "' . $id . '" (' . $observerClass . ') was skipped: it is a fetch '
                . 'source but its callback is not callable.', 'warning');

            return null;
        }

        $query = isset($declaration['query']) ? \trim(LooseValue::text($declaration['query'])) : '';

        $source = ['id' => $id, 'title' => $title, 'description' => $description, 'mode' => 'fetch'];

        if ($summary !== null) {
            $source['summary'] = $summary;
        }

        $source['callback'] = $callback;
        $source['query'] = $query;

        return $source;
    }

    /**
     * Forgets what the observers declared: the next question asks them again.
     */
    public function forget(): void
    {
        $this->ofProducts = [];
        $this->ofCatalog = null;
    }

    /**
     * The usable declarations of every observer's answer, the first of an id.
     *
     * @param mixed  $returns What the event gave: observer class => its declarations
     * @param string $kind    The word of the log line: product or catalog
     * @return array<string, Source>
     */
    protected function collect(mixed $returns, string $kind): array
    {
        $sources = [];

        foreach (LooseValue::items($returns) as $observerClass => $declared) {
            foreach (LooseValue::items($declared) as $declaration) {
                $source = $this->normalize($declaration, (string) $observerClass);

                if ($source === null) {
                    continue;
                }

                if (isset($sources[$source['id']])) {
                    KLog::log('Chat advisor ' . $kind . ' information source "' . $source['id'] . '" was declared twice; the one '
                        . 'from ' . $observerClass . ' is ignored.', 'warning');
                    continue;
                }

                $sources[$source['id']] = $source;
            }
        }

        return $sources;
    }
}
