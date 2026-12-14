<?php

namespace OpenEMR\Modules\CarelioInv\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio INV (Ward Consumables & Hospital Stores) shortcut into OpenEMR's Encounter UI.
 */
class InvEventSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            EncounterFormsListRenderEvent::EVENT_SECTION_RENDER_PRE => ['onEncounterFormsListRenderPre', 10],
        ];
    }

    public function onEncounterFormsListRenderPre(EncounterFormsListRenderEvent $event): void
    {
        $webRoot = $GLOBALS['webroot'] ?? '/carelioemr/oemr';
        $pid = (int)($event->getPid() ?? 0);
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-inv/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_inv_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_inv_mod\',true);}});return false;}" class="btn btn-outline-secondary btn-sm" title="Open Carelio Ward Consumables &amp; Hospital Stores (INV)">'
           . '<i class="fa fa-boxes mr-1"></i> Ward Supplies (INV)</a>'
           . '</div>';
    }
}
