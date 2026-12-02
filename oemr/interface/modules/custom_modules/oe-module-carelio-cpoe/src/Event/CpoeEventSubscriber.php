<?php

namespace OpenEMR\Modules\CarelioCpoe\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio CPOE Order Sets shortcut directly into OpenEMR's native Encounter UI.
 */
class CpoeEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-cpoe/index.php';
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_cpoe_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_cpoe_mod\',true);}});return false;}" class="btn btn-info btn-sm" title="Open Carelio CPOE Order Sets &amp; Critical Alerts">'
           . '<i class="fa fa-list-ol mr-1"></i> CPOE Order Sets</a>'
           . '</div>';
    }
}
