<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

/**
 * Turns a value into a text and back. Uses igbinary where PHP has it: on the catalogue's data it is
 * about a quarter of the size and reads more than twice as fast as PHP's own format.
 *
 * The first letter of the text says which format it is, so that a process without igbinary (a
 * console run, say) reads what it can and takes the rest for missing.
 */
class Serializer
{
    protected const IGBINARY = 'i';
    protected const PHP = 'p';

    protected bool $hasIgbinary;

    public function __construct(?bool $useIgbinary = null)
    {
        $this->hasIgbinary = function_exists('igbinary_serialize') && ($useIgbinary ?? true);
    }

    public function serialize(mixed $value): string
    {
        if ($this->hasIgbinary) {
            $data = igbinary_serialize($value);

            if (is_string($data)) {
                return self::IGBINARY . $data;
            }
        }

        return self::PHP . serialize($value);
    }

    /**
     * @param bool $understood Set to false when the text is none this process can read
     */
    public function unserialize(string $data, ?bool &$understood = null): mixed
    {
        $understood = true;
        $format = $data[0] ?? '';
        $body = substr($data, 1);

        if ($format === self::IGBINARY && function_exists('igbinary_unserialize')) {
            $value = @igbinary_unserialize($body);

            // igbinary gives null for what it cannot read; a real null is written as one byte
            if ($value !== null || $body === igbinary_serialize(null)) {
                return $value;
            }
        } elseif ($format === self::PHP) {
            $value = @unserialize($body);

            if ($value !== false || $body === 'b:0;') {
                return $value;
            }
        }

        $understood = false;

        return null;
    }
}
