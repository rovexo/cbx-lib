<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * How CBX gets into the host's database. CBX opens a connection of its own with it.
 *
 * TWO CONNECTIONS. What the host wrote in a transaction and has not committed is not there for CBX, and the other
 * way round. It matters where one piece of work writes on both sides: an account the host makes while CBX has a
 * transaction open stays when CBX takes its own part back. A host that wants one connection hands over its
 * own (SharedConnection).
 *
 * The prefix is read once, when CBX connects. A host that changes it while it runs (WordPress's switch_to_blog()) is
 * not supported.
 */
interface DatabaseAccess
{
    #[PlatformMethod('getDbConnectionData')]
    public function getDbConnectionData(): DatabaseCredentials;
}
