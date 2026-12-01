<?php
// Helpers for extension activities, applicant ranking and CSV export.

const ACTIVITY_STATUSES = ['draft', 'open', 'ongoing', 'completed', 'cancelled', 'postponed'];

function activity_slots(int $aid): array {
    $need = (int)q('SELECT volunteers_needed FROM extension_activity WHERE activity_id=?', [$aid])->fetchColumn();
    $filled = (int)q("SELECT COUNT(*) FROM volunteer_assignment WHERE activity_id=? AND status IN ('accepted','assigned','completed')", [$aid])->fetchColumn();
    return [$need, $filled];
}

function fmt_date(?string $d): string { return $d ? date('M j, Y', strtotime($d)) : 'TBA'; }
function fmt_time(?string $t): string { return $t ? date('g:i A', strtotime($t)) : ''; }

function activity_status_chip(string $s): string {
    $map = ['open' => 'chip-accepted', 'ongoing' => 'chip-accepted', 'completed' => 'chip-verified', 'draft' => 'chip-draft', 'cancelled' => 'chip-rejected', 'postponed' => 'chip-needs_correction'];
    return '<span class="chip ' . ($map[$s] ?? '') . '">' . e(status_label($s)) . '</span>';
}

/**
 * Suitability ranking for an activity.
 * Score = skill match (per required skill: basis 1-3 + proficiency 0-2)
 *       + 3 per required skill backed by a training record
 *       + engagement (2 per attended session, 3 per completed activity, capped at 20).
 * Year level is shown and used as a tie-breaker (higher year first).
 */
