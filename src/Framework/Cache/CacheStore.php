<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

/**
 * Where the cache keeps its entries: shared memory, files, a cache server.
 *
 * A store keeps texts under keys and knows nothing about what they mean. Keys are made of letters,
 * digits and `. _ - @`; a dot separates levels (the file store makes folders of them). A store that takes no `@` or
 * no long keys keeps an entry under a hash of its key.
 *
 * Entries may end by themselves, and a store may drop them when it needs the room: they are built again.
 *
 * A store of your own, for several web servers or a disk that does not last: a host binds its class to this interface,
 * a store puts `CbxCustom\Framework\Cache\CacheStore` into the customization folder's `src/`. It keeps what lasts, in
 * the place of the files; shared memory (APCu) stays in front of it where there is some.
 */
interface CacheStore
{
    /**
     * @return string|null Null when there is no entry
     */
    public function read(string $key): ?string;

    /**
     * @return bool False when the entry could not be kept; the cache then works without it
     */
    public function write(string $key, string $data): bool;

    public function has(string $key): bool;

    public function delete(string $key): void;

    /**
     * Makes room: every entry under `$parent.` except those under `$parent.$keep.` is of no use any more. Nobody
     * asks for them again, because a purge puts a new generation into the keys. So a store that cannot find its
     * entries by the start of their keys does nothing here and gives its entries a lifetime. An empty $parent
     * means the whole store: only for a store that is this installation's alone.
     */
    public function deleteAllBut(string $parent, string $keep): void;

    /**
     * Takes a lock that nobody else holds. Locks and entries do not meet: a lock can have the key of an entry.
     * Exactly one may get it, also when two ask at the same moment: a save moves the versions on under it, and without it
     * one of two saves could be lost for the cache. Looking first and writing then is not enough.
     *
     * @param int $seconds After that long a lock that was never released counts as free
     * @return bool False when somebody else holds it
     */
    public function lock(string $key, int $seconds): bool;

    public function unlock(string $key): void;
}
