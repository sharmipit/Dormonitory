<?php
require_once '../config/session.php';
require_resident();
include('../config/db.php');
require_once '../config/qr.php';
require_once '../config/key-limit.php';

// The resident's latest key (active or expired), with the seconds left computed by MySQL
$activeKey = null;
try {
    $stmt = $pdo->prepare("
        SELECT qr_code, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS remaining
        FROM resident_qr
        WHERE resident_id = ? AND status = 'Active'
        ORDER BY qr_id DESC
        LIMIT 1");
    $stmt->execute([$_SESSION['id']]);
    $activeKey = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('digital-key error: ' . $e->getMessage());
}

// How many keys the resident may still generate today
$quota = ['limit' => KEY_DAILY_LIMIT, 'used' => 0, 'left' => KEY_DAILY_LIMIT, 'resets_in' => 86400];
try {
    $quota = key_usage_today($pdo, (int) $_SESSION['id']);
} catch (PDOException $e) {
    error_log('digital-key quota error: ' . $e->getMessage());
}
$limitReached = $quota['left'] <= 0;

$qrUrl = $activeKey ? qr_url($activeKey['qr_code']) : '';
$remaining = $activeKey ? max(0, (int) $activeKey['remaining']) : 0;
$isExpired = $activeKey && $remaining <= 0;
$frameState = !$activeKey ? 'idle' : ($isExpired ? 'expired' : '');
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Digital Key | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
    <link rel="stylesheet" href="../assets/css/sidebar-navbar-styles.css" />
    <link rel="stylesheet" href="../assets/css/components.css" />
    <link rel="stylesheet" href="../assets/css/shared-ui.css" />
    <link rel="stylesheet" href="../assets/css/resident/digital-key.css" />
</head>

<body>
    <div id="sidebar-navbar"></div>
    <div class="layout pg-key">
        <div class="main">
            <div class="page-grid">

                <!-- Digital key -->
                <section class="card key-card">
                    <div class="card-head">
                        <div class="icon-box"><i class="bi bi-key-fill"></i></div>
                        <div>
                            <h2>Your Digital Key</h2>
                            <p>Scan this code at any building entry point</p>
                        </div>
                    </div>

                    <div class="key-body">
                        <div class="qr-frame <?= $frameState ?>" id="qrFrame" data-idle="../assets/img/qr-idle.svg">
                            <img src="<?= $qrUrl ? htmlspecialchars($qrUrl) : '../assets/img/qr-idle.svg' ?>"
                                alt="<?= $qrUrl ? 'Digital Entry Key' : 'No active key' ?>">
                        </div>
                        <div class="qr-hint" id="qrHint" <?= $activeKey ? 'hidden' : '' ?>>No active key yet. Generate one below.</div>

                        <!-- Status, timer, button and allowance all share the QR code's width -->
                        <div class="key-controls">
                            <div class="key-status-grid">
                                <div class="status-box-pill">
                                    <span class="pill-label">STATUS</span>
                                    <div class="status-pill <?= !$activeKey ? 'inactive' : ($isExpired ? 'expired' : 'active') ?>" id="keyStatus">
                                        <?= !$activeKey ? 'INACTIVE' : ($isExpired ? 'EXPIRED' : 'ACTIVE') ?>
                                    </div>
                                </div>
                                <div class="status-box-pill">
                                    <span class="pill-label">EXPIRES</span>
                                    <div class="expiry-timer" id="keyTimer" data-remaining="<?= $remaining ?>">
                                        <?= !$activeKey ? 'No active key' : ($isExpired ? 'Expired' : '--') ?>
                                    </div>
                                </div>
                            </div>

                            <button id="btnGenerateKey" class="btn-generate-primary<?= $limitReached ? ' is-limit' : '' ?>" type="button">
                                <i class="bi <?= $limitReached ? 'bi-lock-fill' : 'bi-arrow-clockwise' ?>"></i>
                                <span><?= $limitReached ? 'Daily Limit Reached' : ($activeKey ? 'Generate New Key' : 'Generate Key') ?></span>
                            </button>

                            <div class="security-footer"><i class="bi bi-shield-check"></i> Encrypted Dynamic Access</div>
                        </div>
                    </div>
                </section>

                <!-- Recent transactions -->
                <section class="card history-card">
                    <div class="card-head">
                        <div class="icon-box"><i class="bi bi-clock-history"></i></div>
                        <div>
                            <h2>Recent Transactions</h2>
                            <p>Keys you generated and your entries &amp; exits</p>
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

    <!-- Transaction details -->
    <div class="dm-overlay" id="detailModal" role="dialog" aria-modal="true" aria-labelledby="detailTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll">
                <div class="dm-head">
                    <div class="dm-badge" id="detailIcon"><i class="bi bi-key-fill"></i></div>
                    <div>
                        <h3 class="dm-title" id="detailTitle">Transaction</h3>
                        <p class="dm-sub" id="detailSub"></p>
                    </div>
                    <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
                </div>
                <dl class="dm-rows" id="detailRows"></dl>
                <div class="dm-actions">
                    <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirm before using up a key -->
    <div class="dm-overlay" id="confirmModal" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll dm-center">
                <div class="dm-badge is-warn"><i class="bi bi-exclamation-circle-fill"></i></div>
                <h3 class="dm-title" id="confirmTitle"></h3>
                <p class="dm-text" id="confirmText"></p>
                <div class="dm-actions">
                    <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
                    <button type="button" class="dm-btn is-primary" id="confirmOk">Generate Key</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success / limit / error notice -->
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
            const confirmModal = $('confirmModal');
            const noticeModal = $('noticeModal');

            /* ---------- Notice ---------- */
            // kind: 'ok' | 'warn' | 'bad'
            function notice(kind, title, text) {
                const icons = { ok: 'bi-check-circle-fill', warn: 'bi-exclamation-triangle-fill', bad: 'bi-x-circle-fill' };
                $('noticeBadge').className = 'dm-badge is-' + kind;
                $('noticeIcon').className = 'bi ' + icons[kind];
                $('noticeTitle').textContent = title;
                $('noticeText').textContent = text;
                DM.open(noticeModal, $('noticeClose'));
            }

            /* ---------- Status badge (same look as the Resident Management details) ---------- */
            const STATE_TONE = { Active: 'is-ok', Expired: 'is-muted', Revoked: 'is-bad', Recorded: 'is-info' };
            function statusBadge(state) {
                return el('span', 'ui-badge ' + (STATE_TONE[state] || 'is-muted'), state);
            }

            /* ---------- Key + countdown ---------- */
            const frame = $('qrFrame');
            const pill = $('keyStatus');
            const timerEl = $('keyTimer');
            const btn = $('btnGenerateKey');
            const btnLabel = btn.querySelector('span');
            const btnIcon = btn.querySelector('i');
            let countdown = null;
            let generating = false;

            function setPill(state) {
                pill.className = 'status-pill ' + state;
                pill.textContent = state.toUpperCase();
            }

            const hint = $('qrHint');

            // state: 'active' | 'expired' | 'idle'. Idle shows the grey placeholder QR.
            function showQr(url, state) {
                frame.className = 'qr-frame' + (state === 'active' ? '' : ' ' + state);
                frame.replaceChildren();
                const img = el('img');
                img.alt = state === 'idle' ? 'No active key' : 'Digital Entry Key';
                img.src = url || frame.dataset.idle;
                frame.appendChild(img);
                hint.hidden = state !== 'idle';
            }

            const hasActiveKey = () => !frame.classList.contains('idle') && !frame.classList.contains('expired');

            // Counts down from the seconds the SERVER says are left, so it never depends on the PC's clock
            function startCountdown(seconds) {
                clearInterval(countdown);
                const endAt = Date.now() + seconds * 1000;
                const tick = () => {
                    const left = Math.max(0, Math.round((endAt - Date.now()) / 1000));
                    if (left <= 0) {
                        clearInterval(countdown);
                        setPill('expired');
                        timerEl.textContent = 'Expired';
                        frame.classList.add('expired');
                        syncButton();
                        loadTx(page);
                        return;
                    }
                    const h = Math.floor(left / 3600);
                    const m = Math.floor((left % 3600) / 60);
                    const s = left % 60;
                    timerEl.textContent = `${pad(h)}h ${pad(m)}m ${pad(s)}s`;
                };
                tick();
                countdown = setInterval(tick, 1000);
            }

            /* ---------- Daily allowance ---------- */
            const quotaInit = <?= json_encode($quota) ?>;
            let quota = { limit: quotaInit.limit, left: quotaInit.left };
            let resetEnd = Date.now() + quotaInit.resets_in * 1000;
            let resetTick = null;

            // "5h 12m" style wait time
            function fmtWait(seconds) {
                const mins = Math.max(1, Math.ceil(seconds / 60));
                const h = Math.floor(mins / 60);
                return h > 0 ? `${h}h ${mins % 60}m` : `${mins}m`;
            }
            const waitLeft = () => fmtWait(Math.max(0, Math.round((resetEnd - Date.now()) / 1000)));
            const limitText = () => `You've used all ${quota.limit} digital keys for today. New keys will be available in ${waitLeft()} (at 12:00 AM).`;

            // At the limit the button turns grey but stays clickable, so it can explain why
            function syncButton() {
                if (generating) return;
                const out = quota.left <= 0;
                btn.disabled = false;
                btn.classList.toggle('is-limit', out);
                btnIcon.className = 'bi ' + (out ? 'bi-lock-fill' : 'bi-arrow-clockwise');
                btnLabel.textContent = out ? 'Daily Limit Reached' : (frame.classList.contains('idle') ? 'Generate Key' : 'Generate New Key');
            }

            function startResetTimer(seconds) {
                clearInterval(resetTick);
                resetEnd = Date.now() + seconds * 1000;
                resetTick = setInterval(() => {
                    if (Date.now() < resetEnd) return;
                    // Midnight passed: the allowance is full again
                    quota.left = quota.limit;
                    resetEnd = Date.now() + 86400 * 1000;
                    syncButton();
                }, 1000);
            }

            function setQuota(q) {
                quota = { limit: q.limit, left: q.left };
                startResetTimer(q.resets_in);
                syncButton();
            }

            async function generateKey() {
                generating = true;
                btn.disabled = true;
                btnIcon.className = 'bi bi-arrow-repeat bi-spin';
                btnLabel.textContent = 'Generating...';
                try {
                    const res = await fetch('generate-key.php', { method: 'POST', headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (data.quota) setQuota(data.quota);

                    if (data.limit_reached) {
                        notice('warn', 'Daily limit reached', limitText());
                        return;
                    }
                    if (!res.ok || !data.success) throw new Error(data.message || 'Could not generate a key.');

                    showQr(data.qr_url, 'active');
                    setPill('active');
                    startCountdown(data.expires_in);
                    loadTx(1);
                    notice('ok', 'Success!', data.quota.left > 0
                        ? `Your new digital key is ready. You have ${data.quota.left} of ${data.quota.limit} keys left today.`
                        : 'Your new digital key is ready. That was your last key for today. More become available at 12:00 AM.');
                } catch (err) {
                    notice('bad', 'Error', err instanceof SyntaxError ? 'Please refresh the page and log in again.' : err.message);
                } finally {
                    generating = false;
                    syncButton();
                }
            }

            // Ask first when generating would replace a working key or use up the last key of the day
            btn.addEventListener('click', () => {
                if (quota.left <= 0) {
                    notice('warn', 'Daily limit reached', limitText());
                    return;
                }
                const active = hasActiveKey();
                const last = quota.left === 1;
                if (!active && !last) {
                    generateKey();
                    return;
                }
                $('confirmTitle').textContent = active ? 'Generate a new key?' : 'Use your last key today?';
                const parts = [];
                if (active) parts.push('Your current key will stop working right away.');
                parts.push(last
                    ? 'This is your last key for today. More become available at 12:00 AM.'
                    : `This uses 1 of your ${quota.left} remaining keys today, leaving ${quota.left - 1}.`);
                $('confirmText').textContent = parts.join(' ');
                DM.open(confirmModal, $('confirmOk'));
            });
            $('confirmOk').addEventListener('click', () => {
                DM.close(confirmModal);
                generateKey();
            });

            /* ---------- Recent transactions ---------- */
            const list = $('txList');
            const countEl = $('txCount');
            const prev = $('txPrev');
            const next = $('txNext');
            const pageEl = $('txPage');
            let page = 1;
            let totalPages = 1;

            const KIND = {
                key:   { icon: 'bi-key-fill',          title: 'Key Generated', type: 'Digital key generated' },
                entry: { icon: 'bi-box-arrow-in-right', title: 'Entry Logged',  type: 'Building entry' },
                exit:  { icon: 'bi-box-arrow-right',    title: 'Exit Logged',   type: 'Building exit' },
            };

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
                const k = KIND[item.kind];
                const b = el('button', 'tx-item');
                b.type = 'button';

                const icon = el('div', 'icon-box');
                icon.appendChild(el('i', 'bi ' + k.icon));

                const text = el('div', 'tx-text');
                text.appendChild(el('strong', '', k.title));
                text.appendChild(el('small', '', `${item.date} \u2022 ${item.time}`));

                b.append(icon, text);
                if (item.kind === 'key') b.appendChild(statusBadge(item.state));
                b.appendChild(el('i', 'bi bi-chevron-right tx-chevron'));
                b.addEventListener('click', () => openDetail(item));
                return b;
            }

            function render(data) {
                page = data.page;
                totalPages = data.total_pages;
                list.replaceChildren();

                if (!data.items.length) {
                    list.appendChild(emptyState('bi-inbox', 'No transactions yet', 'Generate a key to get started. Your entries and exits will show up here too.'));
                } else {
                    data.items.forEach((item) => list.appendChild(row(item)));
                }

                countEl.textContent = `Showing ${data.items.length} of ${data.total}`;
                pageEl.textContent = `Page ${page}`;
                prev.disabled = page <= 1;
                next.disabled = page >= totalPages;
            }

            async function loadTx(p) {
                try {
                    const res = await fetch('key-transactions.php?page=' + p, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.message);
                    render(data);
                } catch (err) {
                    list.replaceChildren(emptyState('bi-exclamation-triangle', 'Could not load transactions', 'Please refresh the page and try again.'));
                    prev.disabled = next.disabled = true;
                }
            }

            prev.addEventListener('click', () => loadTx(page - 1));
            next.addEventListener('click', () => loadTx(page + 1));
            loadTx(1);

            /* ---------- Details modal ---------- */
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
                const k = KIND[item.kind];
                $('detailIcon').replaceChildren(el('i', 'bi ' + k.icon));
                $('detailTitle').textContent = k.title;
                $('detailSub').textContent = `${item.date} \u2022 ${item.time}`;

                rows.replaceChildren();
                addRow('Type', k.type);
                addRow('Date', item.date);
                addRow('Time', item.time);
                if (item.kind === 'key') {
                    addRow('Status', statusBadge(item.state));
                    addRow('Valid until', item.expires);
                    addRow('Reference', item.ref);
                } else {
                    addRow('Room', item.room ? 'Room ' + item.room : null);
                    addRow('Status', statusBadge('Recorded'));
                }

                DM.open(detailModal);
            }

            /* ---------- Start (after everything above is defined) ---------- */
            startResetTimer(quotaInit.resets_in);
            syncButton();
            const initialRemaining = parseInt(timerEl.dataset.remaining, 10) || 0;
            if (initialRemaining > 0) startCountdown(initialRemaining);
        })();
    </script>
</body>

</html>
