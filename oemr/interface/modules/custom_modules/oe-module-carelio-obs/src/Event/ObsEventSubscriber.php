<?php

namespace OpenEMR\Modules\CarelioObs\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio OBS (Maternity, Labor & Neonatal Care) shortcut into OpenEMR's Encounter UI.
 */
class ObsEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-obs/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_obs_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_obs_mod\',true);}});return false;}" class="btn btn-outline-info btn-sm" title="Open Carelio Maternity, Labor &amp; Neonatal Care (OBS)">'
           . '<i class="fa fa-baby mr-1"></i> Maternity (OBS)</a>'
           . '</div>';
    }
}
