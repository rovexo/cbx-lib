<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The languages of the host: the one of this request and the ones the site has.
 *
 * A language is named by its tag: de-DE.
 */
interface Languages
{
    /**
     * @return string The language of this request; '' where the host names none at all
     */
    #[PlatformMethod('getLanguageTag')]
    public function getLanguageTag(): string;

    /**
     * The language the person sees the back office in, where that can differ from the website's
     * (WordPress: the person's profile; Magento: the admin's locale).
     *
     * @return string '' on the storefront, and where the back office follows the website
     */
    #[PlatformMethod('getBackOfficeLanguageTag')]
    public function getBackOfficeLanguageTag(): string;

    /**
     * The part of an address that stands for a language (/de/...).
     *
     * @param string|null $languageTag null for the request's language
     * @return string|null null where the host has no code for that language
     */
    #[PlatformMethod('getLanguageUrlCode')]
    public function getLanguageUrlCode(?string $languageTag = null): ?string;

    /**
     * @return array<string, object> The site's languages by their tag; each: tag, label, and urlCode where
     *         the host's addresses carry one
     */
    #[PlatformMethod('getLanguages')]
    public function getLanguages(): array;
}
