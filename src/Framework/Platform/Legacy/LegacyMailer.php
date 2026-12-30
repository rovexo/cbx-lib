<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\Mailer;

/**
 * Mail as the platform object from before the interfaces sends it.
 */
class LegacyMailer implements Mailer
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getMailerFromName(): string
    {
        return $this->platform->string('getMailerFromName');
    }

    public function getMailerFromEmail(): string
    {
        return $this->platform->string('getMailerFromEmail');
    }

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
    ): bool {
        $response = $this->platform->call('sendEmail', $from, $fromName, $recipient, $subject, $body, $isHtml, $cc, $bcc, $attachmentPath);

        // Joomla's older mailer answers with an exception object where it failed
        return $response === true || (\is_scalar($response) && (bool) $response);
    }
}
