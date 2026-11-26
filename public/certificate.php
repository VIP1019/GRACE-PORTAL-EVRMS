<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/activity_lib.php';

$u = current_user();
if (!$u) { flash('error', 'Please log in to view certificates.'); redirect('/login.php'); }
$isAdmin = in_array((int)$u['role_id'], [ROLE_COORDINATOR, ROLE_PERSONNEL], true);

$aid = (int)($_GET['activity_id'] ?? 0);
$act = q('SELECT x.*,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d FROM extension_activity x WHERE x.activity_id=?', [$aid])->fetch();
if (!$act || empty($act['cert_file_id'])) {
    http_response_code(404);
    exit('No certificate template has been uploaded for this activity yet.');
}

if ($isAdmin && isset($_GET['volunteer_id'])) {
    $vid = (int)$_GET['volunteer_id'];
} elseif ($isAdmin && !empty($_GET['preview'])) {
    $vid = 0;
} else {
    $vid = (int)q('SELECT volunteer_id FROM volunteer WHERE user_id=?', [$u['user_id']])->fetchColumn();
}

if ($vid > 0) {
    $v = q('SELECT * FROM volunteer WHERE volunteer_id=?', [$vid])->fetch();
    $as = q('SELECT * FROM volunteer_assignment WHERE activity_id=? AND volunteer_id=?', [$aid, $vid])->fetch();
    if (!$v || !$as) { http_response_code(403); exit('You are not a participant of this activity.'); }
    if ($as['status'] !== 'completed' && !$isAdmin) {
        http_response_code(403);
        exit('Your certificate will be unlocked once the Extension Office marks your participation as Completed.');
    }
    $participantName = mb_strtoupper(full_name($v));
    $roleName = $as['assigned_role'] ?: 'Volunteer';
} else {
    $participantName = 'JUAN DELA CRUZ';
    $roleName = 'Extension Volunteer';
}

$tplUrl = '/media.php?id=' . (int)$act['cert_file_id'];
$xPct = max(10, min(90, (int)($act['cert_name_x'] ?? 50)));
$yPct = max(10, min(90, (int)($act['cert_name_y'] ?? 50)));
$sizeScale = max(16, min(110, (int)($act['cert_name_size'] ?? 44)));
$color = preg_match('/^#[0-9A-Fa-f]{6}$/', $act['cert_name_color'] ?? '') ? $act['cert_name_color'] : '#2D030B';
$fileSlug = preg_replace('/[^A-Za-z0-9\-]/', '_', $act['title'] . '_' . $participantName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Certificate — <?= e($participantName) ?> | <?= e($act['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    body { background: #14171F; color: #fff; min-height: 100vh; display: flex; flex-direction: column; align-items: center; padding: 1.5rem; }
    .cert-toolbar {
      width: 100%; max-width: 1040px;
      background: rgba(255,255,255,0.08);
      border: 1px solid rgba(255,255,255,0.16);
      border-radius: 12px;
      padding: .85rem 1.25rem;
      margin-bottom: 1.15rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: .85rem;
    }
    .cert-controls {
      display: flex;
      align-items: center;
      gap: .85rem;
      flex-wrap: wrap;
      font-size: .78rem;
      background: rgba(0,0,0,0.28);
      padding: .4rem .75rem;
      border-radius: 8px;
    }
    .cert-controls label {
      margin: 0;
      color: rgba(255,255,255,0.85);
      display: inline-flex;
      align-items: center;
      gap: .4rem;
      text-transform: none;
      font-size: .78rem;
    }
    .cert-stage {
      background: #fff;
      border-radius: 12px;
      padding: .75rem;
      box-shadow: 0 24px 60px rgba(0,0,0,0.5);
      max-width: 1040px;
      width: 100%;
    }
    canvas { width: 100%; height: auto; display: block; border-radius: 6px; }
    @media print {
      body { background: #fff; padding: 0; }
      .cert-toolbar { display: none !important; }
      .cert-stage { box-shadow: none; padding: 0; max-width: 100%; }
    }
  </style>
</head>
<body>
  <div class="cert-toolbar">
    <div>
      <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">
        <i class="fas fa-award"></i> Official UCN Extension Certificate Generator
      </div>
      <strong style="font-size:1.05rem"><?= e($act['title']) ?></strong> &mdash; <span style="color:rgba(255,255,255,0.75)"><?= e($participantName) ?> (<?= e($roleName) ?>)</span>
    </div>

    <!-- Live Name Size Adjuster right on the certificate viewer too! -->
    <div class="cert-controls">
      <label><i class="fas fa-text-height" style="color:var(--gold-400)"></i> Name Size:
        <input type="range" id="liveSize" min="16" max="110" value="<?= (int)$sizeScale ?>" style="width:110px">
        <span id="liveSizeVal"><?= (int)$sizeScale ?></span>
      </label>
    </div>

    <div style="display:flex;gap:.55rem;flex-wrap:wrap">
      <button type="button" class="btn btn-gold btn-sm" id="downloadBtn"><i class="fas fa-download"></i> Download Certificate PNG</button>
      <button type="button" class="btn btn-outline btn-sm" style="background:rgba(255,255,255,0.12);color:#fff !important;border-color:rgba(255,255,255,0.25)" onclick="window.print()"><i class="fas fa-print"></i> Print / Save as PDF</button>
      <a class="btn btn-outline btn-sm" style="background:transparent;color:#fff !important;border-color:rgba(255,255,255,0.25)" href="<?= $isAdmin ? '/admin/activity.php?id=' . $aid : '/volunteer/dashboard.php' ?>">&larr; Back</a>
    </div>
  </div>

  <div class="cert-stage">
    <canvas id="certCanvas" width="1600" height="1130"></canvas>
  </div>

  <script>
  (function () {
    var canvas = document.getElementById('certCanvas');
    var ctx = canvas.getContext('2d');
    var img = new Image();
    var nameText = <?= json_encode($participantName) ?>;
    var xPct = <?= (int)$xPct ?>;
    var yPct = <?= (int)$yPct ?>;
    var sizeScale = <?= (int)$sizeScale ?>;
    var textColor = <?= json_encode($color) ?>;
    var fileName = <?= json_encode('Certificate_' . $fileSlug . '.png') ?>;
    var sizeSlider = document.getElementById('liveSize');
    var sizeLbl = document.getElementById('liveSizeVal');

    function render() {
      var w = img.naturalWidth || 1600;
      var h = img.naturalHeight || 1130;
      canvas.width = w;
      canvas.height = h;
      ctx.drawImage(img, 0, 0, w, h);

      var curScale = parseInt(sizeSlider.value, 10) || sizeScale;
      var fontSize = Math.round(w * (curScale / 1000));
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.font = '700 ' + fontSize + 'px "Newsreader", Georgia, "Times New Roman", serif';

      var x = w * (xPct / 100);
      var y = h * (yPct / 100);
      ctx.fillStyle = textColor;
      ctx.fillText(nameText, x, y);
    }

    sizeSlider.addEventListener('input', function () {
      sizeLbl.textContent = this.value;
      render();
    });

    img.onload = function () {
      if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(render);
      } else {
        render();
      }
    };
    img.src = <?= json_encode($tplUrl) ?>;

    document.getElementById('downloadBtn').addEventListener('click', function () {
      render();
      var link = document.createElement('a');
      link.download = fileName;
      link.href = canvas.toDataURL('image/png');
      link.click();
    });
  })();
  </script>
</body>
</html>
