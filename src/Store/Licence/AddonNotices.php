<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * The notices about one add-on (spec §10.1 to §10.4): a preview that runs, an add-on that ends with the licence
 * term, a preview that ended, and the "not part of your licence" card. Back office only.
 */
class AddonNotices
{
    public function __construct(
        protected AddonNames $names,
        protected EntitlementAddons $entitlementAddons,
        protected NoticeBuilder $builder,
        protected LicenceLinks $links,
        protected AddonHistory $history,
        protected Database $database,
        protected LicenceClock $clock
    ) {
    }

    /**
     * Preview running, add-on ending at term end, preview ended.
     *
     * @return list<array{key: string, level: string, title: string, text: string, buttons: list<array{label: string, url: string, class: string}>, addon: string}>
     */
    public function getFor(string $addon): array
    {
        $notices = [];
        $name = $this->names->getName($addon);
        $item = $this->entitlementAddons->get($addon);

        if ($item !== null && $this->entitlementAddons->areOn()) {
            if ($item['source'] === 'preview' && $item['daysLeft'] !== null) {
                $days = $item['daysLeft'];

                if ($days <= 0) {
                    $title = KText::_('LICENCE_NOTICE_PREVIEW_LAST_DAY', 'You are trying {addon} – last day today.');
                } elseif ($days === 1) {
                    $title = KText::_('LICENCE_NOTICE_PREVIEW_ONE_DAY', 'You are trying {addon} – 1 day left.');
                } else {
                    $title = KText::_('LICENCE_NOTICE_PREVIEW_DAYS', 'You are trying {addon} – {days} days left.');
                }

                $notices[] = $this->builder->make(
                    'preview_running_' . $addon,
                    'info',
                    \str_replace(['{addon}', '{days}'], [$name, (string) $days], $title),
                    \str_replace('{date}', $this->builder->formatDate($item['endsAt']), KText::_('LICENCE_NOTICE_PREVIEW_TEXT', 'The preview ends on {date}. Keep it to go on without interruption.')),
                    [['label' => KText::_('LICENCE_BUTTON_KEEP_IT', 'Keep it'), 'url' => $this->links->getOrderUrl($addon, 'order'), 'class' => 'cb-licence-keep-it']],
                    $addon
                );
            } elseif ($item['endsAtTermEnd'] && $item['daysLeft'] !== null && $item['daysLeft'] <= LicenceState::ENDING_NOTICE_DAYS) {
                $text = KText::_('LICENCE_NOTICE_ADDON_ENDING_TEXT', 'It works as usual until then. Afterwards its screens are hidden and your data is kept.');

                if ($addon === Addons::AI) {
                    if ($this->customersUseAi()) {
                        $text .= ' ' . KText::_('LICENCE_NOTICE_ADDON_ENDING_CUSTOMERS', 'Your customers’ purchasing systems and API keys stop working with it – tell them in time.');
                    }

                    if ($this->storeUsesApi()) {
                        $text .= ' ' . KText::_('LICENCE_NOTICE_ADDON_ENDING_CONNECTIONS', 'Your own connections to other systems (API keys and webhooks, for example an ERP sync) stop working with it.');
                    }
                }

                $notices[] = $this->builder->make(
                    'addon_ending_' . $addon,
                    'warning',
                    \str_replace(['{addon}', '{date}'], [$name, $this->builder->formatDate($item['endsAt'])], KText::_('LICENCE_NOTICE_ADDON_ENDING_TITLE', '{addon} ends with your licence term on {date}.')),
                    $text,
                    [['label' => \str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_KEEP_ADDON', 'Keep {addon}')), 'url' => $this->links->getOrderUrl($addon, 'order'), 'class' => '']],
                    $addon
                );
            }

            return $notices;
        }

        $ended = $this->history->getEnded();

        if (
            isset($ended[$addon]) && Claims::at($ended, $addon, 'source') === 'preview'
            && ($this->clock->now() - Claims::int(Claims::at($ended, $addon, 'at'))) <= LicenceState::ENDING_NOTICE_DAYS * 86400
        ) {
            $notices[] = $this->builder->make(
                'preview_ended_' . $addon,
                'info',
                \str_replace('{addon}', $name, KText::_('LICENCE_NOTICE_PREVIEW_ENDED_TITLE', 'Your preview of {addon} has ended.')),
                KText::_('LICENCE_NOTICE_PREVIEW_ENDED_TEXT', 'Its screens are hidden again. Everything you set up is kept and is back as soon as you order it.'),
                [['label' => \str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')), 'url' => $this->links->getOrderUrl($addon, 'order'), 'class' => '']],
                $addon
            );
        }

        return $notices;
    }

    /**
     * The "not part of your licence" card of an add-on (spec §10.1) - in place of its screens, its settings
     * groups and in the setup assistant.
     *
     * @return array{key: string, level: string, title: string, text: string, buttons: list<array{label: string, url: string, class: string}>, addon: string}
     */
    #[LegacyName('ConfigboxLicense::getNotLicensedNotice')]
    public function getNotLicensed(string $addon): array
    {
        $name = $this->names->getName($addon);
        $buttons = [];

        $buttons[] = ['label' => \str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')), 'url' => $this->links->getOrderUrl($addon, 'order'), 'class' => 'cb-licence-order'];

        $canPreview = $this->links->canPreview($addon);

        if ($canPreview) {
            $buttons[] = ['label' => KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks'), 'url' => $this->links->getOrderUrl($addon, 'preview'), 'class' => 'cb-licence-try-free'];
        }

        return $this->builder->make(
            'not_licensed_' . $addon,
            'info',
            \str_replace('{addon}', $name, KText::_('LICENCE_NOTICE_NOT_LICENSED_TITLE', '{addon} is not part of your CBX licence')),
            $canPreview
                ? KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT_PREVIEW', 'Add it to your licence to use it here. You can also try it free for 4 weeks.')
                : KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT', 'Add it to your licence to use it here.'),
            $buttons,
            $addon
        );
    }

    /**
     * @return bool Whether customers use what `ai` gives them: PunchOut accounts or customer API keys. False
     *              where the table cannot be asked
     */
    protected function customersUseAi(): bool
    {
        try {
            return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_api_tokens` WHERE `revoked_at` IS NULL AND `cb_user_id` > 0') > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return bool Whether the store itself uses the API or webhooks. False where the table cannot be asked
     */
    protected function storeUsesApi(): bool
    {
        try {
            return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_api_tokens` WHERE `revoked_at` IS NULL AND (`cb_user_id` IS NULL OR `cb_user_id` = 0)') > 0;
        } catch (Throwable) {
            return false;
        }
    }
}
