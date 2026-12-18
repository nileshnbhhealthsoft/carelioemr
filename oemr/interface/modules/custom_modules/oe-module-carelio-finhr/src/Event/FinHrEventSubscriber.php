<?php

namespace OpenEMR\Modules\CarelioFinHr\Event;

use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use OpenEMR\Modules\CarelioFinHr\Services\FinHrService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Integrates Carelio FIN/HR shortcut & Provider Licence Expiry Gate into OpenEMR's Encounter UI.
 */
class FinHrEventSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            EncounterFormsListRenderEvent::EVENT_SECTION_RENDER_PRE => ['onEncounterFormsListRenderPre', 5],
        ];
    }

    public function onEncounterFormsListRenderPre(EncounterFormsListRenderEvent $event): void
    {
        $userId = (int)($_SESSION['authUserID'] ?? 0);
        if ($userId > 0 && FinHrService::tableExists('hms_staff_credential')) {
            $check = FinHrService::checkProviderLicence($userId);
            if (!$check['valid']) {
                echo '<div class="alert alert-danger py-2 mb-2">'
                   . '<i class="fa fa-exclamation-triangle mr-1"></i><strong>Practitioner Licence Lapsed/Suspended (' . htmlspecialchars($check['registration_number']) . '):</strong> '
                   . 'Orders and clinical note signing are blocked under the Health Practitioners Act until renewed in <strong>FIN/HR</strong>.'
                   . '</div>';
            }
        }

        $webRoot = $GLOBALS['webroot'] ?? '/carelioemr/oemr';
        $url = $webRoot . '/interface/modules/custom_modules/oe-module-carelio-finhr/index.php';
        $safeUrl = htmlspecialchars($url);
        $jsUrl = htmlspecialchars(json_encode($url), ENT_QUOTES);
        echo '<div class="d-inline-block mb-2 mr-2">'
           . '<a href="' . $safeUrl . '" onclick="if(top && typeof top.navigateTab===\'function\'){top.navigateTab(' . $jsUrl . ',\'hms_finhr_mod\',function(){if(typeof top.activateTabByName===\'function\'){top.activateTabByName(\'hms_finhr_mod\',true);}});return false;}" class="btn btn-outline-primary btn-sm" title="Open Carelio Finance, Payroll &amp; Carelio ERP (FIN/HR)">'
           . '<i class="fa fa-coins mr-1"></i> Finance &amp; HR (FIN/HR)</a>'
           . '</div>';
    }
}
