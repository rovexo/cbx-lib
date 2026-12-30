<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

/**
 * What makes cache entries out of date, kept in two small files that every process of the
 * installation reads: the web server's, the console's, a queue worker's.
 *
 * - The generation is part of every key. A new one (a purge) leaves all entries behind at once.
 *   That is the only way a console run can clear the web server's shared memory, which it cannot
 *   reach.
 * - A tag has a version. An entry notes the versions of its tags when it is written and is out of
 *   date as soon as one of them has moved on. That clears a part of the cache: one product, say.
 *
 * Both are read once per process; a process that lives long calls forget().
 */
class CacheVersions
{
    protected ?string $generation = null;

    /** @var array<string, int>|null */
    protected ?array $tags = null;

    /**
     * @param string $dir The folder the two files are in: beside the cache folder, not in it
     */
    public function __construct(protected string $dir)
    {
        $this->dir = rtrim($dir, '/');
    }

    /**
     * @return string '0' until the first purge
     */
    public function getGeneration(): string
    {
        if ($this->generation === null) {
            $file = $this->getGenerationFile();
            clearstatcache(true, $file);
            $stamp = is_file($file) ? trim((string) file_get_contents($file)) : '';
            $this->generation = ($stamp !== '') ? $stamp : '0';
        }

        return $this->generation;
    }

    /**
     * Starts a new generation. The tags start over with it: no entry of before is read again.
     *
     * @return bool False when the file could not be written; other processes then keep their entries
     */
    public function bumpGeneration(): bool
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0777, true);
        }

        $written = $this->writeFile($this->getGenerationFile(), str_replace('.', '', uniqid('', true)));
        if (is_file($this->getTagsFile())) {
            @unlink($this->getTagsFile());
        }

        $this->generation = null;
        $this->tags = null;

        return $written;
    }

    /**
     * @param list<string> $tags
     * @return array<string, int> The version of each tag now, to keep with an entry
     */
    public function getTagVersions(array $tags): array
    {
        $known = $this->getTags();
        $versions = [];

        foreach ($tags as $tag) {
            $versions[$tag] = $known[$tag] ?? 0;
        }

        return $versions;
    }

    /**
     * @param array<array-key, mixed> $versions What was kept with an entry
     * @return bool Whether none of the entry's tags has moved on since
     */
    public function isCurrent(array $versions): bool
    {
        $known = $this->getTags();

        foreach ($versions as $tag => $version) {
            if (($known[$tag] ?? 0) !== $version) {
                return false;
            }
        }

        return true;
    }

    /**
     * Moves tags on: every entry written with one of them is out of date from now.
     *
     * @param list<string> $tags
     */
    public function bumpTags(array $tags): bool
    {
        if ($tags === []) {
            return true;
        }

        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0777, true);
        }

        // One writer at a time: two processes moving different tags on must not lose one
        $lock = @fopen($this->getTagsFile() . '.lock', 'c');
        $locked = ($lock !== false) && flock($lock, LOCK_EX);

        $this->tags = null;
        $known = $this->getTags();

        foreach ($tags as $tag) {
            $known[$tag] = ($known[$tag] ?? 0) + 1;
        }

        $written = $this->writeFile($this->getTagsFile(), (string) json_encode($known));

        if ($lock !== false) {
            if ($locked) {
                flock($lock, LOCK_UN);
            }
            fclose($lock);
        }

        $this->tags = $written ? $known : null;

        return $written;
    }

    /**
     * Drops what this process has read of the files.
     */
    public function forget(): void
    {
        $this->generation = null;
        $this->tags = null;
    }

    /**
     * @return array<string, int>
     */
    protected function getTags(): array
    {
        if ($this->tags === null) {
            $this->tags = [];
            $file = $this->getTagsFile();
            clearstatcache(true, $file);
            $read = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

            foreach (is_array($read) ? $read : [] as $tag => $version) {
                if (is_int($version)) {
                    $this->tags[(string) $tag] = $version;
                }
            }
        }

        return $this->tags;
    }

    protected function getGenerationFile(): string
    {
        return $this->dir . '/configbox_cache_generation';
    }

    protected function getTagsFile(): string
    {
        return $this->dir . '/configbox_cache_tags';
    }

    protected function writeFile(string $file, string $content): bool
    {
        $temp = $file . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temp, $content) === false) {
            return false;
        }

        if (!@rename($temp, $file)) {
            @unlink($temp);
            return false;
        }

        return true;
    }
}
