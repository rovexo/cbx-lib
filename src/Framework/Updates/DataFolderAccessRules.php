<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Puts the web server's access rules into the `data/` folder - a second line of defence for the one folder that
 * is both reachable from outside and written to while the store runs.
 *
 * The folder has parts that are served and parts that are not, so this is no "deny everything" (that would hide
 * every product picture):
 *
 *   data/.htaccess               refuses PHP files in the WHOLE tree, serves the rest: an upload cannot be run
 *   data/customization/          refuses everything: PHP sources that the component loads, never a browser ...
 *   data/customization/assets/   ... EXCEPT its assets, which pages link (styles, scripts, pictures); PHP stays
 *                                refused by the rule of the whole tree
 *   data/store/private/          refuses everything (fonts of the PDF library, location databases, settings)
 *   data/customer/private/       refuses everything (private uploads, which controllers hand out)
 *
 * Apache only (`.htaccess`, in the 2.4 and the 2.2 way). nginx does not read these files; the rules for it are in
 * the operations guide. A file that is there is left alone, so an operator's own rules win; one that is missing is
 * written again on the next request. Checked with every update check, whatever the state of the updates is.
 */
class DataFolderAccessRules
{
    public function __construct(protected Paths $paths)
    {
    }

    #[LegacyName('ConfigboxUpdateHelper::ensureDataAccessRules')]
    public function ensure(): void
    {
        $dataDir = $this->paths->getComponentDir('com_configbox') . '/data';

        if (!\is_dir($dataDir)) {
            return;
        }

        foreach ($this->getRules($dataDir) as $file => $content) {
            if (\is_file($file) || !\is_dir(\dirname($file))) {
                continue;
            }

            // Tried, not asked first: is_writable() is wrong on some file servers, and a folder that can be written
            // has to get its file as it always did
            if (@\file_put_contents($file, $content) === false) {
                KLog::log('Could not write access rules file "' . $file . '". Check directory permissions.', 'warning');
            }
        }
    }

    /**
     * @return array<string, string> File => what it holds. The texts name the old method that wrote them: files
     *                               from before and from now are the same, byte for byte.
     */
    protected function getRules(string $dataDir): array
    {
        $denyPhp = "# ConfigBox: uploads may land in this tree - nothing in here may ever EXECUTE.\n"
            . "# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
            . "<FilesMatch \"\\.(?i:php|phtml|phar|php[0-9])(\\.|$)\">\n"
            . "\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n"
            . "\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n"
            . "</FilesMatch>\n";

        $denyAll = "# ConfigBox: this directory is never served directly.\n"
            . "# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
            . "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";

        $grantExceptPhp = "# ConfigBox: served assets - re-grants what the parent directory denies. PHP stays denied\n"
            . "# via the tree-wide FilesMatch rule in data/.htaccess.\n"
            . "# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
            . "<IfModule mod_authz_core.c>\n\tRequire all granted\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tAllow from all\n</IfModule>\n";

        return [
            $dataDir . '/.htaccess' => $denyPhp,
            $dataDir . '/customization/.htaccess' => $denyAll,
            $dataDir . '/customization/assets/.htaccess' => $grantExceptPhp,
            $dataDir . '/store/private/.htaccess' => $denyAll,
            $dataDir . '/customer/private/.htaccess' => $denyAll,
        ];
    }
}
