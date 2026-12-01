<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
require __DIR__ . '/../../includes/calendar_widget.php';
$u = require_admin();

$q = trim((string)($_GET['q'] ?? ''));
$tab = trim((string)($_GET['tab'] ?? 'all'));
if (!in_array($tab, ['all', 'ongoing', 'completed', 'other'], true)) $tab = 'all';
$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));
$view = ($_GET['view'] ?? 'cards') === 'calendar' ? 'calendar' : 'cards';

// Counts for quick filter tabs
$counts = [
    'all' => (int)q('SELECT COUNT(*) FROM extension_activity')->fetchColumn(),
    'ongoing' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing')")->fetchColumn(),
    'completed' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status='completed'")->fetchColumn(),
    'other' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('draft','postponed','cancelled')")->fetchColumn(),
];

$where = ['1=1'];
$p = [];
if ($q !== '') {
    $where[] = '(x.title LIKE ? OR x.activity_code LIKE ? OR x.venue LIKE ? OR x.team_lead_name LIKE ?)';
    $l = '%' . $q . '%';
    array_push($p, $l, $l, $l, $l);
}
if ($tab === 'ongoing') {
    $where[] = "x.status IN ('open','ongoing')";
} elseif ($tab === 'completed') {
    $where[] = "x.status='completed'";
} elseif ($tab === 'other') {
    $where[] = "x.status IN ('draft','postponed','cancelled')";
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session sf WHERE sf.activity_id=x.activity_id AND sf.session_date >= ?)';
    $p[] = $dateFrom;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session st WHERE st.activity_id=x.activity_id AND st.session_date <= ?)';
    $p[] = $dateTo;
}

$activities = q(activity_card_sql(implode(' AND ', $where), 'd DESC, x.activity_id DESC'), $p)->fetchAll();

// Build calendar events from all matching sessions
$calEvents = [];
if ($activities) {
    $actIds = array_map(fn($a) => (int)$a['activity_id'], $activities);
    $in = implode(',', array_fill(0, count($actIds), '?'));
    $actMap = [];
    foreach ($activities as $a) $actMap[(int)$a['activity_id']] = $a;
    $sessions = q("SELECT activity_id, session_date, start_time, end_time FROM activity_session WHERE activity_id IN ($in) ORDER BY session_date ASC, start_time ASC", $actIds)->fetchAll();
    foreach ($sessions as $s) {
        $a = $actMap[(int)$s['activity_id']] ?? null;
        if (!$a) continue;
        $timeRange = $s['start_time'] ? fmt_time($s['start_time']) . ($s['end_time'] ? ' – ' . fmt_time($s['end_time']) : '') : 'Time TBA';
        $calEvents[] = [
            'date' => $s['session_date'],
            'date_nice' => fmt_date($s['session_date']),
            'time' => $timeRange,
            'short_time' => $s['start_time'] ? date('g:iA', strtotime($s['start_time'])) : '',
            'title' => $a['title'],
            'venue' => $a['venue'] ?: 'Venue TBA',
            'status' => $a['status'],
            'status_label' => status_label($a['status']),
            'meta' => (int)$a['filled'] . '/' . (int)$a['volunteers_needed'] . ' volunteers',
            'url' => '/admin/activity.php?id=' . (int)$a['activity_id'],
            'action_label' => 'Manage',
        ];
    }
}

$mkUrl = function (array $overrides) use ($q, $tab, $dateFrom, $dateTo, $view): string {
    $params = array_filter([
        'tab' => $overrides['tab'] ?? $tab,
        'view' => $overrides['view'] ?? $view,
        'q' => $overrides['q'] ?? $q,
        'from' => $overrides['from'] ?? $dateFrom,
        'to' => $overrides['to'] ?? $dateTo,
    ], fn($v) => $v !== '' && $v !== 'all' && $v !== 'cards');
    return '/admin/activities.php' . ($params ? '?' . http_build_query($params) : '');
};

