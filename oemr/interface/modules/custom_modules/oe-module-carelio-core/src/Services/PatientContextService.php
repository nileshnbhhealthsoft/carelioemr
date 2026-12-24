<?php

namespace OpenEMR\Modules\CarelioCore\Services;

/**
 * Shared OpenEMR active patient/encounter context resolver, scalable AJAX patient search,
 * and UI context banner for all Carelio HMS modules.
 */
class PatientContextService
{
    public static function isAllPatientsMode(): bool
    {
        return isset($_GET['all_patients']) && $_GET['all_patients'] === '1';
    }

    public static function resolvePid(): int
    {
        if (self::isAllPatientsMode()) {
            return 0;
        }
        $pid = (int)($_GET['pid'] ?? $_SESSION['pid'] ?? ($GLOBALS['pid'] ?? 0));
        return $pid > 0 ? $pid : 0;
    }

    public static function resolveEncounter(): int
    {
        if (self::isAllPatientsMode()) {
            return 0;
        }
        $enc = (int)($_GET['encounter'] ?? $_SESSION['encounter'] ?? ($GLOBALS['encounter'] ?? 0));
        return $enc > 0 ? $enc : 0;
    }

    public static function getPatientSummary(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $row = sqlQuery(
            "SELECT `pid`, `fname`, `lname`, `pubpid`, `DOB`, `sex`
             FROM `patient_data`
             WHERE `pid` = ?
             LIMIT 1",
            [$pid]
        );
        return $row ?: null;
    }

    public static function searchPatients(string $query, int $limit = 25): array
    {
        $limit = max(1, min(50, $limit));
        $q = trim($query);
        if ($q === '') {
            $res = sqlStatement(
                "SELECT `pid`, `fname`, `lname`, `pubpid`, `DOB`
                 FROM `patient_data`
                 ORDER BY `pid` DESC
                 LIMIT {$limit}"
            );
        } else {
            $like = '%' . $q . '%';
            $exactPid = ctype_digit($q) ? (int)$q : -1;
            $res = sqlStatement(
                "SELECT `pid`, `fname`, `lname`, `pubpid`, `DOB`
                 FROM `patient_data`
                 WHERE `fname` LIKE ?
                    OR `lname` LIKE ?
                    OR `pubpid` LIKE ?
                    OR CONCAT(`fname`, ' ', `lname`) LIKE ?
                    OR CONCAT(`lname`, ', ', `fname`) LIKE ?
                    OR `pid` = ?
                 ORDER BY `lname` ASC, `fname` ASC
                 LIMIT {$limit}",
                [$like, $like, $like, $like, $like, $exactPid]
            );
        }

        $items = [];
        while ($r = sqlFetchArray($res)) {
            $mrn = !empty($r['pubpid']) ? $r['pubpid'] : ('PID-' . $r['pid']);
            $dob = !empty($r['DOB']) ? (' | DOB: ' . $r['DOB']) : '';
            $items[] = [
                'pid' => (int)$r['pid'],
                'fname' => (string)$r['fname'],
                'lname' => (string)$r['lname'],
                'pubpid' => (string)($r['pubpid'] ?? ''),
                'DOB' => (string)($r['DOB'] ?? ''),
                'label' => trim($r['lname'] . ', ' . $r['fname']) . ' (' . $mrn . $dob . ')',
            ];
        }
        return $items;
    }

    public static function getPatientEncounters(int $pid, int $limit = 30): array
    {
        if ($pid <= 0) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $res = sqlStatement(
            "SELECT e.`encounter`, e.`pid`, e.`date`, e.`reason`, e.`class_code`, e.`facility`, p.`fname`, p.`lname`
             FROM `form_encounter` e
             LEFT JOIN `patient_data` p ON p.`pid` = e.`pid`
             WHERE e.`pid` = ?
             ORDER BY e.`date` DESC, e.`encounter` DESC
             LIMIT {$limit}",
            [$pid]
        );
        $items = [];
        while ($r = sqlFetchArray($res)) {
            $dateStr = substr((string)($r['date'] ?? ''), 0, 10);
            $reason = trim((string)($r['reason'] ?? ''));
            $cls = trim((string)($r['class_code'] ?? ''));
            $label = '#' . (int)$r['encounter']
                . ($dateStr !== '' ? ' (' . $dateStr . ')' : '')
                . ($cls !== '' ? ' [' . $cls . ']' : '')
                . ($reason !== '' ? ' - ' . $reason : '');
            $items[] = [
                'encounter' => (int)$r['encounter'],
                'pid' => (int)$r['pid'],
                'patient_name' => trim(($r['fname'] ?? '') . ' ' . ($r['lname'] ?? '')),
                'date' => $dateStr,
                'reason' => $reason,
                'label' => $label,
            ];
        }
        return $items;
    }

