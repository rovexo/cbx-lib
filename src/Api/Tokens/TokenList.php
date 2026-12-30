<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The store's tokens as a list.
 */
class TokenList
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Every token, the newest first, WITHOUT the hashes: nothing needs them, and a list is what ends up in a
     * screenshot, a support ticket or a log.
     *
     * @return list<KenedoObject> id, name, scopes, created, expires, last_used, revoked - every value a text
     */
    #[LegacyName('ConfigboxApiTokenHelper::getTokens')]
    public function getAll(): array
    {
        $rows = $this->database->getRows(
            'SELECT `id`, `name`, `scopes`, `created`, `expires`, `last_used`, `revoked`
            FROM `#__cbx_api_tokens`
            ORDER BY `id` DESC'
        );

        return \array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $rows);
    }
}
