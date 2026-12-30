<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The form of a search document's field, and the check of what CBX or a store declares as one.
 *
 * How much a field counts has two parts, as Joomla's Smart Search has them:
 * - `context` is the bucket the words go into. What a bucket counts is a setting of the store there (FieldWeights for
 *   CBX's own search), so this is the coarse part, which an administrator changes.
 * - `boost` (1 to 10) is how many times the words count within their bucket: an SKU with boost 3 counts three times
 *   as much as the same word written once.
 *
 * @phpstan-type Field array{id: string, context: string, boost: int, values: list<string>, taxonomy: string}
 */
class SearchFields
{
    public const CONTEXT_TITLE = 'title';
    public const CONTEXT_TEXT = 'text';
    public const CONTEXT_META = 'meta';
    public const CONTEXT_PATH = 'path';
    public const CONTEXT_MISC = 'misc';

    public const MAX_BOOST = 10;

    public function __construct(protected PlainText $plainText)
    {
    }

    /**
     * @return list<string>
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getContexts')]
    public function getContexts(): array
    {
        return [static::CONTEXT_TITLE, static::CONTEXT_TEXT, static::CONTEXT_META, static::CONTEXT_PATH, static::CONTEXT_MISC];
    }

    /**
     * The keys of a declaration:
     * - id (needed): lower-case letters, digits and underscores, unique per product. The id of a built-in field (title, sku,
     *   description, longdescription, lists, questions, answers, information_summary) replaces that field.
     * - values (needed): a text or a list of texts. HTML is reduced to its text. An empty list removes the field.
     * - context: one of getContexts(), by itself meta
     * - boost: 1 to 10, by itself 1
     * - taxonomy: the name of a filter in the search's advanced options, with every value as one of its choices
     *
     * @param mixed $declaration
     * @param string $origin For the log
     * @return Field|null Null for a declaration that cannot be used (logged)
     */
    #[LegacyName('ConfigboxSearchIndexHelper::normalizeField')]
    public function normalize(mixed $declaration, string $origin): ?array
    {
        if (!\is_array($declaration)) {
            KLog::log('Site search: a field declaration from ' . $origin . ' is not an array and is ignored.', 'warning');

            return null;
        }

        $id = \strtolower(\trim($this->textOf($declaration['id'] ?? '')));

        if (!\preg_match('/^[a-z0-9_]+$/', $id)) {
            KLog::log('Site search: a field declaration from ' . $origin . ' has no usable id (' . \var_export($declaration['id'] ?? null, true) . '). Ids are lower-case letters, digits and underscores.', 'warning');

            return null;
        }

        $context = \strtolower(\trim($this->textOf($declaration['context'] ?? static::CONTEXT_META)));

        if (!\in_array($context, $this->getContexts(), true)) {
            KLog::log('Site search: field "' . $id . '" from ' . $origin . ' names context "' . $context . '", which is none of ' . \implode(', ', $this->getContexts()) . '. Using meta.', 'warning');
            $context = static::CONTEXT_META;
        }

        return [
            'id' => $id,
            'context' => $context,
            'boost' => \max(1, \min(static::MAX_BOOST, (int) $this->textOf($declaration['boost'] ?? 1))),
            'values' => $this->toValues($declaration['values'] ?? []),
            'taxonomy' => \trim($this->textOf($declaration['taxonomy'] ?? '')),
        ];
    }

    /**
     * @return list<string> Plain texts, each once, without the empty ones
     */
    protected function toValues(mixed $declared): array
    {
        $values = [];

        foreach (\is_array($declared) ? $declared : [$declared] as $value) {
            $text = $this->plainText->of($this->textOf($value));

            if ($text !== '') {
                $values[] = $text;
            }
        }

        return \array_values(\array_unique($values));
    }

    protected function textOf(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
