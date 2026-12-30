<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Writes a link's payload as the code that stands after #cfg-, and reads such a code.
 *
 * The code of a full link is its format character and the payload as JSON, compressed, in the letters an address
 * takes without escaping (letters, digits, - and _ only: themes pass location.hash to jQuery as a selector):
 * {"p": product id, "s": {question id: selection}}.
 *
 * A code is not signed, and anybody can write one. Reading therefore accepts nothing but the exact shape, and a
 * small code must not unpack to something huge. Whether the selections are possible is decided when the link is
 * opened (LinkSelections).
 *
 * The JSON is also what a short link stores and what its content hash is made of: change how it is written and
 * the same configuration no longer finds its short link.
 */
class LinkCodec
{
    /** What a link's fragment starts with. A platform's own page fragment (Magento's #page-2) stands before it, with -- between */
    public const FRAGMENT_PREFIX = 'cfg-';

    /** The first character of a code says how to read the rest: the payload itself */
    public const FORMAT_FULL = '1';

    /** ... or the code of a short link */
    public const FORMAT_SHORT = 's';

    /** Unpacked size limit of a payload, in bytes; a code may not be longer either */
    public const MAX_PAYLOAD_BYTES = 262144;

    /**
     * @return string The code after #cfg- of a full link
     */
    #[LegacyName('ConfigboxConfigurationLinks::encode')]
    public function encode(LinkPayload $payload): string
    {
        $packed = \gzdeflate($this->toJson($payload), 9);

        return self::FORMAT_FULL . \rtrim(\strtr(\base64_encode(($packed === false) ? '' : $packed), '+/', '-_'), '=');
    }

    /**
     * @param string $code The code of a full link, with its format character
     * @return LinkPayload|null Null for anything that is not one
     */
    #[LegacyName('ConfigboxConfigurationLinks::decode')]
    public function decode(string $code): ?LinkPayload
    {
        if (\preg_match('/^' . self::FORMAT_FULL . '[A-Za-z0-9_-]+$/', $code) !== 1 || \strlen($code) > self::MAX_PAYLOAD_BYTES) {
            return null;
        }

        $packed = \base64_decode(\strtr(\substr($code, 1), '-_', '+/'));

        if ($packed === false) {
            return null;
        }

        $json = $this->inflate($packed);

        return ($json === null) ? null : $this->fromJson($json);
    }

    /**
     * Unpacks compressed data without a trace of what is none.
     *
     * Whether a text is compressed data cannot be asked first: PHP warns about one that is not. Silencing the call
     * (@) is not enough - a site's error handler is still called and writes the warning into its log, so that
     * anybody could fill the log with links that are none. The warning is therefore taken here, for this call only.
     *
     * @return string|null Null for what is no compressed data and for what unpacks to more than a payload may be
     */
    protected function inflate(string $packed): ?string
    {
        \set_error_handler(static fn (): bool => true);

        try {
            $json = \gzinflate($packed, self::MAX_PAYLOAD_BYTES);
        } finally {
            \restore_error_handler();
        }

        return ($json === false) ? null : $json;
    }

    /**
     * @return bool Whether a code names a short link (the rest of it is that link's code)
     */
    public function isShort(string $code): bool
    {
        return \str_starts_with($code, self::FORMAT_SHORT);
    }

    /**
     * The payload as the text a full link compresses and a short link stores. One configuration always gives the
     * same text: the selections are in the order the payload has them (LinkPayloads sorts by question).
     */
    public function toJson(LinkPayload $payload): string
    {
        return (string) \json_encode(
            ['p' => $payload->productId, 's' => (object) $payload->selections],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * @return LinkPayload|null Null for a text that is not exactly a payload: a product id that is a whole number
     *                          above 0, question ids that are whole numbers above 0, selections that are texts or null
     */
    public function fromJson(string $json): ?LinkPayload
    {
        $data = \json_decode($json, true);

        if (!\is_array($data) || empty($data['p']) || !\is_int($data['p']) || !isset($data['s']) || !\is_array($data['s'])) {
            return null;
        }

        $selections = [];

        foreach ($data['s'] as $questionId => $selection) {
            if (!\is_int($questionId) || $questionId <= 0 || !($selection === null || \is_string($selection))) {
                return null;
            }
            $selections[$questionId] = $selection;
        }

        return new LinkPayload($data['p'], $selections);
    }
}
