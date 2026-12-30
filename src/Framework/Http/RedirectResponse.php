<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Sends the visitor to another address, with a message for the next page if there is one.
 *
 * The message is not part of what goes over the wire: the host keeps it for the next page (Joomla's
 * message queue, a flash message elsewhere).
 */
class RedirectResponse extends Response
{
    public const MESSAGE = 'message';

    public const NOTICE = 'notice';

    public const ERROR = 'error';

    protected string $url;

    protected string $message;

    protected string $messageType;

    /**
     * @param int $status 303 unless said otherwise: after a form was posted, the browser asks for the next page with GET.
     *                    301 for an address that moved for good.
     * @param string $messageType 'message', 'notice' or 'error', as for the platform's sendSystemMessage()
     */
    public function __construct(string $url, int $status = 303, string $message = '', string $messageType = self::MESSAGE)
    {
        // An address from a template may come with its ampersands written out for HTML
        $this->url = \str_replace('&amp;', '&', $url);
        $this->message = $message;
        $this->messageType = $messageType;

        parent::__construct('', $status, ['Location' => $this->url]);
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * @return string '' for none
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    public function getMessageType(): string
    {
        return $this->messageType;
    }

    /**
     * @return $this
     */
    public function setMessage(string $message, string $messageType = self::MESSAGE): static
    {
        $this->message = $message;
        $this->messageType = $messageType;

        return $this;
    }
}
