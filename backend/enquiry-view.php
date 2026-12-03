<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/core/leads.php';
require_admin();
$me = current_admin();
$id = (int) input('id', 10, $_GET);
$load = fn() => db_one('SELECT e.*, p.name AS product FROM enquiries e LEFT JOIN products p ON p.id = e.product_id WHERE e.id = ?', [$id]);
$lead = $load();
if (!$lead) redirect(admin_url('enquiries.php'));

$form = ['status' => $lead['status'], 'comment' => '', 'reason' => '', 'follow_up_date' => $lead['follow_up_date']];
if (isset(LEAD_STATUSES[input('status', 20, $_GET)])) $form['status'] = input('status', 20, $_GET);
$error = '';

if (is_post_action()) {
    if (input('action', 20) === 'delete') {
        db_run('DELETE FROM enquiries WHERE id = ?', [$id]);
        flash('success', 'Enquiry deleted.');
        redirect(admin_url('enquiries.php'));
    }
    $form = ['status' => input('status', 20), 'comment' => input('comment', 1000), 'reason' => input('reason', 60), 'follow_up_date' => input('follow_up_date', 10) ?: null];
    try {
        update_lead($id, $form['status'], $form['comment'], $form['reason'], $form['follow_up_date'], $me['name']);
        flash('success', 'Follow-up saved.');
        redirect(admin_url('enquiry-view.php') . '?id=' . $id);
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    }
}

$history = db_all('SELECT * FROM enquiry_notes WHERE enquiry_id = ? ORDER BY id DESC', [$id]);
$others = db_all('SELECT id, service, type, status, created_at FROM enquiries WHERE phone = ? AND id <> ? ORDER BY id DESC LIMIT 5', [$lead['phone'], $id]);
$digits = (string) preg_replace('/\D/', '', $lead['phone']);
if (strlen($digits) === 10) $digits = '91' . $digits;

$details = ['Phone' => $lead['phone'], 'Email' => $lead['email'], 'Area / Locality' => $lead['area'], 'Service' => $lead['service'], 'Product' => $lead['product'],
    'Preferred visit date' => $lead['preferred_date'] ? date('d M Y', strtotime($lead['preferred_date'])) : '', 'Message' => $lead['message']];
foreach (rows_from_json($lead['extra']) as $key => $value) $details[ucfirst((string) $key)] = $value;
$details += ['Came from' => ucfirst($lead['type']) . ' form (' . $lead['source'] . ')', 'Received' => date('d M Y, g:i a', strtotime($lead['created_at'])),
    'Email alert' => str_replace('_', ' ', $lead['mail_status']), 'IP address' => $lead['ip']];

admin_header($lead['name'], 'enquiries.php');
?>
<div class="head">
  <h1><?= e($lead['name']) ?> <span class="tag <?= e($lead['status']) ?>"><?= e(LEAD_STATUSES[$lead['status']] ?? $lead['status']) ?></span></h1>
  <a class="btn ghost" href="<?= admin_url('enquiries.php') ?>">Back to list</a>
</div>

<p class="quick">
  <a class="btn" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $lead['phone'])) ?>">Call <?= e($lead['phone']) ?></a>
  <a class="btn ghost" href="https://wa.me/<?= e($digits) ?>" target="_blank" rel="noopener">WhatsApp</a>
  <?php if ($lead['email']): ?><a class="btn ghost" href="mailto:<?= e($lead['email']) ?>">Email</a><?php endif; ?>
</p>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>

<div class="lead-grid">
  <div>
    <section class="card">
      <h2>Details</h2>
      <dl class="details">
        <?php foreach ($details as $label => $value): if ((string) $value === '') continue; ?><dt><?= e($label) ?></dt><dd><?= nl2br(e($value)) ?></dd><?php endforeach; ?>
      </dl>
    </section>

    <section class="card">
      <h2>History</h2>
      <ol class="timeline">
        <?php foreach ($history as $h): ?>
        <li>
          <header>
            <span class="tag <?= e($h['status_to']) ?>"><?= e(LEAD_STATUSES[$h['status_to']] ?? $h['status_to']) ?></span>
            <?php if ($h['status_from'] !== $h['status_to']): ?><small>from <?= e(LEAD_STATUSES[$h['status_from']] ?? $h['status_from']) ?></small><?php endif; ?>
            <time><?= e(date('d M Y, g:i a', strtotime($h['created_at']))) ?> &middot; <?= e($h['admin_name']) ?></time>
          </header>
          <?php if ($h['reason']): ?><p><b>Reason:</b> <?= e($h['reason']) ?></p><?php endif; ?>
          <?php if ($h['comment']): ?><p><?= nl2br(e($h['comment'])) ?></p><?php endif; ?>
          <?php if ($h['follow_up_date']): ?><p class="muted">Next follow-up: <?= e(date('d M Y', strtotime($h['follow_up_date']))) ?></p><?php endif; ?>
        </li>
        <?php endforeach; ?>
        <li><header><span class="tag new">Received</span><time><?= e(date('d M Y, g:i a', strtotime($lead['created_at']))) ?></time></header><p>Enquiry submitted from the website.</p></li>
      </ol>
    </section>
  </div>

  <aside>
    <?php if (can_edit()): ?>
    <form method="post" class="card update">
      <h2>Update this lead</h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="update">
      <label>Status
        <select name="status" data-status>
          <?php foreach (LEAD_STATUSES as $key => $label): ?><option value="<?= $key ?>"<?= $form['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label data-reason>Cancel reason <small>Required when the status is Cancelled</small>
        <select name="reason">
          <option value="">Choose a reason</option>
          <?php foreach (CANCEL_REASONS as $reason): ?><option<?= $form['reason'] === $reason ? ' selected' : '' ?>><?= e($reason) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Comment <small>What did the customer say?</small>
        <textarea name="comment" rows="5" maxlength="1000" placeholder="e.g. Wants blackout curtains for 3 windows, call again on Friday"><?= e($form['comment']) ?></textarea>
      </label>
      <label>Next follow-up date <input type="date" name="follow_up_date" value="<?= e($form['follow_up_date']) ?>"></label>
      <button class="btn" type="submit">Save follow-up</button>
    </form>
    <?php endif; ?>

    <?php if ($others): ?>
    <section class="card">
      <h2>Same number before</h2>
      <?php foreach ($others as $o): ?>
        <a class="other" href="<?= admin_url('enquiry-view.php?id=' . (int) $o['id']) ?>">
          <span><?= e($o['service'] ?: ucfirst($o['type'])) ?><small><?= e(date('d M Y', strtotime($o['created_at']))) ?></small></span>
          <span class="tag <?= e($o['status']) ?>"><?= e(LEAD_STATUSES[$o['status']] ?? $o['status']) ?></span>
        </a>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?= action_button('delete', $id, 'Delete enquiry', 'danger', 'Delete this enquiry and its history?') ?>
  </aside>
</div>
<?php admin_footer(); ?>
