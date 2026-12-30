<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Sending mail the host's way, and the sender the host names.
 */
interface Mailer
{
    /**
     * @return string The sender's name the host is set up with; '' where it names none
     */
    #[PlatformMethod('getMailerFromName')]
    public function getMailerFromName(): string;

    /**
     * @return string The sender's address the host is set up with; '' where it names none
     */
    #[PlatformMethod('getMailerFromEmail')]
    public function getMailerFromEmail(): string;

    /**
     * Sends one mail.
     *
     * @param string|list<string> $recipient One address or several
     * @param string|list<string>|null $cc
     * @param string|list<string>|null $bcc
     * @param string|list<string>|null $attachmentPath One file or several, as full paths
     * @return bool Whether the host took the mail for sending
     */
    #[PlatformMethod('sendEmail')]
    public function sendEmail(
        string $from,
        string $fromName,
        string|array $recipient,
        string $subject,
        string $body,
        bool $isHtml = false,
        string|array|null $cc = null,
        string|array|null $bcc = null,
        string|array|null $attachmentPath = null,
    ): bool;
}
