<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/activity_lib.php';
require __DIR__ . '/../includes/activity_cards.php';
require __DIR__ . '/../includes/calendar_widget.php';

$u = current_user();
$isAdmin = $u && in_array((int)$u['role_id'], [ROLE_COORDINATOR, ROLE_PERSONNEL], true);

$q = trim((string)($_GET['q'] ?? ''));
$tab = trim((string)($_GET['tab'] ?? 'all'));
if (!in_array($tab, ['all', 'ongoing', 'completed'], true)) $tab = 'all';
$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));
$view = ($_GET['view'] ?? 'cards') === 'calendar' ? 'calendar' : 'cards';

// Counts across all published (non-draft) activities
$counts = [
    'all' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing','completed','postponed')")->fetchColumn(),
    'ongoing' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing')")->fetchColumn(),
    'completed' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status='completed'")->fetchColumn(),
];

$where = ["x.status IN ('open','ongoing','completed','postponed')"];
$p = [];
if ($q !== '') {
    $where[] = '(x.title LIKE ? OR x.venue LIKE ? OR x.team_lead_name LIKE ? OR x.description LIKE ?)';
    $l = '%' . $q . '%';
    array_push($p, $l, $l, $l, $l);
}
if ($tab === 'ongoing') {
    $where[] = "x.status IN ('open','ongoing')";
} elseif ($tab === 'completed') {
    $where[] = "x.status='completed'";
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session sf WHERE sf.activity_id=x.activity_id AND sf.session_date >= ?)';
    $p[] = $dateFrom;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session st WHERE st.activity_id=x.activity_id AND st.session_date <= ?)';
    $p[] = $dateTo;
}

$activities = q(
    activity_card_sql(
        implode(' AND ', $where),
        "FIELD(x.status,'open','ongoing','postponed','completed'), d DESC, x.activity_id DESC"
    ),
    $p
)->fetchAll();

// Calendar events for all matching published activities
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
            'url' => '/activity.php?id=' . (int)$a['activity_id'],
            'action_label' => 'View Details',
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
    return '/activities.php' . ($params ? '?' . http_build_query($params) : '');
};

page_header('Extension Activities');
?>
<style>
  .pub-act-hero {
    background: linear-gradient(135deg, #FFFFFF 0%, #FDF8EE 100%);
    border: 1px solid #E6E0D6;
    border-radius: 18px;
    padding: 1.65rem 2rem;
    margin-bottom: 1.25rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
    box-shadow: 0 6px 20px rgba(45, 3, 11, 0.04);
  }
  .pub-act-eyebrow {
    font-size: .72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .1em;
    color: var(--maroon-800);
    margin-bottom: .25rem;
  }
  .pub-act-hero h1 { margin: 0 0 .25rem; font-size: 1.9rem; color: #111827; }
  .pub-act-hero p { margin: 0; color: #475467; font-size: .9rem; max-width: 560px; }

  .act-tab-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: .9rem;
  }
  .act-pills { display: flex; gap: .4rem; flex-wrap: wrap; }
  .act-pill {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .46rem .95rem;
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
    background: rgba(0, 0, 0, 0.07);
  }
  .act-pill.active .cnt { background: rgba(255, 255, 255, 0.22); color: #fff; }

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
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
  }
</style>

<!-- Clean Header -->
<section class="pub-act-hero">
  <div>
    <div class="pub-act-eyebrow"><i class="fas fa-calendar-check"></i> University of Camarines Norte &bull; Extension Office</div>
    <h1>Extension Activities Directory</h1>
    <p>Explore ongoing and completed community outreach programs across UCN. Filter by status or date, or view the schedule calendar.</p>
  </div>
  <?php if (!$u): ?>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-sm" href="/register.php"><i class="fas fa-user-plus"></i> Register to Join</a>
      <a class="btn btn-outline btn-sm" href="/login.php">Sign In</a>
    </div>
  <?php endif; ?>
</section>

<!-- Quick Filter Tabs + View Switch -->
<div class="act-tab-bar">
  <div class="act-pills">
    <a class="act-pill <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'all'])) ?>">
      All Activities <span class="cnt"><?= $counts['all'] ?></span>
    </a>
    <a class="act-pill <?= $tab === 'ongoing' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'ongoing'])) ?>">
      <i class="fas fa-bolt"></i> Ongoing &amp; Open <span class="cnt"><?= $counts['ongoing'] ?></span>
    </a>
    <a class="act-pill <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'completed'])) ?>">
      <i class="fas fa-circle-check"></i> Completed <span class="cnt"><?= $counts['completed'] ?></span>
    </a>
  </div>
  <div class="view-switch">
    <a class="<?= $view === 'cards' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'cards'])) ?>"><i class="fas fa-grip"></i> Cards</a>
    <a class="<?= $view === 'calendar' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'calendar'])) ?>"><i class="far fa-calendar-days"></i> Calendar</a>
  </div>
</div>

<!-- Compact Search & Date Filter Bar -->
<form method="get" class="card" style="display:flex;gap:.6rem;align-items:end;flex-wrap:wrap;padding:.9rem 1.15rem;margin-bottom:1.25rem">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div style="flex:1;min-width:200px">
    <label for="pub_q" style="margin-top:0">Search</label>
    <input type="search" id="pub_q" name="q" value="<?= e($q) ?>" placeholder="Search by title, venue, or team lead...">
  </div>
  <div>
    <label for="pub_from" style="margin-top:0">From Date</label>
    <input type="date" id="pub_from" name="from" value="<?= e($dateFrom) ?>">
  </div>
  <div>
    <label for="pub_to" style="margin-top:0">To Date</label>
    <input type="date" id="pub_to" name="to" value="<?= e($dateTo) ?>">
  </div>
  <button class="btn btn-sm" type="submit"><i class="fas fa-filter"></i> Filter</button>
  <?php if ($q !== '' || $tab !== 'all' || $dateFrom !== '' || $dateTo !== ''): ?>
    <a class="btn btn-outline btn-sm" href="/activities.php<?= $view === 'calendar' ? '?view=calendar' : '' ?>">Reset</a>
  <?php endif; ?>
</form>

<?php if ($view === 'calendar'): ?>
  <?php render_activity_calendar('pubActCal', $calEvents, [
      'title' => 'UCN Extension Activities Calendar',
      'subtitle' => 'Click any highlighted date to inspect the activity schedule, time, and venue.',
      'empty' => 'No extension activities scheduled in this month.',
  ]); ?>
<?php else: ?>
  <div class="grid g3">
    <?php foreach ($activities as $a) render_activity_card($a, $isAdmin ? '/admin/activity.php?id=' . (int)$a['activity_id'] : ''); ?>
    <?php if (!$activities): ?>
      <div class="card" style="grid-column:1/-1;text-align:center;padding:2.2rem 1.5rem">
        <h2 style="justify-content:center;margin-bottom:.25rem">No Matching Activities</h2>
        <p class="hint" style="margin:0">Try adjusting your status tab, search keyword, or date range.</p>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php page_footer();
