<?php
require_once '../config/session.php';
require_resident();
include('../config/db.php');
require_once '../config/qr.php';

// The resident's latest pass (valid or expired), with the seconds left computed by MySQL
$activePass = null;
try {
    $stmt = $pdo->prepare("
        SELECT qr_token, GREATEST(0, 1800 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining
        FROM visitor_log
        WHERE resident_id = ?
        ORDER BY created_at DESC, log_id DESC
        LIMIT 1");
    $stmt->execute([$_SESSION['id']]);
    $activePass = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('invite-visitor error: ' . $e->getMessage());
}

$activeQrUrl = $activePass ? qr_url($activePass['qr_token']) : '';
$remaining = $activePass ? (int) $activePass['remaining'] : 0;
$isExpired = $activePass && $remaining <= 0;
$frameState = !$activePass ? 'idle' : ($isExpired ? 'expired' : '');

// Wording of the small timer pill under the QR: idle (nothing generated), active or expired
$expState = !$activePass ? 'idle' : ($isExpired ? 'expired' : 'active');
$expLabel = $expState === 'idle' ? 'Pass validity:' : ($expState === 'expired' ? 'Pass status:' : 'Pass expires in:');
$expText = $expState === 'idle' ? '30 minutes' : ($expState === 'expired' ? 'Expired' : '--');
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Invite Visitor | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
    <link rel="stylesheet" href="../assets/css/sidebar-navbar-styles.css" />
    <link rel="stylesheet" href="../assets/css/components.css" />
    <link rel="stylesheet" href="../assets/css/shared-ui.css" />
    <link rel="stylesheet" href="../assets/css/resident/invite-visitor.css" />
</head>

<body>
    <div id="sidebar-navbar"></div>
    <div class="layout pg-invite">
        <div class="main">
            <div class="page-grid">

                <!-- Invite form + QR -->
                <section class="card invite-form-card">
                    <div class="card-head">
                        <div class="icon-box"><i class="bi bi-person-plus-fill"></i></div>
                        <div>
                            <h2>Invite Visitor</h2>
                            <p>Generate a temporary access pass</p>
                        </div>
                    </div>

                    <div class="invite-content-wrapper">
                        <form class="portal-form" id="visitorForm" novalidate>
                            <div class="form-row">
                                <div class="form-group" id="nameGroup">
                                    <label for="visitorName">Visitor Name</label>
                                    <input type="text" id="visitorName" data-rule="name" placeholder="e.g., Juan Dela Cruz" maxlength="50" autocomplete="off" required>
                                    <span class="error-msg" id="nameError">Please enter the visitor's name.</span>
                                </div>

                                <div class="form-group" id="contactGroup">
                                    <label for="contactNumber">Contact Number</label>
                                    <input type="tel" id="contactNumber" data-rule="phone" placeholder="09XXXXXXXXX" maxlength="11" inputmode="numeric" autocomplete="off" required>
                                    <span class="error-msg" id="contactError">Enter an 11-digit number starting with 09.</span>
                                </div>
                            </div>

                            <button type="submit" class="btn-primary-portal" id="btnGenerate">Generate Visitor Pass</button>
                        </form>

                        <div class="qr-display-section">
                            <div class="qr-frame <?= $frameState ?>" id="qrFrame" data-idle="../assets/img/qr-idle.svg">
                                <img src="<?= $activeQrUrl ? htmlspecialchars($activeQrUrl) : '../assets/img/qr-idle.svg' ?>"
                                    alt="<?= $activeQrUrl ? 'Visitor QR' : 'No visitor pass yet' ?>">
                            </div>
                            <div class="qr-side">
                                <div class="qr-hint" id="qrHint" <?= $activePass ? 'hidden' : '' ?>>Fill the form to generate a QR</div>
                                <div class="qr-expiry">
                                    <p><span id="expiryLabel"><?= $expLabel ?></span> <span id="expiryTimestamp" class="<?= $expState ?>" data-remaining="<?= $remaining ?>"><?= $expText ?></span></p>
                                </div>
                                <p class="qr-note"><strong>Each pass works for 30 minutes.</strong><span>Your visitor shows this QR at the lobby entrance.</span></p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Recent visitors -->
                <section class="card history-card">
                    <div class="card-head">
                        <div class="icon-box"><i class="bi bi-clock-history"></i></div>
                        <div>
                            <h2>Recent Visitors</h2>
                            <p>Passes you created for your guests</p>
                        </div>
                    </div>

                    <div class="tx-list" id="txList" aria-live="polite">
                        <div class="dm-empty is-compact"><div class="dm-empty-icon"><i class="bi bi-hourglass-split"></i></div><strong>Loading...</strong></div>
                    </div>

                    <div class="ui-foot">
                        <span class="ui-count" id="txCount">Showing 0 of 0</span>
                        <div class="ui-pager">
                            <button type="button" class="ui-pg-btn" id="txPrev" disabled><i class="bi bi-chevron-left"></i> Back</button>
                            <span class="ui-pg-label" id="txPage">Page 1</span>
                            <button type="button" class="ui-pg-btn" id="txNext" disabled>Next <i class="bi bi-chevron-right"></i></button>
                        </div>
                    </div>
                </section>

            </div>
        </div>
    </div>

    <!-- Visitor details -->
    <div class="dm-overlay" id="detailModal" role="dialog" aria-modal="true" aria-labelledby="detailTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll">
                <div class="dm-head">
                    <div class="dm-badge"><i class="bi bi-person-fill"></i></div>
                    <div>
                        <h3 class="dm-title" id="detailTitle">Visitor</h3>
                        <p class="dm-sub" id="detailSub"></p>
                    </div>
                    <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
                </div>
                <div class="detail-qr" id="detailQr" hidden>
                    <div class="qr-frame" id="detailQrFrame"></div>
                    <small id="detailQrNote"></small>
                </div>
                <dl class="dm-rows" id="detailRows"></dl>
                <div class="dm-actions">
                    <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success / error notice -->
    <div class="dm-overlay" id="noticeModal" role="alertdialog" aria-modal="true" aria-labelledby="noticeTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll dm-center">
                <div class="dm-badge is-ok" id="noticeBadge"><i class="bi bi-check-circle-fill" id="noticeIcon"></i></div>
                <h3 class="dm-title" id="noticeTitle"></h3>
                <p class="dm-text" id="noticeText"></p>
                <div class="dm-actions">
                    <button type="button" class="dm-btn is-primary" id="noticeClose" data-dm-close>Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/modals.js"></script>
    <script src="../assets/js/input-rules.js"></script>
    <script src="../assets/js/sidebar-navbar.js"></script>
    <script>
        (() => {
            'use strict';

            const $ = (id) => document.getElementById(id);
            const el = (tag, cls, text) => {
                const n = document.createElement(tag);
                if (cls) n.className = cls;
                if (text !== undefined) n.textContent = text;
                return n;
            };
            const pad = (n) => String(n).padStart(2, '0');

            const detailModal = $('detailModal');
            const noticeModal = $('noticeModal');

            function notice(ok, title, text) {
                $('noticeBadge').className = 'dm-badge ' + (ok ? 'is-ok' : 'is-bad');
                $('noticeIcon').className = 'bi ' + (ok ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill');
                $('noticeTitle').textContent = title;
                $('noticeText').textContent = text;
                DM.open(noticeModal, $('noticeClose'));
            }

            /* ---------- Status badge (same look everywhere) ---------- */
            const STATE_TONE = { Active: 'is-ok', Expired: 'is-muted' };
            function statusBadge(state) {
                return el('span', 'ui-badge ' + (STATE_TONE[state] || 'is-muted'), state);
            }

            /* ---------- QR + countdown ---------- */
            const frame = $('qrFrame');
            const expiryEl = $('expiryTimestamp');
            const expiryLabel = $('expiryLabel');
            let countdown = null;

            const hint = $('qrHint');

            // state: 'active' | 'expired' | 'idle'. Idle shows the grey placeholder QR.
            function showQr(url, state) {
                frame.className = 'qr-frame' + (state === 'active' ? '' : ' ' + state);
                frame.replaceChildren();
                const img = el('img');
                img.alt = state === 'idle' ? 'No visitor pass yet' : 'Visitor QR';
                img.src = url || frame.dataset.idle;
                frame.appendChild(img);
                hint.hidden = state !== 'idle';
            }

            // state: 'idle' | 'active' | 'expired'. Changes both the wording and the colour of the timer pill.
            function setExpiry(state, text) {
                const labels = { idle: 'Pass validity:', active: 'Pass expires in:', expired: 'Pass status:' };
                expiryEl.className = state;
                expiryLabel.textContent = labels[state];
                expiryEl.textContent = text;
            }

            // Counts down from the seconds the SERVER says are left, so it never depends on the PC's clock
            function startCountdown(seconds) {
                clearInterval(countdown);
                const endAt = Date.now() + seconds * 1000;
                const tick = () => {
                    const left = Math.max(0, Math.round((endAt - Date.now()) / 1000));
                    if (left <= 0) {
                        clearInterval(countdown);
                        setExpiry('expired', 'Expired');
                        frame.classList.add('expired');
                        loadHistory(page);
                        return;
                    }
                    setExpiry('active', `${pad(Math.floor(left / 60))}m ${pad(left % 60)}s`);
                };
                tick();
                countdown = setInterval(tick, 1000);
            }

            /* ---------- Form ---------- */
            const form = $('visitorForm');
            const nameInput = $('visitorName');
            const contactInput = $('contactNumber');
            const submitBtn = $('btnGenerate');

            // Typing rules (letters only, digits only, limits, capitalisation) come from input-rules.js
            nameInput.addEventListener('input', () => $('nameGroup').classList.remove('error'));
            contactInput.addEventListener('input', () => $('contactGroup').classList.remove('error'));

            form.addEventListener('submit', async (e) => {
                e.preventDefault();

                // Same rules as the server: tidy first, then check
                const name = DMRules.formatName(nameInput.value);
                const contact = DMRules.cleanPhone(contactInput.value);
                nameInput.value = name;
                contactInput.value = contact;

                const nameMsg = DMRules.nameError(name, "Visitor's name");
                const contactOk = /^09\d{9}$/.test(contact);

                $('nameError').textContent = nameMsg || '';
                $('nameGroup').classList.toggle('error', !!nameMsg);
                $('contactGroup').classList.toggle('error', !contactOk);
                if (nameMsg || !contactOk) return;

                submitBtn.disabled = true;
                submitBtn.textContent = 'Generating...';

                const body = new FormData();
                body.append('visitor_name', name);
                body.append('contact_number', contact);

                try {
                    const res = await fetch('invite-visitor-save.php', { method: 'POST', body, headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.message || 'Something went wrong.');

                    showQr(data.qr_url, 'active');
                    startCountdown(data.expires_in);
                    loadHistory(1);
                    form.reset();
                    notice(true, 'Success!', 'Visitor pass generated for ' + data.visitor_name + '.');
                } catch (err) {
                    notice(false, 'Error', err instanceof SyntaxError ? 'Please refresh the page and log in again.' : err.message);
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Generate Visitor Pass';
                }
            });

            /* ---------- Recent visitors ---------- */
            const list = $('txList');
            const countEl = $('txCount');
            const prev = $('txPrev');
            const next = $('txNext');
            const pageEl = $('txPage');
            let page = 1;
            let totalPages = 1;

            // Shared empty state (same markup as components.css)
            function emptyState(icon, title, text) {
                const box = el('div', 'dm-empty is-compact');
                const ic = el('div', 'dm-empty-icon');
                ic.appendChild(el('i', 'bi ' + icon));
                box.appendChild(ic);
                box.appendChild(el('strong', '', title));
                if (text) box.appendChild(el('p', '', text));
                return box;
            }

            function row(item) {
                const b = el('button', 'tx-item');
                b.type = 'button';

                const icon = el('div', 'icon-box');
                icon.appendChild(el('i', 'bi bi-person-fill'));

                const text = el('div', 'tx-text');
                text.appendChild(el('strong', '', item.name));
                text.appendChild(el('small', '', `${item.date} \u2022 ${item.time}`));

                b.append(icon, text, statusBadge(item.state), el('i', 'bi bi-chevron-right tx-chevron'));
                b.addEventListener('click', () => openDetail(item));
                return b;
            }

            function render(data) {
                page = data.page;
                totalPages = data.total_pages;
                list.replaceChildren();

                if (!data.items.length) {
                    list.appendChild(emptyState('bi-people', 'No visitors yet', 'Passes you create for your guests will be listed here.'));
                } else {
                    data.items.forEach((item) => list.appendChild(row(item)));
                }

                countEl.textContent = `Showing ${data.items.length} of ${data.total}`;
                pageEl.textContent = `Page ${page}`;
                prev.disabled = page <= 1;
                next.disabled = page >= totalPages;
            }

            async function loadHistory(p) {
                try {
                    const res = await fetch('visitor-history.php?page=' + p, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.message);
                    render(data);
                } catch (err) {
                    list.replaceChildren(emptyState('bi-exclamation-triangle', 'Could not load visitors', 'Please refresh the page and try again.'));
                    prev.disabled = next.disabled = true;
                }
            }

            prev.addEventListener('click', () => loadHistory(page - 1));
            next.addEventListener('click', () => loadHistory(page + 1));
            loadHistory(1);

            /* ---------- Visitor details ---------- */
            const rows = $('detailRows');

            // value can be text or an element (the status badge)
            function addRow(label, value) {
                const r = el('div', 'dm-row');
                r.appendChild(el('dt', '', label));
                const dd = el('dd');
                if (value instanceof Node) dd.appendChild(value);
                else dd.textContent = value || '\u2014';
                r.appendChild(dd);
                rows.appendChild(r);
            }

            function openDetail(item) {
                $('detailTitle').textContent = item.name;
                $('detailSub').textContent = `${item.date} \u2022 ${item.time}`;

                // The pass QR is always shown; it is greyed out once the pass has expired
                const expired = item.state === 'Expired';
                const qrFrame = $('detailQrFrame');
                qrFrame.className = 'qr-frame' + (expired ? ' expired' : '');
                qrFrame.replaceChildren();
                const img = el('img');
                img.alt = 'Visitor QR';
                img.src = item.qr_url;
                qrFrame.appendChild(img);
                $('detailQrNote').textContent = expired
                    ? 'This pass is no longer valid.'
                    : `Valid for about ${Math.max(1, Math.ceil(item.remaining / 60))} more min`;
                $('detailQr').hidden = false;

                rows.replaceChildren();
                addRow('Visitor', item.name);
                addRow('Contact number', item.contact);
                addRow('Visit date', item.visit_date);
                addRow('Pass created', `${item.date} ${item.time}`);
                addRow('Valid until', item.valid_until);
                addRow('Status', statusBadge(item.state));

                DM.open(detailModal);
            }

            /* ---------- Start (after everything above is defined) ---------- */
            const initialRemaining = parseInt(expiryEl.dataset.remaining, 10) || 0;
            if (initialRemaining > 0) startCountdown(initialRemaining);
        })();
    </script>
</body>

</html>