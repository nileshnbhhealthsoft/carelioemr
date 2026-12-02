<?php

namespace OpenEMR\Modules\CarelioBill\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio Hospital Billing (BILL) shortcut into OpenEMR's native Encounter UI.
 */
class BillingEventSubscriber implements EventSubscriberInterface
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
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-bill/index.php' . ($enc > 0 ? '?encounter=' . $enc : '');
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_bill_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_bill_mod\',true);}});return false;}" class="btn btn-success btn-sm" title="Open Carelio Hospital Billing &amp; Packages">'
           . '<i class="fa fa-money mr-1"></i> Hospital Billing (BILL)</a>'
           . '</div>';
    }
}
