<?php
// Report for any period: pick two dates, view on screen, download for Excel or print as PDF.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/core/reports.php';
require_admin();

[$from, $to] = report_range($_GET);
$download = input('download', 10, $_GET);
if ($download !== '') require_editor();
if ($download === 'enquiries') {
    csv_download("enquiries_{$from}_to_{$to}.csv", enquiry_sheet(report_enquiries($from, $to, input('status', 20, $_GET))));
}
$r = report_data($from, $to);
$day = fn(?string $d) => $d ? date('d M Y', strtotime($d)) : '-';
$period = $day($from) . ' to ' . $day($to);

if ($download === 'report') {
    $sheet = [[config('name') . ' - Report'], ['Period', $period], ['Prepared on', date('d M Y, H:i')], [], ['SUMMARY']];
    foreach ($r['summary'] as $label => $n) $sheet[] = [$label, $n];
    $sheet = array_merge($sheet, [[], ['ENQUIRY STATUS'], ['Status', 'Count']]);
    foreach ($r['statuses'] as $key => $n) $sheet[] = [LEAD_STATUSES[$key] ?? $key, $n];
    $sheet = array_merge($sheet, [[], ['CANCEL REASONS'], ['Reason', 'Count']]);
    foreach ($r['reasons'] as $reason => $n) $sheet[] = [$reason, $n];
    $sheet = array_merge($sheet, [[], ['FOLLOW-UPS BY ADMIN'], ['Admin', 'Follow-ups']]);
    foreach ($r['byAdmin'] as $admin => $n) $sheet[] = [$admin, $n];
    $sheet = array_merge($sheet, [[], ['ENQUIRIES']], enquiry_sheet($r['enquiries']));
    $sheet = array_merge($sheet, [[], ['BLOGS AND PAGES'], ['Type', 'Title', 'Status', 'Created', 'Published', 'Last updated']]);
    foreach ($r['posts'] as $p) $sheet[] = ['Blog', $p['title'], $p['status'], $day($p['created_at']), $day($p['published_at']), $day($p['updated_at'])];
    foreach ($r['pages'] as $p) $sheet[] = ['Page', $p['title'], $p['status'], $day($p['created_at']), '', $day($p['updated_at'])];
    csv_download("report_{$from}_to_{$to}.csv", $sheet);
}

$query = http_build_query(['from' => $from, 'to' => $to]);
$total = array_sum($r['statuses']);
$colors = ['sage', 'butter', 'lilac', 'rose'];
admin_header('Reports', 'report.php');
?>
<div class="head">
  <h1>Reports</h1>
  <div class="no-print downloads">
    <?php if (can_edit()): ?>
    <a class="btn" href="<?= admin_url('report.php?' . $query . '&download=report') ?>">Download report (Excel)</a>
    <a class="btn ghost" href="<?= admin_url('report.php?' . $query . '&download=enquiries') ?>">Download enquiries</a>
    <?php endif; ?>
    <button class="btn ghost" type="button" data-print>Print / Save PDF</button>
  </div>
</div>

<form method="get" class="card row range no-print">
  <label>From<input type="date" name="from" value="<?= e($from) ?>" max="<?= date('Y-m-d') ?>" required></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>" max="<?= date('Y-m-d') ?>" required></label>
  <button class="btn" type="submit">Show report</button>
</form>
<p class="period">Showing <b><?= e($period) ?></b></p>

<div class="stats">
  <?php $i = 0; foreach ($r['summary'] as $label => $n): ?>
  <div class="stat <?= $colors[$i++ % 4] ?>"><b><?= (int) $n ?></b><span><?= e($label) ?></span></div>
  <?php endforeach; ?>
</div>

