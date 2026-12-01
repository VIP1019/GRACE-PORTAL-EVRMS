<?php
// Shared card + cover helpers appended for activity cards.
function activity_cover(int $id): string {
    $imgs = [
        'photo-1516321318423-f06f85e504b3', 'photo-1509062522246-3755977927d7', 'photo-1581092160607-ee22621dd758',
        'photo-1531482615713-2afd69097998', 'photo-1523240795612-9a054b0db644', 'photo-1517048676732-d65bc937f952',
    ];
    return 'https://images.unsplash.com/' . $imgs[$id % count($imgs)] . '?w=800&q=80';
}

function activity_cover_url(array $a): string {
    if (!empty($a['cover_file_id'])) return '/media.php?id=' . (int)$a['cover_file_id'];
    return activity_cover((int)$a['activity_id']);
}

/** Badge label + style for the card image corner. */
function activity_badge(string $status): array {
    return match ($status) {
        'completed' => ['Completed', 'background:#5D0B1B;color:#fff'],
        'open'      => ['Active Enrollment', 'background:#E5A93C;color:#2D030B'],
        'ongoing'   => ['Ongoing', 'background:#059669;color:#fff'],
        'postponed' => ['Postponed', 'background:#D97706;color:#fff'],
        'cancelled' => ['Cancelled', 'background:#DC2626;color:#fff'],
        default     => ['Draft', 'background:#111827;color:#fff'],
    };
}

/** $a needs: activity_id,title,description,venue,status,d,st,et,filled,volunteers_needed,team_lead_name. */
function render_activity_card(array $a, string $manageUrl = ''): void {
    [$label, $style] = activity_badge($a['status']);
    $desc = mb_strimwidth(trim((string)$a['description']), 0, 140, '...');
    $url = '/activity.php?id=' . (int)$a['activity_id'];
    $timeStr = !empty($a['st']) ? fmt_time($a['st']) . (!empty($a['et']) ? ' – ' . fmt_time($a['et']) : '') : '';
    ?>
  <div class="mission-card">
    <a href="<?= e($url) ?>" class="mission-img" style="background-image:url('<?= e(activity_cover_url($a)) ?>');display:block">
      <span class="chip" style="<?= e($style) ?>;text-transform:uppercase"><?= e($label) ?></span>
    </a>
    <div class="mission-body">
      <div class="mission-meta" style="display:flex;flex-wrap:wrap;gap:.35rem .7rem;align-items:center">
        <span><i class="far fa-calendar"></i> <?= e(fmt_date($a['d'] ?? null)) ?></span>
        <?php if ($timeStr !== ''): ?>
          <span><i class="far fa-clock"></i> <?= e($timeStr) ?></span>
        <?php endif; ?>
        <span><i class="fas fa-location-dot"></i> <?= e($a['venue'] ?: 'Venue TBA') ?></span>
      </div>
      <a href="<?= e($url) ?>" style="color:inherit"><div class="mission-title"><?= e($a['title']) ?></div></a>
      <p class="hint"><?= e($desc) ?></p>
    </div>
    <div style="padding:.7rem 1.2rem;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;font-size:.76rem;color:var(--muted)">
      <span><i class="fas fa-users"></i> <?= (int)($a['filled'] ?? 0) ?>/<?= (int)$a['volunteers_needed'] ?> volunteers &bull; Lead: <?= e($a['team_lead_name']) ?></span>
      <span style="display:flex;gap:.35rem">
        <a class="btn btn-sm btn-outline" href="<?= e($url) ?>">View details</a>
        <?php if ($manageUrl): ?><a class="btn btn-sm" href="<?= e($manageUrl) ?>">Manage</a><?php endif; ?>
      </span>
    </div>
  </div>
<?php }

/** Standard SELECT for card lists (includes Date & Start/End Time). */
function activity_card_sql(string $where = '1=1', string $order = 'x.activity_id DESC', string $limit = ''): string {
    return "SELECT x.*,
        (SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
        (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) st,
        (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) et,
        (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled
        FROM extension_activity x WHERE $where ORDER BY $order $limit";
}
