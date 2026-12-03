<?php

namespace OpenEMR\Modules\CarelioPortal\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio PORTAL (Patient Portal, Telehealth & Surveys) shortcut into OpenEMR's Encounter UI.
 */
class PortalEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-portal/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_portal_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_portal_mod\',true);}});return false;}" class="btn btn-outline-info btn-sm" title="Open Carelio Patient Portal &amp; Telehealth (PORTAL)">'
           . '<i class="fa fa-laptop-medical mr-1"></i> Portal &amp; Telehealth (PORTAL)</a>'
           . '</div>';
    }
}
