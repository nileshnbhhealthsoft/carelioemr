<?php

namespace OpenEMR\Modules\CarelioPhm\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio Inpatient Pharmacy & Controlled Substances (PHM) shortcut into OpenEMR's Encounter UI.
 */
class PharmacyEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-phm/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_phm_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_phm_mod\',true);}});return false;}" class="btn btn-secondary btn-sm" title="Open Carelio Pharmacy &amp; Drug Interaction Check">'
           . '<i class="fa fa-medkit mr-1"></i> Pharmacy &amp; Narcotics (PHM)</a>'
           . '</div>';
    }
}
