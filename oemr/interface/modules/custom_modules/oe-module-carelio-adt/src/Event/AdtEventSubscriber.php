<?php

namespace OpenEMR\Modules\CarelioAdt\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio ADT (Bed Management & Movements) shortcut into OpenEMR's Encounter UI.
 */
class AdtEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-adt/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_adt_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_adt_mod\',true);}});return false;}" class="btn btn-outline-dark btn-sm" title="Open Carelio Bed Management &amp; Movements (ADT)">'
           . '<i class="fa fa-bed mr-1"></i> Bed &amp; ADT (ADT)</a>'
           . '</div>';
    }
}
