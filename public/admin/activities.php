<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
$u = require_admin();

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$p = [];
if ($q !== '') {
    $where[] = '(x.title LIKE ? OR x.activity_code LIKE ? OR x.venue LIKE ? OR x.team_lead_name LIKE ?)';
    $l = '%' . $q . '%';
    array_push($p, $l, $l, $l, $l);
}
if (in_array($status, ACTIVITY_STATUSES, true)) {
    $where[] = 'x.status=?';
    $p[] = $status;
}

$activities = q(activity_card_sql(implode(' AND ', $where), 'd DESC, x.activity_id DESC'), $p)->fetchAll();

page_header('Extension Activities', 'admin');
?>
<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:1rem;margin-bottom:1.25rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-calendar-days"></i> Extension Office Programs</div>
    <h1 style="margin:.15rem 0 .2rem">Extension Activities</h1>
    <p class="hint" style="margin:0">View and manage all extension activities, monitor volunteer quotas, review ranked applicants, and record attendance.</p>
  </div>
  <a class="btn" href="/admin/create_activity.php"><i class="fas fa-plus-circle"></i> Create Extension Activity</a>
</div>

<!-- Search & Status Filter Bar -->
<form method="get" class="card" style="display:flex;gap:.65rem;align-items:center;flex-wrap:wrap;padding:1rem 1.25rem">
  <div style="position:relative;flex:1;min-width:220px">
    <i class="fas fa-magnifying-glass" style="position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:var(--maroon-800)"></i>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search activities by title, code, location, or team lead..." style="padding-left:2.5rem">
  </div>
  <select name="status" style="width:auto;min-width:160px" onchange="this.form.submit()">
    <option value="">All Statuses</option>
    <?php foreach (ACTIVITY_STATUSES as $st): ?>
      <option value="<?= $st ?>"<?= $status === $st ? ' selected' : '' ?>><?= e(status_label($st)) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-sm" type="submit">Search</button>
  <?php if ($q !== '' || $status !== ''): ?>
    <a class="btn btn-outline btn-sm" href="/admin/activities.php">Reset</a>
  <?php endif; ?>
</form>

<!-- Extension Activities Cards Grid -->
<div class="grid g3">
  <?php foreach ($activities as $a) render_activity_card($a, '/admin/activity.php?id=' . (int)$a['activity_id']); ?>
  <?php if (!$activities): ?>
    <div class="card" style="grid-column:1/-1;text-align:center;padding:2.5rem 1.5rem">
      <div style="width:52px;height:52px;border-radius:50%;background:#FDF2F4;color:var(--maroon-800);display:inline-flex;align-items:center;justify-content:center;font-size:1.3rem;margin-bottom:.75rem"><i class="fas fa-calendar-plus"></i></div>
      <h2 style="justify-content:center;margin-bottom:.3rem">No Extension Activities Found</h2>
      <p class="hint" style="margin-bottom:1.1rem">Click the button below to create and publish your first extension activity.</p>
      <a class="btn" href="/admin/create_activity.php"><i class="fas fa-plus-circle"></i> Create Extension Activity</a>
    </div>
  <?php endif; ?>
</div>
<?php page_footer();
