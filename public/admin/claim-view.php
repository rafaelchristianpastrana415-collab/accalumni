<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$claimId = query_int('id');
$claim = $claimId > 0
    ? db_one(
        'SELECT c.*, ad.full_name AS reviewer_name
         FROM profile_claims c
         LEFT JOIN admins ad ON ad.id = c.reviewed_by
         WHERE c.id = ?',
        [$claimId]
    )
    : null;

if ($claim === null) {
    flash('error', 'That claim request could not be found.');
    redirect('admin/claims.php');
}

$applicantName = trim(capitalize_name((string) $claim['first_name']) . ' ' . capitalize_name((string) $claim['last_name']));
$canApprove = $claim['status'] === 'pending';
$canReject = $claim['status'] === 'pending';
$canResend = $claim['status'] === 'approved';

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'approve') {
        if (!$canApprove) {
            flash('error', 'Only pending claims can be approved.');
        } else {
            $alumniId = post_int('alumni_id');
            $record = $alumniId > 0 ? claim_unclaimed_record($alumniId) : null;
            if ($record === null) {
                flash('error', 'Choose an unclaimed alumni record to link before approving.');
            } elseif (db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [$claim['email']], 0) > 0) {
                flash('error', 'An account already exists for the claim email. The applicant can log in or reset their password instead.');
            } elseif (alias_account_email((string) $claim['email']) !== null) {
                flash('error', 'An account with an alias of the claim email already exists. The applicant can log in or reset their password instead.');
            } elseif (($identity = claimed_identity_conflict([
                'first_name'    => (string) $claim['first_name'],
                'last_name'     => (string) $claim['last_name'],
                'date_of_birth' => (string) $claim['date_of_birth'],
                'email'         => (string) $claim['email'],
            ])) !== null && !empty($identity['has_account'])) {
                flash('error', 'This person already has an account under ' . $identity['email'] . '. Approving this claim would create a duplicate account.');
            } elseif (db_value(
                "SELECT COUNT(*) FROM profile_claims WHERE matched_alumni_id = ? AND status = 'approved' AND id <> ?",
                [$alumniId, $claimId],
                0
            ) > 0) {
                flash('error', 'Another approved claim is already using that alumni record.');
            } else {
                $notes = trim((string) ($_POST['review_notes'] ?? ''));
                $token = claim_approve($claimId, $alumniId, (int) $admin['id']);
                $link = claim_access_link($token);
                if ($notes !== '') {
                    db_run('UPDATE profile_claims SET review_notes = ? WHERE id = ?', [mb_substr($notes, 0, 1000), $claimId]);
                }

                $sent = send_claim_access_email((string) $claim['email'], $applicantName, $link);
                $_SESSION['claim_links'][$claimId] = $link;
                log_activity((int) $admin['id'], 'Approved profile claim for ' . $applicantName . ' (claim #' . $claimId . ')', $alumniId);

                flash($sent ? 'success' : 'warning', $sent
                    ? 'Claim approved. A one-time access link was emailed to ' . $claim['email'] . '.'
                    : 'Claim approved, but the email could not be sent. Copy the access link shown below and send it to the applicant.');
            }
        }
    } elseif ($action === 'resend') {
        if (!$canResend) {
            flash('error', 'An access link can only be resent for an approved claim.');
        } else {
            $token = claim_resend_token($claim);
            $link = claim_access_link($token);
            $sent = send_claim_access_email((string) $claim['email'], $applicantName, $link);
            $_SESSION['claim_links'][$claimId] = $link;
            log_activity((int) $admin['id'], 'Resent access link for claim #' . $claimId, (int) ($claim['matched_alumni_id'] ?? 0) ?: null);

            flash($sent ? 'success' : 'warning', $sent
                ? 'A fresh access link was emailed to ' . $claim['email'] . '.'
                : 'The email could not be sent. Copy the access link shown below and send it to the applicant.');
        }
    } elseif ($action === 'reject') {
        if (!$canReject) {
            flash('error', 'Only pending claims can be rejected.');
        } else {
            $notes = trim((string) ($_POST['review_notes'] ?? ''));
            db_run(
                "UPDATE profile_claims
                 SET status = 'rejected', review_notes = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND status = 'pending'",
                [$notes !== '' ? mb_substr($notes, 0, 1000) : null, (int) $admin['id'], $claimId]
            );
            log_activity((int) $admin['id'], 'Rejected profile claim for ' . $applicantName . ' (claim #' . $claimId . ')');
            flash('info', 'The claim request was marked as rejected.');
        }
    }

    redirect('admin/claim-view.php?id=' . $claimId);
}