page_header('Extension Activities', 'admin');
?>
<style>
  .act-tab-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: .9rem;
  }
  .act-pills {
    display: flex;
    gap: .4rem;
    flex-wrap: wrap;
  }
  .act-pill {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .46rem .9rem;
    border-radius: 999px;
    font-size: .8rem;
    font-weight: 700;
    background: #fff;
    color: #344054;
    border: 1px solid var(--line);
    transition: all .14s;
  }
  .act-pill:hover { border-color: var(--maroon-800); color: var(--maroon-800); }
  .act-pill.active { background: var(--maroon-800); color: #fff; border-color: var(--maroon-800); }
  .act-pill .cnt {
    font-size: .7rem;
    padding: .05rem .42rem;
    border-radius: 99px;
    background: rgba(0,0,0,0.07);
  }
  .act-pill.active .cnt { background: rgba(255,255,255,0.22); color: #fff; }
  .view-switch {
    display: inline-flex;
    background: #EAEDF4;
    padding: 3px;
    border-radius: 9px;
    gap: 2px;
  }
  .view-switch a {
    padding: .4rem .8rem;
    border-radius: 7px;
    font-size: .78rem;
    font-weight: 700;
    color: #475467;
  }
  .view-switch a.active {
    background: #fff;
    color: var(--maroon-800);
    box-shadow: 0 1px 4px rgba(0,0,0,0.08);
  }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:1rem;margin-bottom:1.1rem">
  <div>
    <h1 style="margin:0 0 .2rem">Extension Activities</h1>
    <p class="hint" style="margin:0">Filter ongoing and completed programs, inspect dates and times, or view your schedule calendar.</p>
  </div>
  <a class="btn" href="/admin/create_activity.php"><i class="fas fa-plus-circle"></i> Create Extension Activity</a>
</div>

<!-- Quick Status Tabs + View Toggle -->
<div class="act-tab-bar">
  <div class="act-pills">
    <a class="act-pill <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'all'])) ?>">All <span class="cnt"><?= $counts['all'] ?></span></a>
    <a class="act-pill <?= $tab === 'ongoing' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'ongoing'])) ?>"><i class="fas fa-bolt"></i> Ongoing &amp; Open <span class="cnt"><?= $counts['ongoing'] ?></span></a>
    <a class="act-pill <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'completed'])) ?>"><i class="fas fa-circle-check"></i> Completed <span class="cnt"><?= $counts['completed'] ?></span></a>
    <a class="act-pill <?= $tab === 'other' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'other'])) ?>">Draft / Other <span class="cnt"><?= $counts['other'] ?></span></a>
  </div>
  <div class="view-switch">
    <a class="<?= $view === 'cards' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'cards'])) ?>"><i class="fas fa-grip"></i> Cards</a>
    <a class="<?= $view === 'calendar' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'calendar'])) ?>"><i class="far fa-calendar-days"></i> Calendar</a>
  </div>
</div>

<!-- Search & Date Filter Bar -->
<form method="get" class="card" style="display:flex;gap:.6rem;align-items:end;flex-wrap:wrap;padding:.95rem 1.15rem;margin-bottom:1.25rem">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div style="flex:1;min-width:200px">
    <label for="act_q" style="margin-top:0">Search</label>
    <input type="search" id="act_q" name="q" value="<?= e($q) ?>" placeholder="Title, code, venue, or team lead...">
  </div>
  <div>
    <label for="act_from" style="margin-top:0">From Date</label>
    <input type="date" id="act_from" name="from" value="<?= e($dateFrom) ?>">
  </div>
  <div>
    <label for="act_to" style="margin-top:0">To Date</label>
    <input type="date" id="act_to" name="to" value="<?= e($dateTo) ?>">
  </div>
  <button class="btn btn-sm" type="submit"><i class="fas fa-filter"></i> Filter</button>
  <?php if ($q !== '' || $tab !== 'all' || $dateFrom !== '' || $dateTo !== ''): ?>
    <a class="btn btn-outline btn-sm" href="/admin/activities.php<?= $view === 'calendar' ? '?view=calendar' : '' ?>">Reset</a>
  <?php endif; ?>
</form>

<?php if ($view === 'calendar'): ?>
  <?php render_activity_calendar('adminActCalendar', $calEvents, [
      'title' => 'Managed Extension Activities Calendar',
      'subtitle' => 'Showing all scheduled dates and times for activities you manage.',
      'empty' => 'No managed activities scheduled in this month.',
  ]); ?>
<?php else: ?>
  <div class="grid g3">
    <?php foreach ($activities as $a) render_activity_card($a, '/admin/activity.php?id=' . (int)$a['activity_id']); ?>
    <?php if (!$activities): ?>
      <div class="card" style="grid-column:1/-1;text-align:center;padding:2.2rem 1.5rem">
        <h2 style="justify-content:center;margin-bottom:.3rem">No Matching Activities</h2>
        <p class="hint" style="margin-bottom:1rem">Try changing your status tab or date filter, or create a new extension activity.</p>
        <a class="btn btn-sm" href="/admin/create_activity.php"><i class="fas fa-plus-circle"></i> Create Extension Activity</a>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php page_footer();
