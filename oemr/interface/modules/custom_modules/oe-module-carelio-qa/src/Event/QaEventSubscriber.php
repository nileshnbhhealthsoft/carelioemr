<?php

namespace OpenEMR\Modules\CarelioQa\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio QA (Quality, Incidents & Infection Control) shortcut into OpenEMR's Encounter UI.
 */
class QaEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-qa/index.php' . ($pid > 0 ? '?pid=' . $pid : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_qa_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_qa_mod\',true);}});return false;}" class="btn btn-outline-warning btn-sm" title="Open Carelio Quality, Incidents &amp; Infection Control (QA)">'
           . '<i class="fa fa-shield-virus mr-1"></i> Quality &amp; QA (QA)</a>'
           . '</div>';
    }
}
