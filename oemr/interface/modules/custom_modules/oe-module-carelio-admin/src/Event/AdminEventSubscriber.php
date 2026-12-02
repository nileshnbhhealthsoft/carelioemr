<?php

namespace OpenEMR\Modules\CarelioAdmin\Event;

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Events\Encounter\EncounterFormsListRenderEvent;
use OpenEMR\Events\PatientDemographics\ViewEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Enforces Carelio 5-Tier Sensitivity & Live Break-Glass Prompt when opening
 * a restricted patient's chart or encounter in OpenEMR.
 */
class AdminEventSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            ViewEvent::EVENT_HANDLE => ['onPatientDemographicsView', 100],
            EncounterFormsListRenderEvent::EVENT_SECTION_RENDER_PRE => ['onEncounterFormsRenderPre', 100],
        ];
    }

    private static function getRestriction(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $row = sqlQuery(
            "SELECT * FROM `hms_restricted_record`
             WHERE `record_type` = 'patient' AND `record_id` = ?
             ORDER BY `id` DESC LIMIT 1",
            [$pid]
        );
        if (!$row || ($row['sensitivity_level'] ?? 'normal') === 'normal') {
            return null;
        }
        return $row;
    }

    private static function isAuthorizedWithoutBreakGlass(int $pid): bool
    {
        if (AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice')) {
            return true;
        }
        return !empty($_SESSION['carelio_breakglass_unlocked'][$pid]);
    }

    private static function renderBreakGlassGate(int $pid, ?int $encounter, array $restriction, string $returnUrl): void
    {
        $webRoot = $GLOBALS['webroot'] ?? '/carelioemr/oemr';
        $actionUrl = htmlspecialchars($webRoot . '/interface/modules/custom_modules/oe-module-carelio-admin/breakglass_gate.php');
        $tier = strtoupper(str_replace('_', ' ', (string)$restriction['sensitivity_level']));
        $reasonNote = htmlspecialchars((string)($restriction['reason'] ?? 'Restricted patient chart'));
        echo '<div class="container mt-4" style="max-width: 620px;">'
           . '<div class="card border-danger shadow">'
           . '<div class="card-header bg-danger text-white">'
           . '<h5 class="mb-0"><i class="fa fa-lock mr-2"></i>Restricted Patient Chart &mdash; ' . htmlspecialchars($tier) . '</h5>'
           . '</div>'
           . '<div class="card-body">'
           . '<p class="mb-2"><strong>Access Blocked:</strong> This patient record is protected under Carelio 5-Tier Privacy (<code>' . htmlspecialchars($restriction['sensitivity_level']) . '</code>).</p>'
           . '<p class="text-muted small mb-3">Restriction note: ' . $reasonNote . '</p>'
           . '<form method="POST" action="' . $actionUrl . '">'
           . '<input type="hidden" name="pid" value="' . $pid . '">'
           . '<input type="hidden" name="encounter" value="' . (int)($encounter ?? 0) . '">'
           . '<input type="hidden" name="sensitivity_level" value="' . htmlspecialchars($restriction['sensitivity_level']) . '">'
           . '<input type="hidden" name="return_url" value="' . htmlspecialchars($returnUrl) . '">'
           . '<div class="form-group">'
           . '<label><strong>Emergency Clinical Reason (Break-Glass Override) *</strong></label>'
           . '<textarea name="reason" class="form-control" rows="3" required placeholder="State the clinical emergency requiring immediate access (logged for 24-hour Privacy Officer audit)..."></textarea>'
           . '</div>'
           . '<button type="submit" class="btn btn-danger btn-block"><i class="fa fa-unlock-alt mr-1"></i> Break-Glass &amp; Open Chart (24-Hr Audit Logged)</button>'
           . '</form>'
           . '</div></div></div></body></html>';
        exit();
    }

    public function onPatientDemographicsView(ViewEvent $event): void
    {
        $pid = (int)$event->getPid();
        $restriction = self::getRestriction($pid);
        if (!$restriction || self::isAuthorizedWithoutBreakGlass($pid)) {
            return;
        }
        $returnUrl = $_SERVER['REQUEST_URI'] ?? (($GLOBALS['webroot'] ?? '/carelioemr/oemr') . '/interface/patient_file/summary/demographics.php?set_pid=' . $pid);
        self::renderBreakGlassGate($pid, null, $restriction, $returnUrl);
    }

    public function onEncounterFormsRenderPre(EncounterFormsListRenderEvent $event): void
    {
        $pid = (int)($event->getPid() ?? ($_SESSION['pid'] ?? 0));
        $restriction = self::getRestriction($pid);
        if (!$restriction || self::isAuthorizedWithoutBreakGlass($pid)) {
            return;
        }
        $returnUrl = $_SERVER['REQUEST_URI'] ?? (($GLOBALS['webroot'] ?? '/carelioemr/oemr') . '/interface/patient_file/encounter/forms.php');
        self::renderBreakGlassGate($pid, (int)($event->getEncounter() ?? 0), $restriction, $returnUrl);
    }
}
