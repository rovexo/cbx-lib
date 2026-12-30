<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Api\Tokens\NewTokens;
use Rovexo\CbxCore\Api\Tokens\PresentedTokens;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;

/**
 * The key every command of this server runs with unless it is given another one. The installation makes it, or the
 * first command. It holds every permission until an administrator narrows it, and the API refuses it.
 */
class ServerKey
{
    public const NAME = 'Server key';

    /** The environment variable that names another key for a command */
    public const VARIABLE = 'CBX_KEY';

    public function __construct(
        protected Database $database,
        protected NewTokens $newTokens,
        protected PresentedTokens $presented,
        protected ServerKeyFile $file,
    ) {
    }

    /**
     * Whether a server key was ever made here. A lost one is never replaced by itself: that would undo a narrowed key.
     */
    public function wasMade(): bool
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_api_tokens` WHERE `kind` = :kind', ['kind' => KeyHolder::SERVER]) > 0;
    }

    /**
     * Makes the server key of an installation that never had one.
     *
     * @return bool Whether it was made now
     * @throws SystemException When the file cannot be written
     */
    public function makeFirst(): bool
    {
        if ($this->wasMade()) {
            return false;
        }

        $this->make();

        return true;
    }

    /**
     * A new server key with every permission; the old one stops working. For a lost file, a copied database, or a key
     * somebody saw.
     *
     * @return int The new key's id
     * @throws SystemException When the file cannot be written; the old key then stays
     */
    public function reset(): int
    {
        $id = $this->make();
        $this->database->run(
            'UPDATE `#__cbx_api_tokens` SET `revoked` = 1, `revoked_at` = :now, `revoked_by` = :by WHERE `kind` = :kind AND `revoked` = 0 AND `id` <> :id AND `name` = :name',
            ['now' => \gmdate('Y-m-d H:i:s'), 'by' => 'server', 'kind' => KeyHolder::SERVER, 'id' => $id, 'name' => self::NAME]
        );
        KLog::log('The server key was replaced on the command line; the new one is key ' . $id . '.', 'authorization');

        return $id;
    }

    /**
     * @param string $given The key from the environment variable; '' for none
     * @return Row|null The key's row; null when it does not work
     */
    public function find(string $given = ''): ?Row
    {
        $key = ($given !== '') ? $given : $this->file->read();

        return ($key === '') ? null : $this->presented->findOnServer($key);
    }

    /**
     * Notes that a command ran with a key, for "last used" in the list.
     */
    public function noteUse(int $keyId): void
    {
        $this->presented->touch($keyId);
    }

    /**
     * Whether a key is the one the commands of this server run with.
     */
    public function isInUse(int $keyId): bool
    {
        return $this->find()?->int('id') === $keyId;
    }

    /**
     * @throws SystemException
     */
    protected function make(): int
    {
        $made = $this->newTokens->mint(self::NAME, [], null, 0, null, new KeyHolder(KeyHolder::SERVER, 0, true));

        if (!$this->file->write($made['token'])) {
            $this->database->run('DELETE FROM `#__cbx_api_tokens` WHERE `id` = :id', ['id' => $made['id']]);

            throw new SystemException('The server key could not be written to ' . $this->file->getPath() . '. The user this command runs as needs the right to write there.');
        }

        $this->newTokens->recordMaker($made['id'], NewTokens::VIA_SYSTEM);

        return $made['id'];
    }
}
