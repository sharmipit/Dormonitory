<?php
require_once '../config/session.php';
require_admin(); // this page used to be open to anyone who knew the URL
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Announcements | Dormonitory</title>
  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/announcements.css" />
</head>


<body>
  <div id="sidebar-navbar"></div>

  <div class="layout pg-ann">
    <div class="main">
      <button class="add-res-btn">
        <i class="bi bi-plus-lg"></i> New Announcement
      </button>

      <div class="ann-wrap">
        <div class="ann-topbar">
          <div class="search">
            <i class="bi bi-search"></i>
            <input type="text" placeholder="Search announcements..." id="ann-search-input">
          </div>

          <select id="ann-filter" class="ui-select" data-ui="filter" aria-label="Filter by category">
            <option value="all">All Categories</option>
            <option value="maintenance">Maintenance</option>
            <option value="community">Community</option>
            <option value="security">Security</option>
          </select>
        </div>

        <div class="ann-table-head">
          <span>Announcement</span>
          <span>Category</span>
          <span>Date</span>
          <span>Actions</span>
        </div>

        <div id="ann-body"></div>

        <div class="ui-foot">
          <span class="ui-count" id="ann-count">Showing 0 of 0</span>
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
    // Still static for now: this data will move to the database later
    const ALL_DATA = [
      { id: 1, img: '../assets/img/img1.png', title: 'Maintenance Notice', desc: 'Elevator maintenance scheduled for tomorrow between 9AM and 12PM.', category: 'maintenance', date: '2 hours ago', sortDate: '2026-04-29T12:00:00' },

      { id: 8, img: '../assets/img/img5.png', title: 'Fire Drill Schedule', desc: 'A mandatory fire drill will be conducted this Friday at 10:00 AM. All residents must participate.', category: 'maintenance', date: 'Today', sortDate: '2026-04-29T09:00:00' },

      { id: 9, img: '../assets/img/img6.png', title: 'Internet Maintenance', desc: 'Temporary internet downtime will occur tonight from 12AM to 3AM due to system upgrades.', category: 'maintenance', date: 'Today', sortDate: '2026-04-29T00:00:00' },

      { id: 2, img: '../assets/img/img2.png', title: 'Community Event', desc: 'Rooftop BBQ this Friday at 6:00 PM. Bring your own drinks!', category: 'community', date: '2 days ago', sortDate: '2026-04-27T18:00:00' },

      { id: 3, img: '../assets/img/img3.png', title: 'New Gym Equipment', desc: 'We have just installed new treadmills and weight benches in the gym.', category: 'community', date: '3 days ago', sortDate: '2026-04-26T10:00:00' },

      { id: 10, img: '../assets/img/img9.png', title: 'Updated Visitor Policy', desc: 'All visitors must now register at the front desk and present valid ID before entry.', category: 'security', date: 'Yesterday', sortDate: '2026-04-28T08:00:00' },

      { id: 4, img: '../assets/img/img4.png', title: 'Security Update', desc: 'Following a recent security review, we would like to remind all residents to always secure their rooms and report suspicious activity.', category: 'security', date: 'April 02, 2026', sortDate: '2026-04-02T09:00:00' },

      { id: 5, img: '../assets/img/img10.png', title: 'Water Supply Notice', desc: 'Water supply will be interrupted on Saturday from 8AM to 2PM.', category: 'maintenance', date: 'April 01, 2026', sortDate: '2026-04-01T08:00:00' },

      { id: 6, img: '../assets/img/img7.png', title: 'Welcome New Residents', desc: 'Please join us in welcoming the new families who moved in this week.', category: 'community', date: 'March 30, 2026', sortDate: '2026-03-30T10:00:00' },

      { id: 7, img: '../assets/img/img8.png', title: 'Parking Reminder', desc: 'Please ensure your vehicles are parked in designated spots only.', category: 'security', date: 'March 28, 2026', sortDate: '2026-03-28T08:00:00' }
    ];

    const PER_PAGE = 5;
    let currentPage = 1;
    let currentFilter = 'all';
    let searchQ = '';

    const $ = (id) => document.getElementById(id);

    // Escapes text before it goes into innerHTML (matters once this data comes from the database)
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function getFiltered() {
      return ALL_DATA
        .filter(a => {
          const matchCat = currentFilter === 'all' || a.category === currentFilter;
          const matchQ = !searchQ || a.title.toLowerCase().includes(searchQ) || a.desc.toLowerCase().includes(searchQ);
          return matchCat && matchQ;
        })
        .sort((a, b) => new Date(b.sortDate) - new Date(a.sortDate)); // newest first
    }

    function emptyState() {
      const filtered = searchQ || currentFilter !== 'all';
      return `
        <div class="dm-empty">
          <div class="dm-empty-icon"><i class="bi ${filtered ? 'bi-search' : 'bi-megaphone'}"></i></div>
          <strong>${filtered ? 'No announcements found' : 'No announcements yet'}</strong>
          <p>${filtered ? 'Nothing matches your search or category. Try changing the filters.' : 'Announcements you post will appear here.'}</p>
        </div>`;
    }

    function renderRows() {
      const filtered = getFiltered();
      const total = filtered.length;
      const totalPages = Math.ceil(total / PER_PAGE) || 1;
      if (currentPage > totalPages) currentPage = 1;

      const start = (currentPage - 1) * PER_PAGE;
      const pageData = filtered.slice(start, start + PER_PAGE);

      $('ann-body').innerHTML = total === 0 ? emptyState() : pageData.map(a => `
        <div class="ann-row">
          <div class="ann-item">
            <img class="ann-thumb" src="${esc(a.img)}" alt="${esc(a.title)}">
            <div>
              <div class="ann-title" title="${esc(a.title)}">${esc(a.title)}</div>
              <div class="ann-desc" title="${esc(a.desc)}">${esc(a.desc)}</div>
            </div>
          </div>
          <div>
            <span class="ann-badge">${esc(a.category)}</span>
          </div>

          <div class="ann-date">
            <i class="bi bi-clock"></i> ${esc(a.date)}
          </div>

          <div class="ann-actions">
            <button class="ann-menu-btn" aria-label="More actions">
              <i class="bi bi-three-dots-vertical"></i>
            </button>
          </div>
        </div>
        `).join('');

      $('ann-count').textContent = `Showing ${pageData.length} of ${total}`;
      $('page-label').textContent = `Page ${currentPage}`;
      $('prev-btn').disabled = currentPage <= 1;
      $('next-btn').disabled = currentPage >= totalPages;
    }

    $('prev-btn').addEventListener('click', () => { if (currentPage > 1) { currentPage--; renderRows(); } });
    $('next-btn').addEventListener('click', () => {
      const totalPages = Math.ceil(getFiltered().length / PER_PAGE) || 1;
      if (currentPage < totalPages) { currentPage++; renderRows(); }
    });

    $('ann-search-input').addEventListener('input', e => {
      searchQ = e.target.value.toLowerCase().trim();
      currentPage = 1;
      renderRows();
    });

    // The dropdown fires a normal "change" event on the real select
    $('ann-filter').addEventListener('change', e => {
      currentFilter = e.target.value;
      currentPage = 1;
      renderRows();
    });

    renderRows();
  </script>

  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
</body>

</html>
