<?php

namespace OpenEMR\Modules\PrescriptionLookup;

use OpenEMR\Menu\MenuEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class Bootstrap
{
    private const MODULE_PATH = '/interface/modules/custom_modules/oe-module-prescription-lookup';

    public function __construct(private readonly EventDispatcherInterface $eventDispatcher)
    {
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, $this->addReportsMenuItem(...));
    }

    public function addReportsMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        foreach ($menu as $menuItem) {
            if (($menuItem->menu_id ?? '') !== 'repimg' && ($menuItem->label ?? '') !== 'Reports') {
                continue;
            }

            foreach ($menuItem->children ?? [] as $child) {
                if (($child->menu_id ?? '') === 'prescriptionlookup0') {
                    return $event;
                }
            }

            $menuItem->children[] = (object) [
                'requirement' => 0,
                'target' => 'rep',
                'menu_id' => 'prescriptionlookup0',
                'label' => xlt('Patient Detail Lookup'),
                'url' => self::MODULE_PATH . '/public/prescription_scan.php',
                'children' => [],
                'acl_req' => ['patients', 'med'],
                'global_req' => [],
            ];
            break;
        }

        $event->setMenu($menu);
        return $event;
    }
}