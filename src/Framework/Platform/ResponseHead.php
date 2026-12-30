<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The status and the headers of the answer, where the host keeps them until it sends it.
 *
 * CBX asks for it outside of a task only. What a task says goes on its response, and the host's delivery
 * (Http\ResponseDelivery) takes it from there.
 */
interface ResponseHead
{
    #[PlatformMethod('setResponseStatus')]
    public function setResponseStatus(int $status): void;

    #[PlatformMethod('setResponseHeader')]
    public function setResponseHeader(string $name, string $value): void;

    /**
     * @param string $mimeType application/json, with a charset where it needs one
     */
    #[PlatformMethod('setDocumentMimeType')]
    public function setDocumentMimeType(string $mimeType): void;

    /**
     * The page is the visitor's own (a cart, a customer group's prices): no cache may keep it for others.
     */
    #[PlatformMethod('markResponsePrivate')]
    public function markResponsePrivate(): void;
}
