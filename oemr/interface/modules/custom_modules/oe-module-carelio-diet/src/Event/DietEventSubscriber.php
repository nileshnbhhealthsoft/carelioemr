<?php

namespace OpenEMR\Modules\CarelioDiet\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio DIET (Dietary & Food Services) shortcut into OpenEMR's Encounter UI.
 */
class DietEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-diet/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_diet_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_diet_mod\',true);}});return false;}" class="btn btn-outline-success btn-sm" title="Open Carelio Dietary &amp; Kitchen Services (DIET)">'
           . '<i class="fa fa-utensils mr-1"></i> Diet &amp; Kitchen (DIET)</a>'
           . '</div>';
    }
}