$claim = db_one(
    'SELECT c.*, ad.full_name AS reviewer_name
     FROM profile_claims c
     LEFT JOIN admins ad ON ad.id = c.reviewed_by
     WHERE c.id = ?',
    [$claimId]
);
$applicantName = trim(capitalize_name((string) $claim['first_name']) . ' ' . capitalize_name((string) $claim['last_name']));

$matched = $claim['matched_alumni_id']
    ? db_one('SELECT * FROM alumni WHERE id = ?', [(int) $claim['matched_alumni_id']])
    : null;

$search = query('q');
if ($search === '') {
    $search = trim($claim['first_name'] . ' ' . $claim['last_name']);
}
$sort = query('sort');
if (!in_array($sort, ['name', 'year_desc', 'year_asc'], true)) {
    $sort = 'name';
}
$candidates = $canApprove ? claim_search_unclaimed($search, 15, $sort) : [];
if ($canApprove && $matched !== null && claim_unclaimed_record((int) $matched['id']) !== null) {
    $ids = array_map(static fn (array $row) => (int) $row['id'], $candidates);
    if (!in_array((int) $matched['id'], $ids, true)) {
        array_unshift($candidates, $matched);
    }
}

$documentPath = (string) ($claim['document_path'] ?? '');
$documentExt = strtolower((string) pathinfo($documentPath, PATHINFO_EXTENSION));
$accessLink = $claim['status'] === 'approved' ? (string) ($_SESSION['claim_links'][$claimId] ?? '') : '';

$pageTitle = 'Review Claim';
$activeNav = 'claims';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2><?= e($applicantName) ?></h2>
        <p>Claim #<?= (int) $claim['id'] ?> · submitted <?= e(format_datetime($claim['created_at'])) ?> · <span class="<?= e(claim_status_badge((string) $claim['status'])) ?>"><?= e(ucfirst((string) $claim['status'])) ?></span></p>
    </div>
    <div style="display:flex; gap:.6rem; flex-wrap:wrap;">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/claims.php')) ?>">Back to queue</a>
        <?php if ($matched !== null): ?>
            <a class="btn btn-outline" href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $matched['id'])) ?>">Open linked record</a>
        <?php endif; ?>
    </div>
</div>

