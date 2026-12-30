<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use Rovexo\CbxCore\Framework\Http\Request;

/**
 * A field that holds several keys in one column, with commas between them: checkboxes, a webhook's events, a key's
 * permissions.
 */
class KeyLists
{
    public function __construct(protected Request $request)
    {
    }

    /**
     * @return list<string> Each key once, without blanks around it
     */
    public function split(string $value): array
    {
        $keys = \array_map(\trim(...), \explode(',', $value));

        return \array_values(\array_unique(\array_filter($keys, static fn (string $key): bool => $key !== '')));
    }

    /**
     * What the request says about the field.
     *
     * @param string $marker The hidden input next to the boxes: a browser sends nothing for a box that is not ticked
     * @return string|null The column's value. '' where the form was there and nothing is ticked; null where the field
     *                     is no part of the request, which leaves it as it is
     */
    public function fromRequest(string $name, string $marker): ?string
    {
        $sent = $this->request->getVar($name);

        if ($sent === null) {
            return ($this->request->getVar($marker) === null) ? null : '';
        }

        // A form sends a list, the API and a stored record the column's text
        $value = \is_array($sent)
            ? \implode(',', \array_map($this->toKey(...), $this->request->getArray($name)))
            : (string) $this->request->getString($name, '');

        return \implode(',', $this->split($value));
    }

    /**
     * @return string For what is no key at all, a word that no field knows: the field refuses it by name, where
     *                leaving it out would read as fewer keys
     */
    protected function toKey(mixed $sent): string
    {
        return \is_scalar($sent) ? (string) $sent : \get_debug_type($sent);
    }
}
