<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

/**
 * A nested value as arrays. A form sends arrays, a caller of the API or an import may hand over objects: a field that
 * keeps a list or a map reads both the same way.
 */
class PlainArrays
{
    /**
     * @return mixed Objects at any depth as arrays; anything else as it is
     */
    public function of(mixed $value): mixed
    {
        if (\is_object($value)) {
            $value = \get_object_vars($value);
        }

        return \is_array($value) ? \array_map($this->of(...), $value) : $value;
    }
}
