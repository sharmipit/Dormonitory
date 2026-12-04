<?php
session_start();
include('../config/db.php');
require_once '../config/qr.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['id'])) {
    header('Location: ../auth/login-resident-portal.php');
    exit();
}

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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
    <link rel="stylesheet" href="../assets/css/sidebar-navbar-styles.css" />
    <link rel="stylesheet" href="../assets/css/resident/invite-visitor.css" />
</head>

<body>
    <div id="sidebar-navbar"></div>
    <div class="layout">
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
                                    <input type="text" id="visitorName" placeholder="e.g., Juan Dela Cruz" maxlength="100" autocomplete="off" required>
                                    <span class="error-msg">Please enter the visitor's name.</span>
                                </div>

                                <div class="form-group" id="contactGroup">
                                    <label for="contactNumber">Contact Number</label>
                                    <input type="tel" id="contactNumber" placeholder="09XXXXXXXXX" maxlength="11" inputmode="numeric" autocomplete="off" required>
                                    <span class="error-msg">Enter an 11-digit number starting with 09.</span>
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
                        <div class="tx-empty"><i class="bi bi-hourglass-split"></i>Loading...</div>
                    </div>

                    <div class="tx-foot">
                        <span class="tx-count" id="txCount"></span>
                        <div class="pager">
                            <button type="button" id="txPrev" disabled><i class="bi bi-chevron-left"></i> Back</button>
                            <span id="txPage">Page 1</span>
                            <button type="button" id="txNext" disabled>Next <i class="bi bi-chevron-right"></i></button>
                        </div>
                    </div>
                </section>

            </div>
        </div>
    </div>

    <!-- Visitor details -->
    <div class="modal-overlay" id="detailModal" role="dialog" aria-modal="true" aria-labelledby="detailTitle" aria-hidden="true">
        <div class="modal-card">
            <div class="modal-scroll">
            <div class="modal-top">
                <div class="icon-box"><i class="bi bi-person-fill"></i></div>
                <div>
                    <h3 id="detailTitle">Visitor</h3>
                    <p id="detailSub"></p>
                </div>
                <button type="button" class="modal-x" id="detailX" aria-label="Close">&times;</button>
            </div>
            <div class="detail-qr" id="detailQr" hidden>
                <div class="qr-frame" id="detailQrFrame"></div>
                <small id="detailQrNote"></small>
            </div>
            <dl class="detail-rows" id="detailRows"></dl>
            <button type="button" class="modal-close-btn" id="detailClose">Close</button>
            </div>
        </div>
    </div>

    <!-- Success / error notice -->
    <div class="modal-overlay" id="noticeModal" role="alertdialog" aria-modal="true" aria-labelledby="noticeTitle" aria-hidden="true">
        <div class="modal-card notice-card">
            <div class="modal-scroll">
            <i class="bi notice-icon ok bi-check-circle-fill" id="noticeIcon"></i>
            <h3 id="noticeTitle"></h3>
            <p id="noticeText"></p>
            <button type="button" class="modal-close-btn" id="noticeClose">Close</button>
            </div>
        </div>
    </div>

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

            /* ---------- Modals (shared helpers) ---------- */
            let lastFocus = null;
            function openModal(modal, focusEl) {
                lastFocus = document.activeElement;
                modal.classList.add('open');
                modal.setAttribute('aria-hidden', 'false');
                // Always start at the top: focusing a button below the fold would otherwise scroll the card down
                const card = modal.querySelector('.modal-scroll');
                if (card) card.scrollTop = 0;
                if (focusEl) focusEl.focus({ preventScroll: true });
            }
            function closeModal(modal) {
                modal.classList.remove('open');
                modal.setAttribute('aria-hidden', 'true');
                if (lastFocus && lastFocus.focus) lastFocus.focus();
            }
            const detailModal = $('detailModal');
            const noticeModal = $('noticeModal');
            [detailModal, noticeModal].forEach((m) => m.addEventListener('click', (e) => { if (e.target === m) closeModal(m); }));
            $('detailClose').addEventListener('click', () => closeModal(detailModal));
            $('detailX').addEventListener('click', () => closeModal(detailModal));
            $('noticeClose').addEventListener('click', () => closeModal(noticeModal));
            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;
                [detailModal, noticeModal].forEach((m) => { if (m.classList.contains('open')) closeModal(m); });
            });

            function notice(ok, title, text) {
                const icon = $('noticeIcon');
                icon.className = 'bi notice-icon ' + (ok ? 'ok bi-check-circle-fill' : 'bad bi-exclamation-triangle-fill');
                $('noticeTitle').textContent = title;
                $('noticeText').textContent = text;
                openModal(noticeModal, $('noticeClose'));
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

            contactInput.addEventListener('input', () => { contactInput.value = contactInput.value.replace(/\D/g, ''); });
            nameInput.addEventListener('input', () => $('nameGroup').classList.remove('error'));
            contactInput.addEventListener('input', () => $('contactGroup').classList.remove('error'));

            form.addEventListener('submit', async (e) => {
                e.preventDefault();

                const name = nameInput.value.trim();
                const contact = contactInput.value.trim();
                const nameOk = name.length > 0;
                const contactOk = /^09\d{9}$/.test(contact);

                $('nameGroup').classList.toggle('error', !nameOk);
                $('contactGroup').classList.toggle('error', !contactOk);
                if (!nameOk || !contactOk) return;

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

            function emptyState(icon, text) {
                const box = el('div', 'tx-empty');
                box.appendChild(el('i', 'bi ' + icon));
                box.appendChild(document.createTextNode(text));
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

                b.append(icon, text, el('span', 'badge ' + item.state.toLowerCase(), item.state.toUpperCase()), el('i', 'bi bi-chevron-right tx-chevron'));
                b.addEventListener('click', () => openDetail(item));
                return b;
            }

            function render(data) {
                page = data.page;
                totalPages = data.total_pages;
                list.replaceChildren();

                if (!data.items.length) {
                    list.appendChild(emptyState('bi-people', 'No visitor history yet.'));
                } else {
                    data.items.forEach((item) => list.appendChild(row(item)));
                }

                countEl.textContent = data.total ? `${data.items.length} out of ${data.total}` : '';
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
                    list.replaceChildren(emptyState('bi-exclamation-triangle', 'Could not load visitors.'));
                    prev.disabled = next.disabled = true;
                }
            }

            prev.addEventListener('click', () => loadHistory(page - 1));
            next.addEventListener('click', () => loadHistory(page + 1));
            loadHistory(1);

            /* ---------- Visitor details ---------- */
            const rows = $('detailRows');
            function addRow(label, value) {
                const r = el('div', 'detail-row');
                r.appendChild(el('dt', '', label));
                r.appendChild(el('dd', '', value || '\u2014'));
                rows.appendChild(r);
            }

            function openDetail(item) {
                $('detailTitle').textContent = item.name;
                $('detailSub').textContent = `${item.date} \u2022 ${item.time}`;

                // The pass QR is always shown; it is greyed out once the pass has expired
                const expired = item.state === 'Expired';
                const qrBox = $('detailQr');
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
                qrBox.hidden = false;

                rows.replaceChildren();
                addRow('Visitor', item.name);
                addRow('Contact number', item.contact);
                addRow('Visit date', item.visit_date);
                addRow('Pass created', `${item.date} ${item.time}`);
                addRow('Valid until', item.valid_until);
                addRow('Status', item.state);

                openModal(detailModal, $('detailClose'));
            }

            /* ---------- Start (after everything above is defined) ---------- */
            const initialRemaining = parseInt(expiryEl.dataset.remaining, 10) || 0;
            if (initialRemaining > 0) startCountdown(initialRemaining);
        })();
    </script>
</body>

</html>