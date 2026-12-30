<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

/**
 * The codes of short links: makes a new one, and says whether a text can be one.
 *
 * A code is what a customer may read to somebody on the phone: lower-case letters and digits without the
 * characters that are read for one another (i, l, o, 0, 1). It is drawn with PHP's secure random numbers, so it
 * cannot be guessed from other codes: 31 characters at 10 places are about 8 x 10^14 codes.
 *
 * A store that wants other codes overrides make(). What it makes has to pass isCode(): the endpoint
 * (ConfigboxControllerC) reads a code in lower case and looks up nothing else.
 */
class ShortLinkCodes
{
    /** No characters that are read for one another */
    public const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public const LENGTH = 10;

    /**
     * @return string A new code. Whether it is taken is the table's matter (its unique key): ShortLinks asks for
     *                another one when it is
     */
    public function make(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= \substr(self::ALPHABET, \random_int(0, \strlen(self::ALPHABET) - 1), 1);
        }

        return $code;
    }

    /**
     * Whether a text may be looked up as a code: wider than what make() draws (any lower-case letter and digit,
     * up to the column's 32 characters), so that codes a store makes itself or imported are found too.
     */
    public function isCode(string $code): bool
    {
        return \preg_match('/^[a-z0-9]{1,32}$/', $code) === 1;
    }
}
