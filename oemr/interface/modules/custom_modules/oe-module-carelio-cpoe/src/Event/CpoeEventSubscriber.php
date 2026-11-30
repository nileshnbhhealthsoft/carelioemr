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
        $url = htmlspecialchars($webRoot . '/interface/modules/custom_modules/oe-module-carelio-cpoe/index.php');
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $url . '" class="btn btn-info btn-sm" target="_blank" title="Open Carelio CPOE Order Sets &amp; Critical Alerts">'
           . '<i class="fa fa-list-ol mr-1"></i> CPOE Order Sets</a>'
           . '</div>';
    }
}
