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
        $url = htmlspecialchars($webRoot . '/interface/modules/custom_modules/oe-module-carelio-phm/index.php' . ($pid > 0 ? '?pid=' . $pid : ''));
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $url . '" class="btn btn-secondary btn-sm" target="_blank" title="Open Carelio Pharmacy &amp; Drug Interaction Check">'
           . '<i class="fa fa-medkit mr-1"></i> Pharmacy &amp; Narcotics (PHM)</a>'
           . '</div>';
    }
}
