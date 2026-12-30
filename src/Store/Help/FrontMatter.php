<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

/**
 * The front matter of a guide file: the block of `key: value` lines between two `---` lines at its top.
 */
class FrontMatter
{
    /**
     * @return array<string, string> Front matter key/value pairs
     */
    public function parse(string $md): array
    {
        $frontMatter = [];

        if (\preg_match('/^---\r?\n(.*?)\r?\n---\r?\n/s', $md, $matches)) {
            foreach (\preg_split('/\r\n|\r|\n/', $matches[1]) ?: [] as $line) {
                if (\preg_match('/^([a-z_]+):\s*(.*)$/i', \trim($line), $pair)) {
                    $frontMatter[$pair[1]] = \trim($pair[2]);
                }
            }
        }

        return $frontMatter;
    }

    /**
     * @return string Markdown without the front matter block
     */
    public function strip(string $md): string
    {
        return (string) \preg_replace('/^---\r?\n.*?\r?\n---\r?\n/s', '', $md, 1);
    }
}
