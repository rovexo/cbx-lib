<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Session;

/**
 * What ConfigBox remembers about a visitor between requests: who is signed in, the cart, the currency,
 * the configuration being worked on.
 *
 * Values are kept by key, in contexts: a context is a group of keys of one part of the component
 * (`com_configbox`, `default` ...), so that two parts can use the same key.
 *
 * The session of the request is `Cbx::get(Session::class)`; a service takes it in its constructor. Unless
 * a host or a store named another one, it is the component's database session (Legacy\LegacySession),
 * and `KSession` reads and writes the same one.
 *
 * WHEN IT IS STORED. Changes are kept in memory while the request runs. `store()` writes them; whoever
 * ends the request calls it (or `close()`). The database session also stores itself when PHP shuts down,
 * as it always has, so a web request that calls neither loses nothing.
 */
interface Session
{
    /**
     * @param mixed $default What to give when there is no value for the key (or the value is NULL)
     */
    public function get(string $key, mixed $default = null, string $context = 'default'): mixed;

    /**
     * @param mixed $value Anything that can be serialized
     */
    public function set(string $key, mixed $value, string $context = 'default'): void;

    public function delete(string $key, string $context = 'default'): void;

    /**
     * @return array<array-key, mixed> The values of one context by key; empty when it has none
     */
    public function getContext(string $context = 'default'): array;

    /**
     * @return array<array-key, mixed> Everything: context => [key => value]
     */
    public function getAll(): array;

    /**
     * Drops every value this request knows of. The session stays the visitor's.
     */
    public function reset(): void;

    /**
     * @return string What names the session (the value of its cookie); '' when there is none
     */
    public function getId(): string;

    /**
     * Writes what this request changed, now. The request can go on using the session afterwards. Calling
     * it again, or the session storing itself at the end anyway, writes only what changed since.
     *
     * @return bool False when storing failed (the reason is logged)
     */
    public function store(): bool;

    /**
     * Ends the visitor's session, for this request as well: sign-out. The next use starts a new one.
     *
     * @return bool False when it could not be removed
     */
    public function terminate(): bool;

    /**
     * Ends this request's use of the session: stores what changed and lets go of the visitor, so that the
     * next request the same process serves starts with its own visitor's session. The session itself
     * stays. For whoever ends a request in a process that lives on (a queue worker, an application
     * server); a web request that ends with its process does not need it.
     */
    public function close(): void;
}
