<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The shape of a licence notice, and the dates in it as the reader writes them.
 */
class NoticeBuilder
{
    /**
     * @param string $level info | warning | danger
     * @param list<array{label: string, url: string, class: string}> $buttons A button without a link (no
     *        entitlement yet) is left out - unless it acts in the page (its class begins with `trigger-`)
     * @return array{key: string, level: string, title: string, text: string, buttons: list<array{label: string, url: string, class: string}>, addon: string}
     */
    public function make(string $key, string $level, string $title, string $text, array $buttons, string $addon = ''): array
    {
        $buttons = \array_values(\array_filter(
            $buttons,
            static fn (array $button): bool => $button['url'] !== '' || \strpos($button['class'], 'trigger-') === 0
        ));

        return ['key' => $key, 'level' => $level, 'title' => $title, 'text' => $text, 'buttons' => $buttons, 'addon' => $addon];
    }

    /**
     * @param string $date Y-m-d
     * @return string In the reader's date format; '' for no date
     */
    #[LegacyName('ConfigboxLicense::formatDate')]
    public function formatDate(string $date): string
    {
        return ($date === '') ? '' : Claims::text(KenedoTimeHelper::getFormattedOnly($date, 'date'));
    }

    /**
     * @return string In the reader's zone and date format; '-' for no time
     */
    #[LegacyName('ConfigboxLicense::formatTimestamp')]
    public function formatTimestamp(int $timestamp): string
    {
        return ($timestamp > 0) ? Claims::text(KenedoTimeHelper::getFormatted((string) $timestamp, 'date')) : '-';
    }
}