    /**
     * Returns only the active patient (if any) plus a small recent slice so forms
     * never render 10,000+ <option> elements on page load.
     */
    public static function getCompactPatientList(int $selectedPid = 0, int $limit = 25): array
    {
        $rows = [];
        $seen = [];
        if ($selectedPid > 0) {
            $active = self::getPatientSummary($selectedPid);
            if ($active) {
                $rows[] = $active;
                $seen[(int)$active['pid']] = true;
            }
        }
        $res = sqlStatement(
            "SELECT `pid`, `fname`, `lname`, `pubpid`, `DOB`, `sex`
             FROM `patient_data`
             ORDER BY `pid` DESC
             LIMIT " . (int)$limit
        );
        while ($r = sqlFetchArray($res)) {
            $p = (int)$r['pid'];
            if (!isset($seen[$p])) {
                $rows[] = $r;
                $seen[$p] = true;
            }
        }
        return $rows;
    }

    public static function renderContextBanner(int $selectedPid, int $selectedEncounter = 0): string
    {
        $patient = $selectedPid > 0 ? self::getPatientSummary($selectedPid) : null;
        $sessionPid = (int)($_SESSION['pid'] ?? ($GLOBALS['pid'] ?? 0));

        ob_start();
        ?>
        <div class="alert <?php echo $patient ? 'alert-primary' : 'alert-light border'; ?> d-flex flex-wrap justify-content-between align-items-center py-2 px-3 mb-3 shadow-sm" id="carelioPatientContextBar">
            <div class="d-flex align-items-center flex-wrap mr-3">
                <?php if ($patient): ?>
                    <i class="fa fa-user-circle fa-lg mr-2 text-primary"></i>
                    <div>
                        <strong>Active Patient:</strong>
                        <?php echo htmlspecialchars(trim($patient['fname'] . ' ' . $patient['lname'])); ?>
                        <span class="badge badge-primary ml-1"><?php echo htmlspecialchars(!empty($patient['pubpid']) ? $patient['pubpid'] : ('PID-' . $patient['pid'])); ?></span>
                        <?php if (!empty($patient['DOB'])): ?>
                            <small class="text-muted ml-2">DOB: <?php echo htmlspecialchars($patient['DOB']); ?></small>
                        <?php endif; ?>
                        <?php if ($selectedEncounter > 0): ?>
                            <span class="badge badge-info ml-2">Encounter #<?php echo (int)$selectedEncounter; ?></span>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <i class="fa fa-users mr-2 text-secondary"></i>
                    <span><strong>All Patients View</strong> <small class="text-muted ml-1">(Search below or select a patient in OpenEMR to filter)</small></span>
                <?php endif; ?>
            </div>
            <div class="d-flex align-items-center flex-wrap mt-2 mt-md-0" style="gap: 8px;">
                <div class="position-relative" style="min-width: 260px;">
                    <input type="text"
                           id="carelioGlobalPatientSearch"
                           class="form-control form-control-sm"
                           placeholder="Search patient (Name, MRN, PID)..."
                           autocomplete="off">
                    <div id="carelioGlobalPatientResults"
                         class="list-group position-absolute w-100 shadow-sm d-none"
                         style="z-index: 1060; max-height: 240px; overflow-y: auto; top: 100%; left: 0;"></div>
                </div>
                <?php if ($patient): ?>
                    <a href="?all_patients=1" class="btn btn-outline-secondary btn-sm">Show All Patients</a>
                <?php elseif ($sessionPid > 0): ?>
                    <a href="?pid=<?php echo $sessionPid; ?>" class="btn btn-outline-primary btn-sm">Filter to Open Patient (#<?php echo $sessionPid; ?>)</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function renderGlobalClientEnhancer(int $selectedPid, int $selectedEncounter = 0): string
    {
        $allMode = self::isAllPatientsMode();
        if ($selectedEncounter <= 0) {
            $selectedEncounter = self::resolveEncounter();
        }
        ob_start();
        ?>
        <script>
        (function () {
            if (window.__carelioPatientEnhancerLoaded) return;
            window.__carelioPatientEnhancerLoaded = true;

            var searchUrl = '../oe-module-carelio-core/patient_search.php';
            var currentPid = <?php echo (int)$selectedPid; ?>;
            var currentEncounter = <?php echo (int)$selectedEncounter; ?>;
            var allPatientsMode = <?php echo $allMode ? 'true' : 'false'; ?>;

            function fetchJson(url, cb) {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', url, true);
                xhr.onreadystatechange = function () {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        try {
                            cb(JSON.parse(xhr.responseText));
                        } catch (e) {
                            cb({});
                        }
                    }
                };
                xhr.send();
            }

            function fetchPatients(query, cb) {
                fetchJson(searchUrl + '?q=' + encodeURIComponent(query || ''), function (data) {
                    cb(data && data.items ? data.items : []);
                });
            }

            function fetchPatientEncounters(pid, cb) {
                if (!pid || pid <= 0) { cb([]); return; }
                fetchJson(searchUrl + '?encounters_for_pid=' + encodeURIComponent(String(pid)), function (data) {
                    cb(data && data.items ? data.items : []);
                });
            }

            function populateEncounterSelects(pid, scopeEl) {
                if (!pid || pid <= 0) return;
                var root = scopeEl || document;
                var encSelects = root.querySelectorAll('select[name="encounter"], select[name="encounter_id"]');
                var encInputs = root.querySelectorAll('input[name="encounter_id"][type="number"]');
                if (!encSelects.length && !encInputs.length) return;

                fetchPatientEncounters(pid, function (items) {
                    encSelects.forEach(function (es) {
                        es.innerHTML = '';
                        if (!items.length) {
                            var optEmpty = document.createElement('option');
                            optEmpty.value = '';
                            optEmpty.textContent = '-- No encounters for this patient --';
                            es.appendChild(optEmpty);
                            es.dispatchEvent(new Event('change', { bubbles: true }));
                            return;
                        }
                        var matched = false;
                        items.forEach(function (it, idx) {
                            var opt = document.createElement('option');
                            opt.value = String(it.encounter);
                            opt.textContent = it.label;
                            opt.setAttribute('data-pid', String(it.pid));
                            if ((currentEncounter > 0 && it.encounter === currentEncounter) || (currentEncounter <= 0 && idx === 0)) {
                                opt.selected = true;
                                matched = true;
                            }
                            es.appendChild(opt);
                        });
                        if (!matched && es.options.length > 0) {
                            es.options[0].selected = true;
                        }
                        es.dispatchEvent(new Event('change', { bubbles: true }));
                    });

                    if (items.length > 0) {
                        var preferred = (currentEncounter > 0) ? currentEncounter : items[0].encounter;
                        encInputs.forEach(function (inp) {
                            if (!inp.value) inp.value = String(preferred);
                        });
                    }
                });
            }

            // 1. Top Context Bar Patient Search
            var barInput = document.getElementById('carelioGlobalPatientSearch');
            var barResults = document.getElementById('carelioGlobalPatientResults');
            if (barInput && barResults) {
                var barTimer = null;
                barInput.addEventListener('input', function () {
                    clearTimeout(barTimer);
                    var q = barInput.value.trim();
                    if (q.length < 1) {
                        barResults.classList.add('d-none');
                        barResults.innerHTML = '';
                        return;
                    }
                    barTimer = setTimeout(function () {
                        fetchPatients(q, function (items) {
                            barResults.innerHTML = '';
                            if (!items.length) {
                                var empty = document.createElement('div');
                                empty.className = 'list-group-item list-group-item-light small text-muted py-2';
                                empty.textContent = 'No matching patients';
                                barResults.appendChild(empty);
                            } else {
                                items.forEach(function (it) {
                                    var a = document.createElement('a');
                                    a.href = '?pid=' + encodeURIComponent(it.pid);
                                    a.className = 'list-group-item list-group-item-action small py-2';
                                    a.textContent = it.label;
                                    barResults.appendChild(a);
                                });
                            }
                            barResults.classList.remove('d-none');
                        });
                    }, 220);
                });
                document.addEventListener('click', function (e) {
                    if (!barInput.contains(e.target) && !barResults.contains(e.target)) {
                        barResults.classList.add('d-none');
                    }
                });
            }

            // 2. Upgrade every <select name="pid"> / <select name="patient_id"> with live AJAX search
            function enhancePatientSelect(sel) {
                if (sel.dataset.carelioEnhanced) return;
                sel.dataset.carelioEnhanced = '1';

                var wrapper = document.createElement('div');
                wrapper.className = 'carelio-pid-search-wrap mb-1';
                var searchInput = document.createElement('input');
                searchInput.type = 'text';
                searchInput.className = 'form-control form-control-sm mb-1';
                searchInput.placeholder = 'Search patient (Name / MRN / PID)...';
                searchInput.autocomplete = 'off';

                sel.parentNode.insertBefore(wrapper, sel);
                wrapper.appendChild(searchInput);
                wrapper.appendChild(sel);

                if (currentPid > 0 && sel.value !== String(currentPid)) {
                    for (var i = 0; i < sel.options.length; i++) {
                        if (sel.options[i].value === String(currentPid)) {
                            sel.value = String(currentPid);
                            sel.dispatchEvent(new Event('change', { bubbles: true }));
                            break;
                        }
                    }
                }

                var timer = null;
                searchInput.addEventListener('input', function () {
                    clearTimeout(timer);
                    var q = searchInput.value.trim();
                    timer = setTimeout(function () {
                        fetchPatients(q, function (items) {
                            var prevVal = sel.value;
                            sel.innerHTML = '';
                            if (!items.length) {
                                var optNone = document.createElement('option');
                                optNone.value = '';
                                optNone.textContent = '-- No matching patient --';
                                sel.appendChild(optNone);
                                return;
                            }
                            items.forEach(function (it, idx) {
                                var opt = document.createElement('option');
                                opt.value = String(it.pid);
                                opt.textContent = it.label;
                                if ((prevVal && prevVal === String(it.pid)) || (idx === 0 && q !== '')) {
                                    opt.selected = true;
                                }
                                sel.appendChild(opt);
                            });
                            sel.dispatchEvent(new Event('change', { bubbles: true }));
                        });
                    }, 220);
                });
                sel.addEventListener('change', function () {
                    var chosenPid = parseInt(sel.value, 10) || 0;
                    if (chosenPid > 0) {
                        var formEl = sel.closest('form');
                        populateEncounterSelects(chosenPid, formEl || document);
                    }
                });
            }

            document.querySelectorAll('select[name="pid"], select[name="patient_id"]').forEach(enhancePatientSelect);

            if (currentPid > 0) {
                populateEncounterSelects(currentPid, document);
            }

            // 3. Auto-sync with OpenEMR parent patient session when switching back to this tab
            function getTopOpenEmrPid() {
                try {
                    if (window.top && window.top.app_view_model && window.top.app_view_model.application_data && window.top.app_view_model.application_data.patient) {
                        var pt = window.top.app_view_model.application_data.patient();
                        if (pt && typeof pt.pid === 'function') {
                            return parseInt(pt.pid(), 10) || 0;
                        }
                    }
                } catch (e) {}
                return 0;
            }

            function syncIfPatientChanged() {
                if (allPatientsMode) return;
                var topPid = getTopOpenEmrPid();
                if (topPid > 0 && topPid !== currentPid) {
                    var url = new URL(window.location.href);
                    url.searchParams.delete('all_patients');
                    url.searchParams.set('pid', String(topPid));
                    window.location.href = url.toString();
                }
            }

            window.addEventListener('focus', syncIfPatientChanged);
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) syncIfPatientChanged();
            });
        })();
        </script>
        <?php
        return ob_get_clean();
    }
}