<div class="detail-layout mt-2">
    <div>
        <div class="form-card mb-2" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Claim details</h2>
                    <p>The information submitted by the applicant.</p>
                </div>
            </div>
            <dl class="info-list">
                <div><dt>Full name</dt><dd><?= e($applicantName) ?><?= $claim['suffix'] ? ', ' . e($claim['suffix']) : '' ?></dd></div>
                <div><dt>Date of birth</dt><dd><?= e(format_date($claim['date_of_birth'])) ?></dd></div>
                <div><dt>Education level</dt><dd><?= e($claim['education_level'] ?: 'Not provided') ?></dd></div>
                <?php if ($claim['course']): ?>
                    <div><dt>Course</dt><dd><?= e($claim['course']) ?></dd></div>
                <?php endif; ?>
                <?php if ($claim['strand']): ?>
                    <div><dt>Strand</dt><dd><?= e($claim['strand']) ?></dd></div>
                <?php endif; ?>
                <div><dt>Year graduated</dt><dd><?= (int) $claim['year_graduated'] ?></dd></div>
                <div><dt>School ID</dt><dd><?= e($claim['student_id_hint'] ?: 'Not provided') ?></dd></div>
                <div><dt>Email</dt><dd><?= e($claim['email']) ?></dd></div>
                <div><dt>Contact</dt><dd><?= e($claim['contact_number'] ?: 'Not provided') ?></dd></div>
                <?php if ($claim['document_name']): ?>
                    <div><dt>Document</dt><dd><a href="<?= e(app_url('admin/claim-document.php?id=' . (int) $claim['id'])) ?>" target="_blank" rel="noopener"><?= e($claim['document_name']) ?></a></dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($claim['notes']): ?>
                <div class="alert alert-info mt-2"><span><?= nl2br(e($claim['notes'])) ?></span></div>
            <?php endif; ?>
            <?php if ($claim['review_notes']): ?>
                <div class="alert alert-warning mt-2"><span><strong>Review notes:</strong> <?= nl2br(e($claim['review_notes'])) ?></span></div>
            <?php endif; ?>
            <?php if ($claim['reviewed_at']): ?>
                <p class="small muted" style="margin-top:.8rem;">Reviewed by <?= e($claim['reviewer_name'] ?? 'Administrator') ?> on <?= e(format_datetime($claim['reviewed_at'])) ?>.</p>
            <?php endif; ?>
        </div>

        <?php if ($documentPath !== ''): ?>
            <div class="form-card mb-2" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2>Verification document</h2>
                        <p>Private file. Open it in a new tab for a larger view.</p>
                    </div>
                    <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/claim-document.php?id=' . (int) $claim['id'])) ?>" target="_blank" rel="noopener">Open file</a>
                </div>
                <?php if (in_array($documentExt, ['jpg', 'jpeg', 'png'], true)): ?>
                    <a href="<?= e(app_url('admin/claim-document.php?id=' . (int) $claim['id'])) ?>" target="_blank" rel="noopener">
                        <img src="<?= e(app_url('admin/claim-document.php?id=' . (int) $claim['id'])) ?>" alt="Verification document" style="max-width:100%; border:1px solid var(--line); border-radius:10px;">
                    </a>
                <?php else: ?>
                    <div class="alert alert-info"><span>PDF document: <?= e($claim['document_name'] ?: 'open to review') ?>.</span></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <?php if ($accessLink !== ''): ?>
            <div class="form-card mb-2" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2>One-time access link</h2>
                        <p>Share this only with the applicant if email delivery failed.</p>
                    </div>
                </div>
                <input class="input mono small" type="text" value="<?= e($accessLink) ?>" readonly onclick="this.select()">
                <span class="hint">Expires <?= e(format_datetime($claim['token_expires_at'])) ?> · single use</span>
            </div>
        <?php endif; ?>

        <?php if ($canApprove): ?>
            <div class="form-card mb-2" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2>Approve claim</h2>
                        <p>Link the request to the correct unclaimed alumni record. An access link is emailed immediately.</p>
                    </div>
                </div>

                <?php if ($matched !== null): ?>
                    <div class="alert alert-info mb-2">
                        <span>Possible record from the automated check: <strong><?= e(trim(capitalize_name((string) $matched['first_name']) . ' ' . capitalize_name((string) $matched['last_name']))) ?></strong>
                        · <?= e($matched['course'] ?: $matched['school_id']) ?> · <?= (int) $matched['year_graduated'] ?>
                        · <?= e($matched['email']) ?></span>
                    </div>
                <?php endif; ?>

                <form method="get" action="<?= e(app_url('admin/claim-view.php')) ?>" class="mb-2">
                    <input type="hidden" name="id" value="<?= (int) $claim['id'] ?>">
                    <div class="field">
                        <label for="q">Find an unclaimed record</label>
                        <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                            <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>" placeholder="Name, email, School ID or reference no." style="flex:1; min-width:14rem;">
                            <select class="input" name="sort" style="max-width:14rem;" onchange="this.form.submit()" aria-label="Sort unclaimed records">
                                <option value="name" <?= selected('name', $sort) ?>>Sort: Name (A–Z)</option>
                                <option value="year_desc" <?= selected('year_desc', $sort) ?>>Sort: Year graduated (newest)</option>
                                <option value="year_asc" <?= selected('year_asc', $sort) ?>>Sort: Year graduated (oldest)</option>
                            </select>
                            <button class="btn btn-ghost" type="submit">Search</button>
                        </div>
                        <span class="hint">Choose a sort to reorder the matching records below.</span>
                    </div>
                </form>

                <form method="post" action="<?= e(app_url('admin/claim-view.php?id=' . (int) $claim['id'])) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve">

                    <?php if ($candidates): ?>
                        <div class="mini-list" style="max-height:360px; overflow:auto; border:1px solid var(--line); border-radius:10px; padding:.4rem;">
                            <?php foreach ($candidates as $candidate): ?>
                                <?php
                                $candidateId = (int) $candidate['id'];
                                $emailDiffers = strcasecmp(trim((string) $candidate['email']), trim((string) $claim['email'])) !== 0;
                                ?>
                                <label class="mini-row" style="align-items:flex-start; cursor:pointer;">
                                    <input type="radio" name="alumni_id" value="<?= $candidateId ?>" <?= $candidateId === (int) ($claim['matched_alumni_id'] ?? 0) ? 'checked' : '' ?> required style="margin-top:.35rem;">
                                    <div class="mini-body">
                                        <strong><?= e(trim(capitalize_name((string) $candidate['first_name']) . ' ' . capitalize_name((string) $candidate['last_name']))) ?></strong>
                                        <small>
                                            <?= e($candidate['education_level']) ?> · <?= e($candidate['course'] ?: ($candidate['strand'] ?: $candidate['school_id'])) ?>
                                            · <?= (int) $candidate['year_graduated'] ?>
                                        </small>
                                        <small><?= e($candidate['email'] ?: 'No email on file') ?><?= $candidate['school_id'] ? ' · ID ' . e($candidate['school_id']) : '' ?><?= $candidate['date_of_birth'] ? ' · DOB ' . e(format_date($candidate['date_of_birth'])) : '' ?></small>
                                        <?php if ($emailDiffers): ?>
                                            <small style="color:var(--red);">Email differs from the claim. The record email will be updated when the applicant activates the link.</small>
                                        <?php endif; ?>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning mb-2"><span>No unclaimed records matched that search. Try the applicant's name, a former name, or their School ID.</span></div>
                    <?php endif; ?>

                    <div class="field mt-2">
                        <label for="review_notes">Review notes (optional)</label>
                        <textarea class="input" id="review_notes" name="review_notes" rows="2" maxlength="1000" placeholder="What did you check?"></textarea>
                    </div>

                    <button class="btn btn-primary btn-block mt-2" type="submit" <?= $candidates ? '' : 'disabled' ?>>Approve &amp; send access link</button>
                </form>
            </div>

            <div class="form-card" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2>Reject request</h2>
                        <p>Use this when the applicant cannot be verified.</p>
                    </div>
                </div>
                <form method="post" action="<?= e(app_url('admin/claim-view.php?id=' . (int) $claim['id'])) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reject">
                    <div class="field">
                        <label for="reject_notes">Reason for rejection</label>
                        <textarea class="input" id="reject_notes" name="review_notes" rows="2" maxlength="1000" placeholder="Explain what was missing or did not match."></textarea>
                    </div>
                    <button class="btn btn-outline btn-block mt-2" type="submit">Mark as rejected</button>
                </form>
            </div>
        <?php elseif ($canResend): ?>
            <div class="form-card" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2>Resend access link</h2>
                        <p>Issue a fresh single-use link. The previous link stops working.</p>
                    </div>
                </div>
                <form method="post" action="<?= e(app_url('admin/claim-view.php?id=' . (int) $claim['id'])) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend">
                    <button class="btn btn-primary btn-block" type="submit">Resend access link</button>
                </form>
            </div>
        <?php else: ?>
            <div class="form-card" style="padding: 1.4rem 1.5rem;">
                <div class="admin-section-head">
                    <div>
                        <h2><?= $claim['status'] === 'used' ? 'Claim completed' : 'Claim closed' ?></h2>
                        <p>
                            <?= $claim['status'] === 'used'
                                ? 'The applicant activated this account on ' . e(format_datetime($claim['used_at'])) . '.'
                                : 'This request is marked as rejected. The applicant can submit a new request with more details.' ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
