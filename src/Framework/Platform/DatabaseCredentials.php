<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Where the database is and how to sign in to it.
 */
class DatabaseCredentials
{
    public function __construct(
        public readonly string $hostname,
        public readonly string $username,
        #[\SensitiveParameter]
        public readonly string $password,
        public readonly string $database,
        /** In front of every table's name: jos_ */
        public readonly string $prefix = '',
        public readonly ?int $port = null,
        public readonly ?string $socket = null,
        /** null: as the server and PHP agree on it, usually not encrypted */
        public readonly ?DatabaseTls $tls = null,
    ) {
    }

    /**
     * For a host that writes the port or the socket behind the host's name (localhost:3307, localhost:/tmp/mysql.sock).
     */
    public static function fromHostName(string $hostname, string $username, #[\SensitiveParameter] string $password, string $database, string $prefix = '', ?DatabaseTls $tls = null): self
    {
        [$name, $rest] = \explode(':', $hostname, 2) + [1 => ''];

        return new self($name, $username, $password, $database, $prefix, \ctype_digit($rest) ? (int) $rest : null, ($rest !== '' && !\ctype_digit($rest)) ? $rest : null, $tls);
    }

    /**
     * Not the password: what is dumped ends up in logs.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['password' => '***'] + \get_object_vars($this);
    }
}
