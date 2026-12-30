<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A person's name as somebody typed it in one field, taken apart.
 */
class PersonNames
{
    /**
     * Splits a name into first and last name: everything before the last space is the first name
     * ("Anna Maria Huber" -> "Anna Maria", "Huber"); one word is a last name.
     *
     * @return array{0: string, 1: string} First name, last name
     */
    #[LegacyName('ConfigboxCommerce2Partner::splitName')]
    public function split(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $position = mb_strrpos($name, ' ');

        if ($position === false) {
            return ['', $name];
        }

        return [mb_substr($name, 0, $position), mb_substr($name, $position + 1)];
    }
}
