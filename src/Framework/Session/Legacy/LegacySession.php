<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Session\Legacy;

use KSession;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The component's own session, as it has always been: one row per visitor in `#__cbx_session`,
 * found again through the `cb_...` cookie, loaded on first use, and changes of requests that run side by
 * side merged key by key when they are stored. All of that is `KSession`'s doing; this class asks it.
 *
 * A class that stands in for this one and still wants the database session underneath takes this class
 * in its constructor: `KSession` knows when it is asked from inside the stand-in and answers itself.
 */
class LegacySession implements Session
{
    public function get(string $key, mixed $default = null, string $context = 'default'): mixed
    {
        return KSession::get($key, $default, $context);
    }

    public function set(string $key, mixed $value, string $context = 'default'): void
    {
        KSession::set($key, $value, $context);
    }

    public function delete(string $key, string $context = 'default'): void
    {
        KSession::delete($key, $context);
    }

    public function getContext(string $context = 'default'): array
    {
        $values = $this->getAll()[$context] ?? [];

        return \is_array($values) ? $values : [];
    }

    public function getAll(): array
    {
        $all = KSession::getProperties();

        return \is_array($all) ? $all : [];
    }

    public function reset(): void
    {
        KSession::reset();
    }

    public function getId(): string
    {
        return (string) KSession::getId();
    }

    public function store(): bool
    {
        return (bool) KSession::store();
    }

    public function terminate(): bool
    {
        return (bool) KSession::terminateSession();
    }

    public function close(): void
    {
        KSession::close();
    }
}
