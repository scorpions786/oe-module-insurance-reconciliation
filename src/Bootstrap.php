<?php

/**
 * Bootstrap listener registration for Insurance Reconciliation Report.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\InsuranceReconciliation;

use OpenEMR\Menu\MenuEvent;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    public const MODULE_INSTALLATION_PATH = '/interface/modules/custom_modules/oe-module-insurance-reconciliation';
    public const MODULE_NAME = 'oe-module-insurance-reconciliation';

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, $this->addMenuItem(...));
    }

    public function addMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'rep';
        $menuItem->menu_id = 'rep_insurance_reconciliation';
        $menuItem->label = xlt('Insurance Reconciliation');
        $menuItem->url = self::MODULE_INSTALLATION_PATH . '/public/index.php';
        $menuItem->children = [];
        $menuItem->acl_req = ['acct', 'rep'];
        $menuItem->global_req = [];

        foreach ($menu as $topLevel) {
            if (($topLevel->menu_id ?? '') === 'repimg' && !empty($topLevel->children)) {
                foreach ($topLevel->children as $child) {
                    if (($child->label ?? '') === 'Insurance') {
                        $child->children[] = $menuItem;
                        break 2;
                    }
                }
            }
        }

        $event->setMenu($menu);

        return $event;
    }
}
