<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Session;

use KSession;

/**
 * When a new visitor's session starts.
 *
 * A request that came without the session's cookie gets a PENDING session: reading it gives the fallbacks, and
 * there is no row and no cookie. The first write makes it real. A page can render on a PROVISIONAL session
 * (beginProvisional() / endProvisional()): what it writes meanwhile is kept for the rest of the rendering and
 * forgotten afterwards, without a cookie and a row. The configurator page does that for a visitor without a
 * cookie, and its script then starts the configuration under one session with its first request: several
 * configurator pages a new visitor opens at the same instant no longer start a session each, of which the
 * browser keeps only the last cookie.
 *
 * This is the database session's own (`KSession`), like its cookie and its lock. A session that a host or a
 * store named in its place for the interface `Session` starts when it decides to: it is never pending and
 * never provisional.
 */
class SessionStart
{
    /**
     * @return bool Whether this request's session is one the browser does not know yet: the request came
     *              without the cookie and nothing was written so far
     */
    public function isPending(): bool
    {
        return (bool) KSession::isPending();
    }

    /**
     * Lets what follows write to a pending session without making it real. Nothing of this request makes a
     * cookie or a row any more, also what is written after endProvisional(). Does nothing for a session the
     * browser knows already.
     *
     * @return bool Whether the session is provisional now (call endProvisional() then)
     */
    public function beginProvisional(): bool
    {
        return (bool) KSession::beginProvisional();
    }

    /**
     * Forgets what was written since beginProvisional(): the rest of the request starts from an empty session
     * again. It stays provisional.
     */
    public function endProvisional(): void
    {
        KSession::endProvisional();
    }

    /**
     * @return bool Whether writes are kept for this request only
     */
    public function isProvisional(): bool
    {
        return (bool) KSession::isProvisional();
    }
}
