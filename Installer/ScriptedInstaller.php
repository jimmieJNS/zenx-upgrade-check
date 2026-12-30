<?php

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        if (!zen_page_key_exists('zenxUpgradeCheck')) {
            zen_register_admin_page('zenxUpgradeCheck', 'BOX_TOOLS_ZENX_UPGRADE_CHECK',
                'FILENAME_ZENX_UPGRADE_CHECK', '', 'tools', 'Y');
        }
        return true;
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages('zenxUpgradeCheck');
        return true;
    }
}
