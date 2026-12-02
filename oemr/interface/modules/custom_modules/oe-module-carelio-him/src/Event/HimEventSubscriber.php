<?php

namespace OpenEMR\Modules\CarelioHim\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio HIM (Medical Records & Coding) shortcut into OpenEMR's Encounter UI.
 */
class HimEventSubscriber implements EventSubscriberInterface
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
        $enc = (int)($event->getEncounter() ?? 0);
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-him/index.php' . ($enc > 0 ? '?encounter=' . $enc : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_him_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_him_mod\',true);}});return false;}" class="btn btn-dark btn-sm" title="Open Carelio Medical Records, Coding &amp; Deficiency Tracker">'
           . '<i class="fa fa-folder-open mr-1"></i> Medical Records (HIM)</a>'
           . '</div>';
    }
}
