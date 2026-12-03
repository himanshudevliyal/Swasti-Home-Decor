<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/core/leads.php';
require_admin();
$me = current_admin();

if (is_post_action()) {
    $id = (int) input('id', 10);
    $action = input('action', 20);
    if ($action === 'delete') {
        db_run('DELETE FROM enquiries WHERE id = ?', [$id]);
        flash('success', 'Enquiry deleted.');
    } elseif ($action === 'status') {
        $status = input('status', 20);
        // a cancellation needs a reason, so it is completed on the detail page
        if ($status === 'cancelled') {
            flash('error', 'Choose the cancel reason and save.');
            redirect(admin_url('enquiry-view.php') . '?id=' . $id . '&status=cancelled');
        }
        try {
            update_lead($id, $status, '', '', db_value('SELECT follow_up_date FROM enquiries WHERE id = ?', [$id]), $me['name']);
            flash('success', 'Status changed to ' . LEAD_STATUSES[$status] . '.');
        } catch (InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
        }
    }
    redirect(admin_url('enquiries.php'));
}

$status = input('status', 20, $_GET);
if (!isset(LEAD_STATUSES[$status])) $status = '';
$search = input('q', 60, $_GET);
// "All" leaves spam out so it does not clutter real leads
$conditions = [$status !== '' ? 'e.status = ?' : "e.status <> 'spam'"];
$params = $status !== '' ? [$status] : [];
if ($search !== '') {
    $conditions[] = '(e.name LIKE ? OR e.phone LIKE ? OR e.area LIKE ? OR e.service LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    array_push($params, $like, $like, $like, $like);
}
$where = 'WHERE ' . implode(' AND ', $conditions);
$counts = [];
foreach (db_all('SELECT status, COUNT(*) AS n FROM enquiries GROUP BY status') as $r) $counts[$r['status']] = (int) $r['n'];
$pg = paginate((int) db_value("SELECT COUNT(*) FROM enquiries e $where", $params), 20);
$rows = db_all("SELECT e.*, p.name AS product,
        (SELECT COUNT(*) FROM enquiry_notes n WHERE n.enquiry_id = e.id) AS notes
    FROM enquiries e LEFT JOIN products p ON p.id = e.product_id $where ORDER BY e.id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['limit'], $pg['offset']]));

admin_header('Enquiries', 'enquiries.php');
?>
<div class="head"><h1>Enquiries</h1>
<form class="search" method="get" role="search">
  <?= icon('search') ?><input name="q" maxlength="60" value="<?= e($search) ?>" placeholder="Search name, phone or area" aria-label="Search enquiries">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
</form></div>

<?php if (can_edit()): ?>
<form method="get" action="<?= admin_url('report.php') ?>" class="card row range">
  <input type="hidden" name="download" value="enquiries">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <label>From<input type="date" name="from" value="<?= date('Y-m-01') ?>" max="<?= date('Y-m-d') ?>" required></label>
  <label>To<input type="date" name="to" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
  <button class="btn" type="submit">Download <?= $status !== '' ? e(LEAD_STATUSES[$status]) : 'enquiries' ?> (Excel)</button>
</form>
<?php endif; ?>

<nav class="tabs">
  <a href="?"<?= $status === '' ? ' class="on"' : '' ?>>All <small><?= array_sum($counts) - ($counts['spam'] ?? 0) ?></small></a>
  <?php foreach (LEAD_STATUSES as $key => $label): ?><a href="?status=<?= $key ?>"<?= $status === $key ? ' class="on"' : '' ?>><?= e($label) ?> <small><?= $counts[$key] ?? 0 ?></small></a><?php endforeach; ?>
</nav>

<div class="card table-wrap">
  <table class="leads">
    <thead><tr><th>Customer</th><th>Requirement</th><th>Received</th><th>Follow-up</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $id = (int) $r['id']; ?>
      <tr>
        <td><a class="who" href="<?= admin_url('enquiry-view.php?id=' . $id) ?>"><b><?= e($r['name']) ?></b></a><small><?= e($r['phone']) ?></small></td>
        <td><?= e($r['product'] ?: ($r['service'] ?: ucfirst($r['type']))) ?><small><?= e($r['area']) ?></small></td>
        <td><?= e(date('d M Y', strtotime($r['created_at']))) ?><small><?= e(date('g:i a', strtotime($r['created_at']))) ?></small></td>
        <td><?php if ($r['follow_up_date']): ?><span class="<?= $r['follow_up_date'] <= date('Y-m-d') ? 'due' : '' ?>"><?= e(date('d M', strtotime($r['follow_up_date']))) ?></span><?php else: ?>-<?php endif; ?></td>
        <td>
          <?php if (!can_edit()): ?><span class="tag <?= e($r['status']) ?>"><?= e(LEAD_STATUSES[$r['status']] ?? $r['status']) ?></span><?php else: ?>
          <form method="post" class="status-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $id ?>">
            <select name="status" class="tag <?= e($r['status']) ?>" data-autosubmit aria-label="Status of <?= e($r['name']) ?>">
              <?php foreach (LEAD_STATUSES as $key => $label): ?><option value="<?= $key ?>"<?= $r['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
            <noscript><button class="btn small ghost" type="submit">Save</button></noscript>
          </form>
          <?php endif; ?>
        </td>
        <td class="actions">
          <a class="btn small ghost" href="<?= admin_url('enquiry-view.php?id=' . $id) ?>">View<?= $r['notes'] ? ' (' . (int) $r['notes'] . ')' : '' ?></a>
          <?= action_button('delete', $id, 'Delete', 'danger', 'Delete this enquiry and its history?') ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No enquiries here.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager_html($pg, array_filter(['status' => $status, 'q' => $search])) ?>
<?php admin_footer(); ?>
