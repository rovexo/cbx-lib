<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KText;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Calculations written as PHP: the server runs them for every price. So changing one needs the permission PHP code
 * beside the catalog's, whichever way it comes in - the form, a product package, a tool. What is already stored may be
 * saved again and copied, so that somebody without it can still change the name of such a calculation.
 */
class PhpCode
{
    public const PERMISSION = 'code:manage';

    public function __construct(protected AccessCheck $access, protected Permissions $permissions, protected Database $database)
    {
    }

    public function mayWrite(): bool
    {
        return $this->access->may(self::PERMISSION);
    }

    /**
     * Whether whoever acts may store this code for a calculation.
     *
     * @param int $calculationId 0 for a new one
     */
    public function mayStore(int $calculationId, string $code): bool
    {
        if (\trim($code) === '' || $this->mayWrite()) {
            return true;
        }

        $stored = ($calculationId > 0) ? $this->database->getValue('SELECT `code` FROM `#__cbx_calculation_codes` WHERE `id` = :id', ['id' => $calculationId]) : null;

        // A form sends its line breaks as CR LF
        return \is_string($stored) && self::normalise($stored) === self::normalise($code);
    }

    public function getRefusal(): string
    {
        return \sprintf(
            KText::_('PERMISSION_CODE_NEEDED', 'This calculation is PHP that runs on the server. To change it, you need the permission “%s” as well. Ask an administrator of this site if you need it.'),
            $this->permissions->getLabel(self::PERMISSION)
        );
    }

    public function getPackageRefusal(): string
    {
        return \sprintf(
            KText::_('PERMISSION_CODE_NEEDED_PACKAGE', 'This package contains calculations written as PHP. To import it, you need the permission “%s” as well. Ask an administrator of this site if you need it.'),
            $this->permissions->getLabel(self::PERMISSION)
        );
    }

    protected static function normalise(string $code): string
    {
        return \trim(\str_replace("\r\n", "\n", $code));
    }
}
