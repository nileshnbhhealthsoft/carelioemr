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
        $url = htmlspecialchars($webRoot . '/interface/modules/custom_modules/oe-module-carelio-bill/index.php' . ($enc > 0 ? '?encounter=' . $enc : ''));
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $url . '" class="btn btn-success btn-sm" target="_blank" title="Open Carelio Hospital Billing &amp; Packages">'
           . '<i class="fa fa-money mr-1"></i> Hospital Billing (BILL)</a>'
           . '</div>';
    }
}
