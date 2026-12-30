<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A list of e-mail addresses as somebody typed it into one field.
 */
class MailAddressLists
{
    /**
     * @param string $text Addresses separated by commas, semicolons, spaces or line breaks
     * @return list<string> The valid ones, once each (at its first place and in its last spelling; capitals do not make another address)
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::parseAddresses')]
    public function parse(string $text): array
    {
        $addresses = [];

        foreach ($this->split($text) as $address) {
            if (\filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                $addresses[\strtolower($address)] = $address;
            }
        }

        return \array_values($addresses);
    }

    /**
     * @return list<string> What in the text is not an e-mail address - for telling the admin what was dropped
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::invalidAddresses')]
    public function getInvalid(string $text): array
    {
        $invalid = [];

        foreach ($this->split($text) as $address) {
            if (\filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                $invalid[] = $address;
            }
        }

        return $invalid;
    }

    /**
     * @return list<string> The pieces of the text that are not empty
     */
    protected function split(string $text): array
    {
        $pieces = [];

        foreach (\preg_split('/[\s,;]+/', $text) ?: [] as $piece) {
            $piece = \trim($piece);
            if ($piece !== '') {
                $pieces[] = $piece;
            }
        }

        return $pieces;
    }
}