<div class="report-two">
  <div class="card table-wrap">
    <h2>Enquiry response</h2>
    <table>
      <thead><tr><th>Status</th><th>Count</th><th>Share</th></tr></thead>
      <tbody>
      <?php foreach ($r['statuses'] as $key => $n): ?>
        <tr><td><span class="tag <?= e($key) ?>"><?= e(LEAD_STATUSES[$key] ?? $key) ?></span></td><td><?= (int) $n ?></td><td><?= $total ? (int) round($n / $total * 100) : 0 ?>%</td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card table-wrap">
    <h2>Why leads were cancelled</h2>
    <table>
      <thead><tr><th>Reason</th><th>Count</th></tr></thead>
      <tbody>
      <?php foreach ($r['reasons'] as $reason => $n): ?><tr><td><?= e($reason) ?></td><td><?= (int) $n ?></td></tr><?php endforeach; ?>
      <?php if (!$r['reasons']): ?><tr><td colspan="2">No cancelled leads.</td></tr><?php endif; ?>
      </tbody>
    </table>
    <h2 class="gap">Follow-ups by admin</h2>
    <table>
      <thead><tr><th>Admin</th><th>Follow-ups</th></tr></thead>
      <tbody>
      <?php foreach ($r['byAdmin'] as $admin => $n): ?><tr><td><?= e($admin) ?></td><td><?= (int) $n ?></td></tr><?php endforeach; ?>
      <?php if (!$r['byAdmin']): ?><tr><td colspan="2">No follow-ups yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card table-wrap">
  <h2>Enquiries and conversation</h2>
  <table class="leads">
    <thead><tr><th>Received</th><th>Customer</th><th>Requirement</th><th>Status</th><th>Admin comments</th></tr></thead>
    <tbody>
    <?php foreach ($r['enquiries'] as $l): ?>
      <tr>
        <td><?= e($day($l['created_at'])) ?></td>
        <td><a class="who" href="<?= admin_url('enquiry-view.php?id=' . (int) $l['id']) ?>"><b><?= e($l['name']) ?></b></a><small><?= e($l['phone']) ?></small></td>
        <td><?= e($l['service'] ?: ucfirst($l['type'])) ?><small><?= e($l['area']) ?></small></td>
        <td><span class="tag <?= e($l['status']) ?>"><?= e(LEAD_STATUSES[$l['status']] ?? $l['status']) ?></span></td>
        <td class="talk"><?php foreach ($l['history'] as $n): ?><div><?= e(note_text($n)) ?></div><?php endforeach; ?><?php if (!$l['history']): ?><span class="muted">Not contacted yet</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$r['enquiries']): ?><tr><td colspan="5">No enquiries in this period.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<div class="card table-wrap">
  <h2>Follow-up activity</h2>
  <table>
    <thead><tr><th>Date</th><th>Customer</th><th>By</th><th>Change</th><th>Comment</th></tr></thead>
    <tbody>
    <?php foreach ($r['activity'] as $n): ?>
      <tr>
        <td><?= e(date('d M Y, g:i a', strtotime($n['created_at']))) ?></td>
        <td><?= e($n['name']) ?></td>
        <td><?= e($n['admin_name']) ?></td>
        <td><?= e(LEAD_STATUSES[$n['status_from']] ?? $n['status_from']) ?> &rarr; <?= e(LEAD_STATUSES[$n['status_to']] ?? $n['status_to']) ?></td>
        <td><?= e(trim(($n['reason'] ? $n['reason'] . '. ' : '') . $n['comment'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$r['activity']): ?><tr><td colspan="5">No follow-up activity in this period.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<div class="card table-wrap">
  <h2>Blogs and pages</h2>
  <table>
    <thead><tr><th>Type</th><th>Title</th><th>Status</th><th>Created</th><th>Published</th><th>Last updated</th></tr></thead>
    <tbody>
    <?php foreach (['Blog' => $r['posts'], 'Page' => $r['pages']] as $type => $items): foreach ($items as $p): ?>
      <tr><td><?= $type ?></td><td><?= e($p['title']) ?></td><td><span class="tag <?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
        <td><?= e($day($p['created_at'])) ?></td><td><?= e($day($p['published_at'] ?? null)) ?></td><td><?= e($day($p['updated_at'])) ?></td></tr>
    <?php endforeach; endforeach; ?>
    <?php if (!$r['posts'] && !$r['pages']): ?><tr><td colspan="6">Nothing was created or changed in this period.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
