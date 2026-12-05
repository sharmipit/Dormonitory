<?php
require_once '../config/session.php';
require_admin(); // this page used to be open to anyone who knew the URL
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Security Center | Dormonitory</title>

  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/security-center.css" />
</head>

<body>

  <div id="sidebar-navbar"></div>

  <div class="layout pg-sec">
    <div class="main">

      <div class="alerts-top-bar">
        <button class="alert-top-btn"><i class="bi bi-shield-check"></i>Emergency Protocol</button>
        <button class="alert-top-btn"><i class="bi bi-file-earmark-text"></i>Generate Report</button>
      </div>

      <div class="ann-wrap">

        <div class="ann-topbar">

          <div class="search">
            <i class="bi bi-search"></i>
            <input type="text" placeholder="Search alerts..." id="alert-search">
          </div>

          <select id="alert-filter" class="ui-select" data-ui="filter" aria-label="Filter by severity">
            <option value="all">All Severity</option>
            <option value="critical">Critical</option>
            <option value="warning">Warning</option>
            <option value="info">Information</option>
          </select>

        </div>

        <div class="ann-table-head">
          <span>Alert</span>
          <span>Severity</span>
          <span>Date</span>
          <span>Actions</span>
        </div>

        <div id="alert-body"></div>

        <div class="ui-foot">
          <span class="ui-count" id="alert-count">Showing 0 of 0</span>
          <div class="ui-pager">
            <button type="button" class="ui-pg-btn" id="prev-btn" disabled><i class="bi bi-chevron-left"></i> Back</button>
            <span class="ui-pg-label" id="page-label">Page 1</span>
            <button type="button" class="ui-pg-btn" id="next-btn" disabled>Next <i class="bi bi-chevron-right"></i></button>
          </div>
        </div>

      </div>
    </div>
  </div>

  <script src="/Dormonitory/assets/js/dm-select.js"></script>
  <script>
    // Still static for now: these alerts will come from the database later
    const ALERTS = [
      { title: 'Unauthorized QR Code Scanned', desc: 'Unrecognized QR code at South Gate.', severity: 'critical', date: '5 mins ago' },
      { title: 'Expired QR Code Used', desc: 'Attempted entry using expired QR.', severity: 'warning', date: '17 mins ago' },
      { title: 'Repeated Invalid QR Attempts', desc: 'Multiple failed scans at Room 102.', severity: 'critical', date: '2 hours ago' },
      { title: 'Visitor QR Code Expired', desc: 'Visitor QR needs re-issuance.', severity: 'info', date: '3 hours ago' },
      { title: 'Late Entry Flag', desc: 'Entry after curfew detected.', severity: 'warning', date: '14 hours ago' },
      { title: 'Suspicious Door Access Attempt', desc: 'Forced entry detected at Room 205.', severity: 'critical', date: 'Yesterday' },
      { title: 'Multiple Failed Login Attempts', desc: '5 failed admin logins from unknown IP.', severity: 'warning', date: 'Yesterday' },
      { title: 'Camera Offline Detected', desc: 'CCTV camera near North Hall is offline.', severity: 'info', date: '2 days ago' },
      { title: 'Unauthorized Visitor Detected', desc: 'Unknown person entered lobby.', severity: 'critical', date: '2 days ago' },
      { title: 'Emergency Exit Opened', desc: 'Emergency exit opened without alarm.', severity: 'warning', date: '3 days ago' }
    ];

    const PER_PAGE = 5;
    let page = 1;
    let filter = 'all';
    let search = '';

    const $ = (id) => document.getElementById(id);

    // Escapes text before it goes into innerHTML (matters once this data comes from the database)
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const SEVERITIES = ['critical', 'warning', 'info'];

    function getData() {
      return ALERTS.filter(a => {
        const matchFilter = filter === 'all' || a.severity === filter;
        const matchSearch =
          a.title.toLowerCase().includes(search) ||
          a.desc.toLowerCase().includes(search);

        return matchFilter && matchSearch;
      });
    }

    function emptyState() {
      const filtered = search || filter !== 'all';
      return `
        <div class="dm-empty">
          <div class="dm-empty-icon"><i class="bi ${filtered ? 'bi-search' : 'bi-shield-check'}"></i></div>
          <strong>${filtered ? 'No alerts found' : 'All clear'}</strong>
          <p>${filtered ? 'No alert matches your search or severity filter.' : 'There are no security alerts right now.'}</p>
        </div>`;
    }

    function render() {
      const data = getData();
      const total = data.length;
      const totalPages = Math.ceil(total / PER_PAGE) || 1;

      if (page > totalPages) page = 1;

      const start = (page - 1) * PER_PAGE;
      const paginated = data.slice(start, start + PER_PAGE);

      $('alert-body').innerHTML = total === 0 ? emptyState() : paginated.map(a => {
        const sev = SEVERITIES.includes(a.severity) ? a.severity : 'info';
        return `
    <div class="ann-row">

      <div class="ann-item">
        <div class="alert-inline-icon ${sev}">
          <i class="bi bi-exclamation-circle"></i>
        </div>
        <div>
          <div class="ann-title" title="${esc(a.title)}">${esc(a.title)}</div>
          <div class="ann-desc" title="${esc(a.desc)}">${esc(a.desc)}</div>
        </div>
      </div>

      <div>
        <span class="ann-badge ${sev}">${sev}</span>
      </div>

      <div class="ann-date">
        <i class="bi bi-clock"></i> ${esc(a.date)}
      </div>

      <div class="ann-actions">
        <button class="ann-menu-btn" aria-label="More actions">
          <i class="bi bi-three-dots-vertical"></i>
        </button>
      </div>

    </div>`;
      }).join('');

      $('alert-count').textContent = `Showing ${paginated.length} of ${total}`;
      $('page-label').textContent = `Page ${page}`;
      $('prev-btn').disabled = page <= 1;
      $('next-btn').disabled = page >= totalPages;
    }

    $('alert-search').addEventListener('input', e => {
      search = e.target.value.toLowerCase().trim();
      page = 1;
      render();
    });

    // The dropdown fires a normal "change" event on the real select
    $('alert-filter').addEventListener('change', e => {
      filter = e.target.value;
      page = 1;
      render();
    });

    $('prev-btn').addEventListener('click', () => {
      if (page > 1) {
        page--;
        render();
      }
    });

    $('next-btn').addEventListener('click', () => {
      const totalPages = Math.ceil(getData().length / PER_PAGE) || 1;

      if (page < totalPages) {
        page++;
        render();
      }
    });

    render();
  </script>
  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>

</body>

</html>