function rank_volunteers(int $aid, array $vids): array {
    if (!$vids) return [];
    $vids = array_values(array_unique(array_map('intval', $vids)));
    $in = implode(',', $vids);
    $req = q('SELECT r.skill_id,s.skill_name FROM activity_requirement r JOIN skill s ON s.skill_id=r.skill_id WHERE r.activity_id=?', [$aid])->fetchAll(PDO::FETCH_KEY_PAIR);
    $skills = []; $trained = []; $eng = [];
    foreach (q("SELECT volunteer_id,skill_id,proficiency,verification_status FROM volunteer_skill WHERE volunteer_id IN ($in)")->fetchAll() as $r) {
        $skills[(int)$r['volunteer_id']][(int)$r['skill_id']] = $r;
    }
    foreach (q("SELECT DISTINCT vt.volunteer_id, ts.skill_id FROM volunteer_training vt JOIN training_skill ts ON ts.training_id=vt.training_id
                WHERE vt.volunteer_id IN ($in) AND vt.verification_status<>'rejected'")->fetchAll() as $r) {
        $trained[(int)$r['volunteer_id']][(int)$r['skill_id']] = true;
    }
    foreach (q("SELECT a.volunteer_id,
                  COUNT(DISTINCT CASE WHEN a.status='completed' THEN a.assignment_id END) AS done,
                  COUNT(DISTINCT CASE WHEN t.status IN ('present','late') THEN t.attendance_id END) AS att
                FROM volunteer_assignment a LEFT JOIN attendance t ON t.assignment_id=a.assignment_id
                WHERE a.volunteer_id IN ($in) AND a.activity_id<>? GROUP BY a.volunteer_id", [$aid])->fetchAll() as $r) {
        $eng[(int)$r['volunteer_id']] = $r;
    }
    $verW = ['claimed' => 1, 'supported' => 2, 'verified' => 3];
    $profW = ['beginner' => 0, 'intermediate' => 1, 'advanced' => 2];
    $out = [];
    foreach ($vids as $vid) {
        $score = 0; $matched = []; $trainedHits = [];
        foreach ($req as $sid => $name) {
            if (isset($skills[$vid][$sid])) {
                $s = $skills[$vid][$sid];
                $score += $verW[$s['verification_status']] + $profW[$s['proficiency']];
                $matched[] = ['name' => $name, 'basis' => $s['verification_status'], 'level' => $s['proficiency']];
            }
            if (isset($trained[$vid][$sid])) { $score += 3; $trainedHits[] = $name; }
        }
        $att = (int)($eng[$vid]['att'] ?? 0); $done = (int)($eng[$vid]['done'] ?? 0);
        $engScore = min(20, $att * 2 + $done * 3);
        $out[$vid] = [
            'score' => $score + $engScore, 'matched' => $matched, 'required' => count($req),
            'trained' => $trainedHits, 'attended' => $att, 'completed' => $done,
        ];
    }
    return $out;
}

function csv_cell($v): string {
    $v = (string)$v;
    if ($v === '' || $v === '-') return $v;
    $danger = strpbrk($v[0], "=+@\t\r") !== false || ($v[0] === '-' && !ctype_digit($v[1] ?? ''));
    return $danger ? "'" . $v : $v;
}

/**
 * Render an officially styled, colored Excel Spreadsheet (.xls) with UCN Maroon & Gold institutional header,
 * gold accents, metadata table, colored column headers, zebra-striped data rows, borders, and signature footer.
 */
function send_csv(string $filename, array $cols, array $rows, string $reportTitle = 'Official Extension Volunteer Report', string $filterDesc = 'All Active Records'): never {
    $xlsName = preg_replace('/\.csv$/i', '', $filename) . '.xls';
    send_master_csv($xlsName, [
        ['title' => $reportTitle, 'cols' => $cols, 'rows' => $rows],
    ], $filterDesc, $reportTitle);
}

/**
 * Send a formal, colorful, multi-section Excel Spreadsheet (.xls) with UCN Maroon & Gold institutional design.
 */
function send_master_csv(string $filename, array $sections, string $filterDesc = 'All Active Records', string $mainTitle = 'UNIFIED EXTENSION VOLUNTEER ANALYTICS & ACCREDITATION REPORT'): never {
    $u = current_user();
    $genBy = $u ? ($u['full_name'] ?: $u['email']) : 'Extension Coordinator';
    $genDate = date('F j, Y g:i A');
    $xlsName = preg_replace('/\.csv$/i', '', $filename);
    if (!str_ends_with(strtolower($xlsName), '.xls')) $xlsName .= '.xls';

    // Determine max column span for header banners
    $maxCols = 6;
    foreach ($sections as $sec) {
        if (count($sec['cols']) > $maxCols) $maxCols = count($sec['cols']);
    }

    $totalRecords = 0;
    foreach ($sections as $sec) $totalRecords += count($sec['rows']);

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $xlsName . '"');
    header('Cache-Control: max-age=0');

    echo "\xEF\xBB\xBF";
    ?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
  <!--[if gte mso 9]>
  <xml>
    <x:ExcelWorkbook>
      <x:ExcelWorksheets>
        <x:ExcelWorksheet>
          <x:Name>GRACE PORTAL Report</x:Name>
          <x:WorksheetOptions>
            <x:DisplayGridlines/>
            <x:FitToPage/>
            <x:Print>
              <x:ValidPrinterInfo/>
            </x:Print>
          </x:WorksheetOptions>
        </x:ExcelWorksheet>
      </x:ExcelWorksheets>
    </x:ExcelWorkbook>
  </xml>
  <![endif]-->
  <style>
    body, table, td, th {
      font-family: 'Segoe UI', Calibri, Arial, sans-serif;
      font-size: 10.5pt;
      color: #1F2937;
    }
    table {
      border-collapse: collapse;
      width: 100%;
    }
    .uni-banner-top {
      background-color: #3D040E;
      color: #F4C45E;
      font-size: 9.5pt;
      font-weight: bold;
      text-align: center;
      letter-spacing: 1.5px;
      padding: 6px 12px;
      border-left: 1px solid #3D040E;
      border-right: 1px solid #3D040E;
      border-top: 1px solid #3D040E;
    }
    .uni-banner-main {
      background-color: #5D0B1B;
      color: #FFFFFF;
      font-family: Georgia, 'Times New Roman', serif;
      font-size: 16pt;
      font-weight: bold;
      text-align: center;
      padding: 8px 12px;
      border-left: 1px solid #5D0B1B;
      border-right: 1px solid #5D0B1B;
    }
    .uni-banner-sub {
      background-color: #4A0714;
      color: #FDE68A;
      font-size: 10.5pt;
      font-weight: bold;
      text-align: center;
      padding: 6px 12px;
      border-bottom: 3px solid #E5A93C;
      border-left: 1px solid #4A0714;
      border-right: 1px solid #4A0714;
    }
    .report-title-bar {
      background-color: #FDF3D7;
      color: #4A0714;
      font-size: 12.5pt;
      font-weight: bold;
      text-align: center;
      padding: 10px 12px;
      border: 1px solid #E5A93C;
    }
    .meta-label {
      background-color: #F8F9FC;
      color: #5D0B1B;
      font-weight: bold;
      font-size: 9.5pt;
      padding: 6px 10px;
      border: 1px solid #D0D5DD;
      text-align: right;
    }
    .meta-val {
      background-color: #FFFFFF;
      color: #111827;
      font-size: 9.5pt;
      padding: 6px 10px;
      border: 1px solid #D0D5DD;
      text-align: left;
    }
    .sec-banner {
      background-color: #4A0714;
      color: #FFFFFF;
      font-size: 11pt;
      font-weight: bold;
      padding: 8px 12px;
      border: 1px solid #3D040E;
      border-left: 5px solid #E5A93C;
      text-align: left;
    }
    .tbl-th {
      background-color: #731022;
      color: #FFFFFF;
      font-weight: bold;
      font-size: 9.5pt;
      text-transform: uppercase;
      padding: 8px 10px;
      border: 1px solid #4A0714;
      border-bottom: 2.5px solid #E5A93C;
      text-align: left;
      white-space: nowrap;
    }
    .td-even {
      background-color: #FFFFFF;
      color: #1F2937;
      padding: 7px 10px;
      border: 1px solid #D5DAE2;
      vertical-align: middle;
    }
    .td-odd {
      background-color: #FDF7F8;
      color: #1F2937;
      padding: 7px 10px;
      border: 1px solid #D5DAE2;
      vertical-align: middle;
    }
    .badge-ok {
      background-color: #D1FAE5;
      color: #065F46;
      font-weight: bold;
      text-align: center;
    }
    .badge-warn {
      background-color: #FEF3C7;
      color: #92400E;
      font-weight: bold;
      text-align: center;
    }
    .badge-maroon {
      background-color: #FCE7EB;
      color: #5D0B1B;
      font-weight: bold;
      text-align: center;
    }
    .foot-bar {
      background-color: #3D040E;
      color: #F4C45E;
      font-size: 9pt;
      font-weight: bold;
      text-align: center;
      padding: 8px 12px;
      border: 1px solid #3D040E;
    }
  </style>
</head>
<body>
  <table>
    <!-- Official UCN Institutional Header Banner -->
    <tr><td colspan="<?= $maxCols ?>" class="uni-banner-top">REPUBLIC OF THE PHILIPPINES</td></tr>
    <tr><td colspan="<?= $maxCols ?>" class="uni-banner-main">UNIVERSITY OF CAMARINES NORTE (UCN)</td></tr>
    <tr><td colspan="<?= $maxCols ?>" class="uni-banner-sub">GRACE PORTAL: EXTENSION VOLUNTEER REGISTRATION FOR STUDENTS AND NON-TEACHING PERSONNEL</td></tr>
    <tr><td colspan="<?= $maxCols ?>" class="report-title-bar"><?= e(strtoupper($mainTitle)) ?></td></tr>
    <tr><td colspan="<?= $maxCols ?>" style="height:8px"></td></tr>

    <!-- Report Metadata Box -->
    <tr>
      <td class="meta-label">GENERATED ON:</td>
      <td colspan="2" class="meta-val"><?= e($genDate) ?></td>
      <td class="meta-label">GENERATED BY:</td>
      <td colspan="<?= max(1, $maxCols - 4) ?>" class="meta-val"><?= e($genBy) ?> (Extension Office)</td>
    </tr>
    <tr>
      <td class="meta-label">APPLIED FILTERS:</td>
      <td colspan="2" class="meta-val"><?= e($filterDesc) ?></td>
      <td class="meta-label">TOTAL RECORDS:</td>
      <td colspan="<?= max(1, $maxCols - 4) ?>" class="meta-val"><strong><?= $totalRecords ?> Official Record(s)</strong></td>
    </tr>
    <tr><td colspan="<?= $maxCols ?>" style="height:12px"></td></tr>

    <?php foreach ($sections as $sec):
        $cCount = count($sec['cols']);
    ?>
      <!-- Section Header Bar -->
      <tr>
        <td colspan="<?= $maxCols ?>" class="sec-banner">
          <?= e(strtoupper($sec['title'])) ?> &mdash; (<?= count($sec['rows']) ?> Record<?= count($sec['rows']) === 1 ? '' : 's' ?>)
        </td>
      </tr>
      <!-- Column Headers -->
      <tr>
        <?php foreach ($sec['cols'] as $ci => $colName):
            $span = ($ci === $cCount - 1 && $cCount < $maxCols) ? ($maxCols - $cCount + 1) : 1;
        ?>
          <th colspan="<?= $span ?>" class="tbl-th"><?= e($colName) ?></th>
        <?php endforeach; ?>
      </tr>
      <!-- Data Rows -->
      <?php if ($sec['rows']):
          $rIdx = 0;
          foreach ($sec['rows'] as $r):
              $rIdx++;
              $baseCls = ($rIdx % 2 === 0) ? 'td-odd' : 'td-even';
              $vals = array_values($r);
      ?>
        <tr>
          <?php foreach ($vals as $vi => $cell):
              $span = ($vi === $cCount - 1 && $cCount < $maxCols) ? ($maxCols - $cCount + 1) : 1;
              $str = csv_cell($cell);
              $low = strtolower(trim($str));
              $extraCls = '';
              if (in_array($low, ['accepted', 'completed', 'active', 'present', 'verified'], true)) $extraCls = ' badge-ok';
              elseif (in_array($low, ['pending', 'claimed', 'supported', 'late', 'not applied'], true)) $extraCls = ' badge-warn';
              elseif (str_starts_with($str, 'VOL-')) $extraCls = ' badge-maroon';
          ?>
            <td colspan="<?= $span ?>" class="<?= $baseCls . $extraCls ?>" style="mso-number-format:'\@'"><?= e($str) ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; else: ?>
        <tr>
          <td colspan="<?= $maxCols ?>" class="td-even" style="text-align:center;color:#6B7280;font-style:italic;padding:12px">
            No records match the selected filters for this section.
          </td>
        </tr>
      <?php endif; ?>
      <tr><td colspan="<?= $maxCols ?>" style="height:14px"></td></tr>
    <?php endforeach; ?>

    <!-- Sign-off & Official Footer Banner -->
    <tr>
      <td colspan="<?= (int)floor($maxCols / 2) ?>" class="meta-val" style="padding:14px 12px">
        <strong>PREPARED &amp; EXPORTED BY:</strong><br><br>
        <u><strong><?= e(strtoupper($genBy)) ?></strong></u><br>
        <span style="color:#6B7280;font-size:9pt">Extension Office Administrator &bull; GRACE PORTAL</span>
      </td>
      <td colspan="<?= $maxCols - (int)floor($maxCols / 2) ?>" class="meta-val" style="padding:14px 12px">
        <strong>NOTED &amp; CERTIFIED CORRECT:</strong><br><br>
        <u><strong>EXTENSION SERVICES OFFICE</strong></u><br>
        <span style="color:#6B7280;font-size:9pt">University of Camarines Norte (UCN)</span>
      </td>
    </tr>
    <tr>
      <td colspan="<?= $maxCols ?>" class="foot-bar">
        OFFICIAL INSTITUTIONAL REPORT &bull; GRACE PORTAL: EXTENSION VOLUNTEER REGISTRATION FOR STUDENTS AND NON-TEACHING PERSONNEL
      </td>
    </tr>
  </table>
</body>
</html>
    <?php
    exit;
}

