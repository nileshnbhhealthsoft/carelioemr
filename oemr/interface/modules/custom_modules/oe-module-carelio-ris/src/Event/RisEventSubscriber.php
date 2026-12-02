<?php

namespace OpenEMR\Modules\CarelioRis\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio RIS (Radiology & PACS / OHIF) shortcut into OpenEMR's Encounter UI.
 */
class RisEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-ris/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_ris_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_ris_mod\',true);}});return false;}" class="btn btn-primary btn-sm" title="Open Carelio Radiology Worklist &amp; OHIF Viewer">'
           . '<i class="fa fa-x-ray fa-film mr-1"></i> Radiology (RIS)</a>'
           . '</div>';
    }
}
