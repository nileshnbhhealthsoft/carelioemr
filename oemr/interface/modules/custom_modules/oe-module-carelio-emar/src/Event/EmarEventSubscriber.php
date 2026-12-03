<?php

namespace OpenEMR\Modules\CarelioEmar\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio eMAR (Electronic Medication Administration Record) shortcut into OpenEMR's Encounter UI.
 */
class EmarEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-emar/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_emar_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_emar_mod\',true);}});return false;}" class="btn btn-outline-success btn-sm" title="Open Carelio Electronic Medication Administration Record (eMAR)">'
           . '<i class="fa fa-pills mr-1"></i> Med Admin (eMAR)</a>'
           . '</div>';
    }
}
