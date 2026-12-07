<ul class="nav nav-tabs mb-4" id="obsTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#obs-tab-anc" role="tab"><i class="fa fa-female mr-1"></i>Pregnancy &amp; Antenatal Visits</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#obs-tab-labor" role="tab"><i class="fa fa-heartbeat mr-1"></i>Labor Partogram &amp; Delivery</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#obs-tab-nb" role="tab"><i class="fa fa-baby mr-1"></i>Newborn, APGAR &amp; Birth Notification</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#obs-tab-rpt" role="tab"><i class="fa fa-chart-bar mr-1"></i>OBS Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Pregnancy & Antenatal Visits -->
    <div class="tab-pane fade show active" id="obs-tab-anc" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1"></i>Register Pregnancy Episode (<code>hms_pregnancy</code>)</div>
                    <div class="card-body">
                        <form id="obsPregForm">
                            <div class="mb-2"><label class="small">Mother Patient *</label>
                                <select name="mother_pid" class="form-control form-control-sm" required>
                                    <option value="">-- Select Mother --</option>
                                    <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Gravida</label><input type="number" name="gravida" class="form-control form-control-sm" value="1" min="1"></div>
                                <div class="col-md-4 mb-2"><label class="small">Para</label><input type="number" name="para" class="form-control form-control-sm" value="0" min="0"></div>
                                <div class="col-md-4 mb-2"><label class="small">Risk</label><select name="risk_status" class="form-control form-control-sm"><option>LOW</option><option>HIGH</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">LMP Date</label><input type="date" name="lmp_date" class="form-control form-control-sm"></div>
                                <div class="col-md-6 mb-2"><label class="small">EDD (Auto if blank)</label><input type="date" name="edd_date" class="form-control form-control-sm"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Create Pregnancy Episode</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-stethoscope mr-1"></i>Record Antenatal Clinic Visit (<code>hms_antenatal_visit</code>)</div>
                    <div class="card-body">
                        <form id="obsVisitForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Pregnancy Episode *</label>
                                    <select name="pregnancy_id" class="form-control form-control-sm" required>
                                        <?php foreach ($pregnancies as $pr): ?><option value="<?= (int)$pr['pregnancy_id'] ?>">#<?= (int)$pr['pregnancy_id'] ?> — <?= htmlspecialchars((string)$pr['mother_name']) ?> (G<?= (int)$pr['gravida'] ?>P<?= (int)$pr['para'] ?>)</option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2"><label class="small">Gest. Weeks</label><input type="number" step="0.1" name="gestational_weeks" class="form-control form-control-sm" value="36.0"></div>
                                <div class="col-md-3 mb-2"><label class="small">Fundal (cm)</label><input type="number" name="fundal_height_cm" class="form-control form-control-sm" value="35"></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Presentation</label><input type="text" name="fetal_presentation" class="form-control form-control-sm" value="Cephalic"></div>
                                <div class="col-md-4 mb-2"><label class="small">Maternal BP</label><input type="text" name="maternal_bp" class="form-control form-control-sm" value="118/76"></div>
                                <div class="col-md-4 mb-2"><label class="small">Notes</label><input type="text" name="notes" class="form-control form-control-sm" placeholder="FHR normal"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success">Save Antenatal Visit</button>
                        </form>
                        <hr>
                        <div class="small"><strong>Recent Visits:</strong></div>
                        <?php foreach (array_slice($visits, 0, 5) as $v): ?>
                            <div class="small border-bottom py-1"><?= htmlspecialchars((string)$v['mother_name']) ?> — <?= $v['gestational_weeks'] ?> wks, FH <?= $v['fundal_height_cm'] ?>cm, <?= htmlspecialchars((string)$v['fetal_presentation']) ?>, BP <?= htmlspecialchars((string)$v['maternal_bp']) ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: Labor Partogram & Delivery -->
    <div class="tab-pane fade" id="obs-tab-labor" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-7 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-chart-area mr-1 text-danger"></i>Electronic Labor Partogram Entry (<code>hms_partogram_entry</code>)</div>
                    <div class="card-body">
                        <form id="obsPartoForm">
                            <div class="form-row">
                                <div class="col-md-5 mb-2"><label class="small">Pregnancy *</label>
                                    <select name="pregnancy_id" class="form-control form-control-sm" required>
                                        <?php foreach ($pregnancies as $pr): ?><option value="<?= (int)$pr['pregnancy_id'] ?>">#<?= (int)$pr['pregnancy_id'] ?> — <?= htmlspecialchars((string)$pr['mother_name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 mb-2"><label class="small">Dilation (cm)</label><input type="number" name="cervical_dilation_cm" min="0" max="10" class="form-control form-control-sm" value="5"></div>
                                <div class="col-md-2 mb-2"><label class="small">Descent</label><input type="text" name="fetal_descent_station" class="form-control form-control-sm" value="-1"></div>
                                <div class="col-md-3 mb-2"><label class="small">FHR (bpm)</label><input type="number" name="fetal_heart_rate_bpm" class="form-control form-control-sm" value="142"></div>
                            </div>
                            <div class="form-row align-items-end">
                                <div class="col-md-3 mb-2"><label class="small">Contractions/10m</label><input type="number" name="contraction_count_10min" class="form-control form-control-sm" value="3"></div>
                                <div class="col-md-3 mb-2"><label class="small">Intensity</label><select name="contraction_intensity" class="form-control form-control-sm"><option>MILD</option><option selected>MODERATE</option><option>STRONG</option></select></div>
                                <div class="col-md-3 mb-2"><label class="small">Liquor</label><select name="liquor_status" class="form-control form-control-sm"><option>INTACT</option><option>CLEAR</option><option>MECONIUM</option><option>BLOODY</option></select></div>
                                <div class="col-md-3 mb-2"><button type="submit" class="btn btn-sm btn-danger btn-block">Plot Partogram</button></div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-baby-carriage mr-1"></i>Record Delivery (<code>hms_delivery</code>)</div>
                    <div class="card-body">
                        <form id="obsDeliveryForm">
                            <div class="mb-2"><label class="small">Pregnancy *</label>
                                <select name="pregnancy_id" class="form-control form-control-sm" required>
                                    <?php foreach ($pregnancies as $pr): ?><option value="<?= (int)$pr['pregnancy_id'] ?>">#<?= (int)$pr['pregnancy_id'] ?> — <?= htmlspecialchars((string)$pr['mother_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Mode</label><select name="delivery_mode" class="form-control form-control-sm"><option>SVD</option><option>VACUUM</option><option>FORCEPS</option><option>EMERGENCY_CS</option><option>ELECTIVE_CS</option></select></div>
                                <div class="col-md-6 mb-2"><label class="small">Blood Loss (mL)</label><input type="number" name="postpartum_blood_loss_ml" class="form-control form-control-sm" value="250"></div>
                            </div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="placenta_complete" value="1" id="chkPlac" checked><label class="form-check-label small" for="chkPlac">Placenta Complete</label></div>
                            <button type="submit" class="btn btn-sm btn-success btn-block">Record Birth / Delivery</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Partogram Timeline (Alert &amp; Action Monitoring)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Time</th><th>Mother</th><th>Dilation</th><th>Descent</th><th>FHR</th><th>Contractions</th><th>Liquor</th></tr></thead>
            <tbody>
            <?php foreach ($partogram as $pg): ?>
                <tr>
                    <td class="small"><?= htmlspecialchars($pg['recorded_at']) ?></td>
                    <td><?= htmlspecialchars((string)$pg['mother_name']) ?></td>
                    <td><strong><?= (int)$pg['cervical_dilation_cm'] ?> cm</strong></td>
                    <td><?= htmlspecialchars($pg['fetal_descent_station']) ?></td>
                    <td><span class="badge badge-<?= ($pg['fetal_heart_rate_bpm'] < 110 || $pg['fetal_heart_rate_bpm'] > 160) ? 'danger' : 'success' ?>"><?= (int)$pg['fetal_heart_rate_bpm'] ?> bpm</span></td>
                    <td><?= (int)$pg['contraction_count_10min'] ?>/10m (<?= htmlspecialchars($pg['contraction_intensity']) ?>)</td>
                    <td><?= htmlspecialchars($pg['liquor_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 3: Newborn, APGAR & Birth Notification -->
    <div class="tab-pane fade" id="obs-tab-nb" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-plus mr-1"></i>Register Separate Newborn Chart &amp; Link to Mother</div>
                    <div class="card-body">
                        <form id="obsNewbornForm">
                            <div class="mb-2"><label class="small">Delivery Record *</label>
                                <select name="delivery_id" class="form-control form-control-sm" required>
                                    <?php foreach ($deliveries as $dl): ?><option value="<?= (int)$dl['delivery_id'] ?>">Delivery #<?= (int)$dl['delivery_id'] ?> — <?= htmlspecialchars((string)$dl['mother_name']) ?> (<?= htmlspecialchars($dl['delivery_mode']) ?>)</option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-5 mb-2"><label class="small">Newborn First Name</label><input type="text" name="newborn_fname" class="form-control form-control-sm" placeholder="Baby of ..."></div>
                                <div class="col-md-4 mb-2"><label class="small">Last Name</label><input type="text" name="newborn_lname" class="form-control form-control-sm" placeholder="Mother's surname"></div>
                                <div class="col-md-3 mb-2"><label class="small">Sex</label><select name="sex" class="form-control form-control-sm"><option>Female</option><option>Male</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Weight (g)</label><input type="number" name="birth_weight_grams" class="form-control form-control-sm" value="3250"></div>
                                <div class="col-md-4 mb-2"><label class="small">Head Circ (cm)</label><input type="number" step="0.1" name="head_circumference_cm" class="form-control form-control-sm" value="34.5"></div>
                                <div class="col-md-4 mb-2"><label class="small">Birth Order</label><input type="number" name="birth_order" class="form-control form-control-sm" value="1"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Create Separate Newborn MRN &amp; Encounter</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-star-half-alt mr-1"></i>Neonatal APGAR Score (<code>hms_apgar</code>)</div>
                    <div class="card-body">
                        <form id="obsApgarForm">
                            <div class="form-row">
                                <div class="col-md-7 mb-2"><label class="small">Newborn *</label>
                                    <select name="newborn_pid" class="form-control form-control-sm" required>
                                        <?php foreach ($newborns as $nb): ?><option value="<?= (int)$nb['newborn_pid'] ?>"><?= htmlspecialchars($nb['newborn_name'] . ' (' . $nb['newborn_mrn'] . ')') ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-5 mb-2"><label class="small">Interval</label><select name="minute_interval" class="form-control form-control-sm"><option>1_MIN</option><option>5_MIN</option><option>10_MIN</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-2 mb-2"><label class="small">HR (0-2)</label><input type="number" min="0" max="2" name="heart_rate_score" class="form-control form-control-sm" value="2"></div>
                                <div class="col-md-2 mb-2"><label class="small">Resp</label><input type="number" min="0" max="2" name="respiratory_effort_score" class="form-control form-control-sm" value="2"></div>
                                <div class="col-md-2 mb-2"><label class="small">Tone</label><input type="number" min="0" max="2" name="muscle_tone_score" class="form-control form-control-sm" value="2"></div>
                                <div class="col-md-3 mb-2"><label class="small">Reflex</label><input type="number" min="0" max="2" name="reflex_irritability_score" class="form-control form-control-sm" value="2"></div>
                                <div class="col-md-3 mb-2"><label class="small">Color</label><input type="number" min="0" max="2" name="color_score" class="form-control form-control-sm" value="1"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success btn-block">Save APGAR Score</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Linked Mother-Newborn Charts &amp; Civil Birth Notifications</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Newborn (MRN / Enc)</th><th>Mother</th><th>Weight / HC</th><th>Birth Notification</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($newborns as $nb): ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)$nb['newborn_name']) ?></strong><br><span class="small text-muted">MRN: <?= htmlspecialchars((string)$nb['newborn_mrn']) ?> | Enc #<?= (int)$nb['newborn_encounter_id'] ?></span></td>
                    <td><?= htmlspecialchars((string)$nb['mother_name']) ?></td>
                    <td class="small"><?= (int)$nb['birth_weight_grams'] ?> g / <?= $nb['head_circumference_cm'] ?> cm</td>
                    <td>
                        <?php if (!empty($nb['registration_number'])): ?>
                            <code><?= htmlspecialchars($nb['registration_number']) ?></code>
                            <a href="index.php?export=birth_json&newborn_pid=<?= (int)$nb['newborn_pid'] ?>" class="btn btn-xs btn-outline-primary ml-1">Export JSON</a>
                        <?php else: ?>
                            <span class="text-muted small">Not generated</span>
                        <?php endif; ?>
                    </td>
                    <td><button type="button" class="btn btn-xs btn-warning btn-gen-bn" data-pid="<?= (int)$nb['newborn_pid'] ?>">Generate Birth Notification</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 4: OBS Reports -->
    <div class="tab-pane fade" id="obs-tab-rpt" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Linked Newborns</div><div class="h4 mb-0"><?= (int)$reports['newborns'] ?></div></div></div>
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Civil Birth Notifications</div><div class="h4 mb-0 text-success"><?= (int)$reports['birth_notifications'] ?></div></div></div>
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Deliveries by Mode</div><div class="small mt-1"><?php foreach ($reports['by_mode'] as $m => $c) { echo "<span class='badge badge-info mr-1'>{$m}: {$c}</span>"; } ?></div></div></div>
        </div>
    </div>
</div>

<script>
(function($) {
    function postObs(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#obsPregForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_create_pregnancy'}); postObs(d); });
    $('#obsVisitForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_add_visit'}); postObs(d); });
    $('#obsPartoForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_add_partogram'}); postObs(d); });
    $('#obsDeliveryForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_record_delivery'}); postObs(d); });
    $('#obsNewbornForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_register_newborn'}); postObs(d); });
    $('#obsApgarForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'obs_save_apgar'}); postObs(d); });
    $('.btn-gen-bn').on('click', function() { postObs({action: 'obs_gen_birth_notif', newborn_pid: $(this).data('pid'), country_code: 'LC'}); });
})(jQuery);
</script>
