<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes;

/**
 * One filter of the quote lists - the back office's Quotes and the storefront page "Quotes" of the people who
 * price: its name in the request, its label, the input it shows and the condition a chosen value adds to the
 * lists' query. The lists' own filters are classes of this kind (Filters/), and a store adds one as a class in
 * its customization folder:
 *
 *   <customization>/src/Sales/Quotes/Filters/<Name>.php   class CbxCustom\Sales\Quotes\Filters\<Name> extends QuoteListFilter
 *
 * QuoteListFilters finds them, QuoteList asks them for their conditions.
 *
 * @see docs/customization/com_configbox_back_office_documents.md
 */
abstract class QuoteListFilter
{
    /** A dropdown of getChoices() */
    public const INPUT_SELECT = 'select';

    /** A line of text */
    public const INPUT_TEXT = 'text';

    /** A line of text, shown as a search field */
    public const INPUT_SEARCH = 'search';

    /** A day (YYYY-MM-DD); a range is two filters, see Filters\DayFilter */
    public const INPUT_DATE = 'date';

    /** A number with decimals, with a point or a comma */
    public const INPUT_AMOUNT = 'amount';

    /** A checkbox: 1 when ticked */
    public const INPUT_CHECKBOX = 'checkbox';

    /**
     * @return string The filter's name in the request (qp[<key>], f[<key>]), in the cleaned filters and in the
     *                classes of its input: small letters, digits and _, a letter first
     */
    abstract public function getKey(): string;

    /**
     * @return string What the input is called, in the reader's language (KText)
     */
    abstract public function getLabel(): string;

    /**
     * @return string One of the INPUT_ constants
     */
    public function getInput(): string
    {
        return self::INPUT_SELECT;
    }

    /**
     * @return array<int|string, string> For a dropdown: value => what it is called. The empty choice ("All") is
     *                                   the list's own.
     */
    public function getChoices(): array
    {
        return [];
    }

    /**
     * @return int|string The value that stands for "not set": 0 for a checkbox or a dropdown of ids, '' otherwise.
     *                    A value that is cleaned becomes a number where this is one.
     */
    public function getDefault(): int|string
    {
        return ($this->getInput() === self::INPUT_CHECKBOX) ? 0 : '';
    }

    /**
     * @return int Where the input stands among the others, and its condition in the query: the lists' own have
     *             100, 200 ... 1700
     */
    public function getPosition(): int
    {
        return 10000;
    }

    /**
     * @param string $list QuoteListFilters::LIST_BACK_OFFICE or LIST_PRICING
     * @return bool Whether that list shows the input. A value in the request narrows either list all the same.
     */
    public function isOfferedIn(string $list): bool
    {
        return true;
    }

    /**
     * What a request gave, made safe to keep: getDefault() for anything the filter does not take. A dropdown
     * takes its choices only, a day the form YYYY-MM-DD, an amount a number; text is cut to 100 characters.
     *
     * @param string $value The request's value as text, trimmed
     */
    public function clean(string $value): int|string
    {
        $default = $this->getDefault();
        $input = $this->getInput();

        if (\is_int($default)) {
            $clean = (int) $value;
        } elseif ($input === self::INPUT_DATE) {
            $clean = \preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
        } elseif ($input === self::INPUT_AMOUNT) {
            $number = \str_replace(',', '.', $value);
            $clean = \is_numeric($number) ? (string) (float) $number : '';
        } else {
            $clean = \mb_substr($value, 0, 100);
        }

        if ($input === self::INPUT_SELECT && $clean !== $default && !\array_key_exists($clean, $this->getChoices())) {
            return $default;
        }

        return $clean;
    }

    /**
     * What a set filter adds to the lists' query. Asked only for a value that is not getDefault().
     *
     * @param int|string $value The filter's value, as clean() gave it
     * @param array<string, int|string> $filters Every filter's cleaned value, by key
     * @return QuoteListCondition|null Null for "nothing to add"
     */
    abstract public function getCondition(int|string $value, array $filters): ?QuoteListCondition;
}
