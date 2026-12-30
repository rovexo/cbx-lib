<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Where the server key is kept: a file in the private data folder that only the server's own users can read. It is a
 * PHP file, so a web server that serves the folder by mistake shows nothing.
 */
class ServerKeyFile
{
    public const NAME = 'server-key.php';

    public function __construct(protected Paths $paths)
    {
    }

    public function getPath(): string
    {
        return $this->paths->getDirDataStore() . '/private/' . self::NAME;
    }

    public function exists(): bool
    {
        \clearstatcache(true, $this->getPath());

        return \is_file($this->getPath());
    }

    /**
     * @return string The key; '' when there is no file or it cannot be read
     */
    public function read(): string
    {
        if (!$this->exists() || !\is_readable($this->getPath())) {
            return '';
        }

        $content = (string) \file_get_contents($this->getPath());

        // Read as text and not included: a cached copy of the file would be the old key after a reset
        return (\preg_match("/return '(cbx_[0-9]+_[A-Za-z0-9_-]+)';/", $content, $found) === 1) ? $found[1] : '';
    }

    /**
     * @return bool Whether the key was written
     */
    public function write(string $key): bool
    {
        $folder = \dirname($this->getPath());

        if (!\is_dir($folder) && !@\mkdir($folder, 0750, true) && !\is_dir($folder)) {
            return false;
        }

        // Written beside it and moved: a command that starts meanwhile finds the old key or the new one, never half of one
        $new = $this->getPath() . '.new';

        // Asked first: a warning goes to the log also behind an @
        if (\is_file($new)) {
            @\unlink($new);
        }

        if (!@\touch($new) || !@\chmod($new, 0640)) {
            return false;
        }

        $content = "<?php\ndefined('CB_VALID_ENTRY') or die();\n// The key of the command line on this server. A new one: cbx:key:server --reset\nreturn '" . $key . "';\n";

        return @\file_put_contents($new, $content) !== false && @\rename($new, $this->getPath());
    }
}
