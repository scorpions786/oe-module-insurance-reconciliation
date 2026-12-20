<?php

/**
 * Laminas Module Manager action listener for Insurance Reconciliation Report.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Core\AbstractModuleActionListener;

class ModuleManagerListener extends AbstractModuleActionListener
{
    public function __construct()
    {
        parent::__construct();
    }

    public function moduleManagerAction($methodName, $modId, string $currentActionStatus = 'Success'): string
    {
        if (method_exists(self::class, $methodName)) {
            return (string)self::$methodName($modId, $currentActionStatus);
        }

        return $currentActionStatus;
    }

    public static function getModuleNamespace(): string
    {
        return 'OpenEMR\\Modules\\InsuranceReconciliation\\';
    }

    public static function initListenerSelf(): ModuleManagerListener
    {
        return new self();
    }

    private function install($modId, $currentActionStatus): string
    {
        self::setModuleState($modId, '0', '1');
        return $currentActionStatus;
    }

    private function enable($modId, $currentActionStatus): string
    {
        self::setModuleState($modId, '1', '0');
        return $currentActionStatus;
    }

    private function disable($modId, $currentActionStatus): string
    {
        self::setModuleState($modId, '0', '1');
        return $currentActionStatus;
    }

    private static function setModuleState(int|string $modId, int|string $flag, int|string $flagUi): void
    {
        QueryUtils::querySingleRow(
            'UPDATE `modules` SET `mod_active` = ?, `mod_ui_active` = ? WHERE `mod_id` = ? OR `mod_directory` = ?',
            [$flag, $flagUi, $modId, $modId]
        );
    }
}
