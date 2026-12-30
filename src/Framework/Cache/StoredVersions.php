<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

/**
 * The versions of the cache where the host brings the store (CacheStore): kept in that store instead of in files, so
 * that a purge or a save on one web server reaches the others.
 *
 * One entry holds the generation and the tags together. When it is gone - a cache server drops what it has no room
 * for - a new generation starts: which entries are out of date is not known any more, so none is used.
 */
class StoredVersions extends CacheVersions
{
    /** How long a process may hold the lock while it moves tags on */
    protected const LOCK_SECONDS = 5;

    /** How long the lock is waited for, at most. Without it the tags are moved on all the same */
    protected const WAIT_MILLISECONDS = 500;

    public function __construct(protected CacheStore $store, protected string $key)
    {
        parent::__construct('');
    }

    public function getGeneration(): string
    {
        $this->load();

        return (string) $this->generation;
    }

    public function bumpGeneration(): bool
    {
        return $this->keep($this->createGeneration(), []);
    }

    public function bumpTags(array $tags): bool
    {
        if ($tags === []) {
            return true;
        }

        $locked = $this->lock();

        try {
            // What the others have moved on meanwhile must not be lost
            $this->forget();
            $known = $this->getTags();

            foreach ($tags as $tag) {
                $known[$tag] = ($known[$tag] ?? 0) + 1;
            }

            return $this->keep($this->getGeneration(), $known);
        } finally {
            if ($locked) {
                $this->store->unlock($this->key);
            }
        }
    }

    protected function getTags(): array
    {
        $this->load();

        return $this->tags ?? [];
    }

    protected function load(): void
    {
        if ($this->generation !== null) {
            return;
        }

        $read = \json_decode($this->store->read($this->key) ?? '', true);
        $generation = \is_array($read) ? ($read['generation'] ?? null) : null;

        if (!\is_array($read) || !\is_string($generation) || $generation === '') {
            $this->keep($this->createGeneration(), []);

            return;
        }

        $this->generation = $generation;
        $this->tags = [];

        foreach (\is_array($read['tags'] ?? null) ? $read['tags'] : [] as $tag => $version) {
            if (\is_int($version)) {
                $this->tags[(string) $tag] = $version;
            }
        }
    }

    /**
     * @param array<string, int> $tags
     * @return bool Whether the other processes see it too
     */
    protected function keep(string $generation, array $tags): bool
    {
        $this->generation = $generation;
        $this->tags = $tags;

        return $this->store->write($this->key, (string) \json_encode(['generation' => $generation, 'tags' => (object) $tags]));
    }

    protected function createGeneration(): string
    {
        return \str_replace('.', '', \uniqid('', true));
    }

    protected function lock(): bool
    {
        $until = \microtime(true) + static::WAIT_MILLISECONDS / 1000;

        while (!$this->store->lock($this->key, static::LOCK_SECONDS)) {
            if (\microtime(true) >= $until) {
                return false;
            }

            \usleep(10000);
        }

        return true;
    }
}
