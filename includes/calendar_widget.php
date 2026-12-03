<?php
/**
 * Reusable interactive monthly calendar widget for Admin & Volunteer schedules.
 *
 * Each event item expects:
 *   - date: 'YYYY-MM-DD'
 *   - time: '8:00 AM – 12:00 PM' (or 'Time TBA')
 *   - short_time: '8:00 AM' (optional)
 *   - title: string
 *   - venue: string
 *   - status: 'open'|'ongoing'|'completed'|'pending'|'accepted'|'assigned'|'draft'|'postponed'|'cancelled'
 *   - status_label: string
 *   - meta: string (e.g. 'Role: Photographer' or '12/15 volunteers')
 *   - url: string (link to open activity)
 *   - action_label: string (e.g. 'Manage' or 'View Details')
 *   - cert_url: string|null (optional certificate download URL)
 */
function render_activity_calendar(string $id, array $events, array $opts = []): void {
    static $stylesPrinted = false;
    $title = $opts['title'] ?? 'Activity Schedule Calendar';
    $subtitle = $opts['subtitle'] ?? 'Click any highlighted date to inspect the activity schedule and time.';
    $emptyMsg = $opts['empty'] ?? 'No scheduled activities for this month.';

    // Determine initial month: current month if it has events, otherwise the earliest upcoming or latest event month
    $todayYm = date('Y-m');
    $initialDate = date('Y-m-01');
    $hasThisMonth = false;
    $upcoming = null;
    $latest = null;
    foreach ($events as $ev) {
        $d = (string)($ev['date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) continue;
        if (substr($d, 0, 7) === $todayYm) $hasThisMonth = true;
        if ($d >= date('Y-m-d') && ($upcoming === null || $d < $upcoming)) $upcoming = $d;
        if ($latest === null || $d > $latest) $latest = $d;
    }
    if (!$hasThisMonth) {
        if ($upcoming) $initialDate = substr($upcoming, 0, 7) . '-01';
        elseif ($latest) $initialDate = substr($latest, 0, 7) . '-01';
    }

    if (!$stylesPrinted):
        $stylesPrinted = true; ?>
<style>
  .ev-cal-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.2rem 1.3rem;
    box-shadow: 0 3px 12px rgba(17, 24, 39, 0.03);
  }
  .ev-cal-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: .9rem;
  }
  .ev-cal-nav {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
  }
  .ev-cal-month {
    font-family: var(--serif);
    font-size: 1.15rem;
    font-weight: 700;
    color: #111827;
    min-width: 145px;
    text-align: center;
  }
  .ev-cal-btn {
    border: 1px solid var(--line);
    background: #FAFBFD;
    color: #344054;
    border-radius: 8px;
    padding: .36rem .65rem;
    font-size: .78rem;
    font-weight: 700;
    cursor: pointer;
    transition: all .14s;
  }
  .ev-cal-btn:hover { border-color: var(--maroon-800); color: var(--maroon-800); background: #FDF2F4; }
  .ev-cal-legend {
    display: flex;
    gap: .8rem;
    flex-wrap: wrap;
    font-size: .73rem;
    color: var(--muted);
    margin-bottom: .75rem;
  }
  .ev-cal-dot {
    width: 9px; height: 9px; border-radius: 50%; display: inline-block; margin-right: .3rem; vertical-align: middle;
  }
  .ev-cal-weekdays {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 5px;
    margin-bottom: 5px;
    text-align: center;
    font-size: .68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--muted);
  }
  .ev-cal-weekdays > div {
    min-width: 0;
    padding: .25rem 0;
  }
  .ev-cal-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 5px;
  }
  .ev-cal-cell {
    min-width: 0;
    min-height: 78px;
    overflow: hidden;
    border: 1px solid #ECEEF4;
    border-radius: 9px;
    padding: .35rem .4rem;
    background: #fff;
    display: flex;
    flex-direction: column;
    gap: 3px;
    transition: border-color .14s, background .14s;
  }
  .ev-cal-cell.empty { background: #FAFBFD; border-color: transparent; }
  .ev-cal-cell.today { border-color: var(--gold-500); background: #FFFDF7; }
  .ev-cal-cell.has-ev { cursor: pointer; }
  .ev-cal-cell.has-ev:hover,
  .ev-cal-cell.selected { border-color: var(--maroon-800); background: #FDF6F7; }
  .ev-cal-day {
    font-size: .75rem;
    font-weight: 700;
    color: #374151;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .ev-cal-cell.today .ev-cal-day span:first-child {
    background: var(--maroon-800);
    color: #fff;
    width: 21px; height: 21px;
    border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .7rem;
  }
  .ev-cal-pill {
    display: block;
    width: 100%;
    max-width: 100%;
    font-size: .65rem;
    font-weight: 700;
    padding: 2px 5px;
    border-radius: 5px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.3;
  }
  .ev-cal-pill.ongoing, .ev-cal-pill.open, .ev-cal-pill.accepted, .ev-cal-pill.assigned {
    background: #FDF2F4; color: #731022; border-left: 2.5px solid #5D0B1B;
  }
  .ev-cal-pill.completed {
    background: #ECFDF5; color: #065F46; border-left: 2.5px solid #059669;
  }
  .ev-cal-pill.pending, .ev-cal-pill.postponed, .ev-cal-pill.draft {
    background: #FEF3C7; color: #92400E; border-left: 2.5px solid #D97706;
  }
  .ev-cal-pill.cancelled {
    background: #FEE2E2; color: #991B1B; border-left: 2.5px solid #DC2626;
  }
  .ev-cal-detail {
    margin-top: .95rem;
    padding-top: .9rem;
    border-top: 1px solid var(--line);
  }
  .ev-cal-detail-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: .65rem;
    padding: .7rem .9rem;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: #FAFBFD;
    margin-top: .5rem;
  }
  @media (max-width: 640px) {
    .ev-cal-card { padding: .9rem .8rem; }
    .ev-cal-head { flex-direction: column; align-items: stretch; gap: .6rem; }
    .ev-cal-nav { justify-content: space-between; width: 100%; }
    .ev-cal-month { min-width: 0; flex: 1; font-size: 1rem; }
    .ev-cal-weekdays { gap: 3px; font-size: .62rem; }
    .ev-cal-grid { gap: 3px; }
    .ev-cal-cell { min-height: 52px; padding: .22rem; border-radius: 7px; }
    .ev-cal-day { font-size: .68rem; }
    .ev-cal-pill { font-size: .56rem; padding: 1px 3px; border-left-width: 2px; }
    .ev-cal-detail-item { flex-direction: column; align-items: flex-start; }
  }
</style>
<?php endif; ?>

<div class="ev-cal-card" id="<?= e($id) ?>">
  <div class="ev-cal-head">
    <div>
      <h2 style="margin:0;font-size:1.18rem"><i class="far fa-calendar-days" style="color:var(--maroon-800)"></i> <?= e($title) ?></h2>
      <div class="hint" style="margin:.12rem 0 0;font-size:.8rem"><?= e($subtitle) ?></div>
    </div>
    <div class="ev-cal-nav">
      <button type="button" class="ev-cal-btn" data-cal-prev>&larr;</button>
      <div class="ev-cal-month" data-cal-label></div>
      <button type="button" class="ev-cal-btn" data-cal-next>&rarr;</button>
      <button type="button" class="ev-cal-btn" data-cal-today>Today</button>
    </div>
  </div>

  <div class="ev-cal-legend">
    <span><i class="ev-cal-dot" style="background:#5D0B1B"></i>Ongoing / Open</span>
    <span><i class="ev-cal-dot" style="background:#059669"></i>Completed</span>
    <span><i class="ev-cal-dot" style="background:#D97706"></i>Pending / Draft</span>
  </div>

  <div class="ev-cal-weekdays">
    <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
  </div>
  <div class="ev-cal-grid" data-cal-grid></div>

  <div class="ev-cal-detail" data-cal-detail></div>
</div>

<script>
(function () {
  const root = document.getElementById(<?= json_encode($id) ?>);
  if (!root) return;
  const events = <?= json_encode(array_values($events), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const emptyMsg = <?= json_encode($emptyMsg) ?>;
  const todayStr = <?= json_encode(date('Y-m-d')) ?>;

  const byDate = {};
  events.forEach(ev => {
    if (!ev.date) return;
    if (!byDate[ev.date]) byDate[ev.date] = [];
    byDate[ev.date].push(ev);
  });

  const parts = <?= json_encode($initialDate) ?>.split('-').map(Number);
  let curYear = parts[0], curMonth = parts[1] - 1;
  let selectedDate = null;

  const monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
  const gridEl = root.querySelector('[data-cal-grid]');
  const labelEl = root.querySelector('[data-cal-label]');
  const detailEl = root.querySelector('[data-cal-detail]');

  function esc(s) {
    const d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function pad(n) { return n < 10 ? '0' + n : '' + n; }

  function renderDetail(dateStr) {
    if (!dateStr) {
      // Show all events in currently displayed month as a concise summary
      const ym = curYear + '-' + pad(curMonth + 1);
      const monthEvs = events.filter(e => e.date && e.date.startsWith(ym)).sort((a, b) => a.date.localeCompare(b.date));
      if (!monthEvs.length) {
        detailEl.innerHTML = `<div class="hint" style="font-size:.82rem">${esc(emptyMsg)}</div>`;
        return;
      }
      detailEl.innerHTML = `<div style="font-size:.76rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)">Scheduled in ${monthNames[curMonth]} ${curYear} (${monthEvs.length})</div>` +
        monthEvs.map(renderItem).join('');
      return;
    }
    const list = byDate[dateStr] || [];
    const dtObj = new Date(dateStr + 'T00:00:00');
    const niceDate = dtObj.toLocaleDateString('en-US', { weekday: 'short', month: 'long', day: 'numeric', year: 'numeric' });
    detailEl.innerHTML = `<div style="display:flex;justify-content:space-between;align-items:center"><span style="font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--maroon-800)">${esc(niceDate)}</span><button type="button" class="ev-cal-btn" style="padding:.2rem .5rem;font-size:.72rem" data-cal-clear>Show Full Month</button></div>` +
      (list.length ? list.map(renderItem).join('') : `<div class="hint" style="margin-top:.4rem;font-size:.82rem">No activities scheduled on this date.</div>`);
    const clr = detailEl.querySelector('[data-cal-clear]');
    if (clr) clr.addEventListener('click', () => { selectedDate = null; render(); });
  }

  function renderItem(ev) {
    const certBtn = ev.cert_url ? `<a class="btn btn-gold btn-sm" href="${esc(ev.cert_url)}" target="_blank"><i class="fas fa-download"></i> Certificate</a>` : '';
    const linkBtn = ev.url ? `<a class="btn btn-outline btn-sm" href="${esc(ev.url)}">${esc(ev.action_label || 'Open')} &rarr;</a>` : '';
    return `
      <div class="ev-cal-detail-item">
        <div>
          <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
            <strong style="color:#111827;font-size:.92rem">${esc(ev.title)}</strong>
            <span class="chip chip-${esc(ev.status)}">${esc(ev.status_label || ev.status)}</span>
          </div>
          <div class="hint" style="font-size:.78rem;margin-top:.2rem">
            <i class="far fa-calendar"></i> ${esc(ev.date_nice || ev.date)} &bull;
            <i class="far fa-clock"></i> ${esc(ev.time || 'Time TBA')} &bull;
            <i class="fas fa-location-dot"></i> ${esc(ev.venue || 'Venue TBA')}
            ${ev.meta ? ' &bull; ' + esc(ev.meta) : ''}
          </div>
        </div>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">${certBtn}${linkBtn}</div>
      </div>`;
  }

  function render() {
    labelEl.textContent = monthNames[curMonth] + ' ' + curYear;
    const firstDow = new Date(curYear, curMonth, 1).getDay();
    const daysInMonth = new Date(curYear, curMonth + 1, 0).getDate();
    let html = '';
    for (let i = 0; i < firstDow; i++) html += '<div class="ev-cal-cell empty"></div>';
    for (let d = 1; d <= daysInMonth; d++) {
      const ds = curYear + '-' + pad(curMonth + 1) + '-' + pad(d);
      const list = byDate[ds] || [];
      const cls = ['ev-cal-cell'];
      if (ds === todayStr) cls.push('today');
      if (list.length) cls.push('has-ev');
      if (ds === selectedDate) cls.push('selected');

      const pills = list.slice(0, 2).map(ev => {
        const prefix = ev.short_time ? ev.short_time + ' ' : '';
        return `<div class="ev-cal-pill ${esc(ev.status)}" title="${esc(prefix + ev.title)}">${esc(prefix + ev.title)}</div>`;
      }).join('');
      const more = list.length > 2 ? `<div class="hint" style="font-size:.64rem;font-weight:700">+${list.length - 2} more</div>` : '';
      html += `<div class="${cls.join(' ')}" data-date="${ds}"><div class="ev-cal-day"><span>${d}</span>${list.length ? `<span style="font-size:.64rem;color:var(--maroon-800)">${list.length}</span>` : ''}</div>${pills}${more}</div>`;
    }
    gridEl.innerHTML = html;
    gridEl.querySelectorAll('.ev-cal-cell.has-ev').forEach(cell => {
      cell.addEventListener('click', () => {
        selectedDate = cell.dataset.date;
        render();
      });
    });
    renderDetail(selectedDate);
  }

  root.querySelector('[data-cal-prev]').addEventListener('click', () => {
    curMonth--; if (curMonth < 0) { curMonth = 11; curYear--; } selectedDate = null; render();
  });
  root.querySelector('[data-cal-next]').addEventListener('click', () => {
    curMonth++; if (curMonth > 11) { curMonth = 0; curYear++; } selectedDate = null; render();
  });
  root.querySelector('[data-cal-today]').addEventListener('click', () => {
    const t = todayStr.split('-').map(Number);
    curYear = t[0]; curMonth = t[1] - 1; selectedDate = null; render();
  });

  render();
})();
</script>
<?php }
