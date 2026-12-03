<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/core/leads.php';
require_admin();
$me = current_admin();
$count = fn(string $sql) => (int) db_value($sql);

$new = $count("SELECT COUNT(*) FROM enquiries WHERE status = 'new'");
$contacted = $count("SELECT COUNT(*) FROM enquiries WHERE status = 'contacted'");
$converted = $count("SELECT COUNT(*) FROM enquiries WHERE status = 'converted'");
$followed = $count("SELECT COUNT(*) FROM enquiries WHERE status NOT IN ('new', 'spam')");
$total = $count("SELECT COUNT(*) FROM enquiries WHERE status <> 'spam'");
$today = $count('SELECT COUNT(*) FROM enquiries WHERE created_at >= CURDATE()');
$upcoming = $count("SELECT COUNT(*) FROM enquiries WHERE preferred_date >= CURDATE() AND status NOT IN ('converted', 'cancelled', 'spam')");
$newNames = db_all("SELECT name FROM enquiries WHERE status = 'new' ORDER BY id DESC LIMIT 4");
$visitNames = db_all("SELECT name FROM enquiries WHERE preferred_date >= CURDATE() AND status NOT IN ('converted', 'cancelled', 'spam') ORDER BY preferred_date LIMIT 4");
$latest = db_all("SELECT id, name, phone, service, type, status, created_at FROM enquiries WHERE status <> 'spam' ORDER BY id DESC LIMIT 4");

/* calendar of requested visit dates */
$month = input('m', 7, $_GET);
$first = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) ? new DateTime($month . '-01') : new DateTime('first day of this month');
$first->setTime(0, 0);
$booked = [];
foreach (db_all('SELECT preferred_date AS d, COUNT(*) AS n FROM enquiries WHERE preferred_date BETWEEN ? AND ? GROUP BY preferred_date',
    [$first->format('Y-m-01'), $first->format('Y-m-t')]) as $r) $booked[$r['d']] = (int) $r['n'];
$visits = db_all("SELECT name, service, area, preferred_date FROM enquiries WHERE preferred_date >= CURDATE() AND status NOT IN ('converted', 'cancelled', 'spam') ORDER BY preferred_date, id LIMIT 4");

$avatars = function (array $people, int $all): string {
    $html = '<span class="faces">';
    foreach ($people as $p) $html .= '<i>' . e(mb_strtoupper(mb_substr($p['name'], 0, 1))) . '</i>';
    if ($all > count($people)) $html .= '<i class="rest">+' . ($all - count($people)) . '</i>';
    return $html . '</span>';
};
$percent = fn(int $a, int $b) => $b ? (int) round($a * 100 / $b) : 0;

$bars = [['Enquiries', 'followed up', $followed, $total, 'enquiries.php', 'butter', 'inbox']];
if (has_module('posts')) $bars[] = ['Blog', 'articles published', $count("SELECT COUNT(*) FROM posts WHERE status = 'published'"), $count('SELECT COUNT(*) FROM posts'), 'posts.php', 'rose', 'pen'];
if (has_module('pages')) $bars[] = ['Pages', 'custom pages published', $count("SELECT COUNT(*) FROM pages WHERE status = 'published'"), $count('SELECT COUNT(*) FROM pages'), 'pages.php', 'lilac', 'file'];
if (has_module('products')) $bars[] = ['Catalogue', 'products live', $count("SELECT COUNT(*) FROM products WHERE status = 'published'"), $count('SELECT COUNT(*) FROM products'), 'products.php', 'lilac', 'box'];

admin_header('Dashboard', 'dashboard.php');
?>
<header class="topline">
  <h1>Welcome back, <?= e(ucfirst($me['name'])) ?> <span aria-hidden="true">&#128075;</span></h1>
  <form class="search" method="get" action="<?= admin_url('enquiries.php') ?>" role="search">
    <?= icon('search') ?><input name="q" maxlength="60" placeholder="Search name, phone or area" aria-label="Search enquiries">
  </form>
</header>

<?php if (env('SMTP_HOST') === ''): ?><p class="alert">Email notifications are off. Add SMTP settings to the .env file to receive enquiries by email.</p><?php endif; ?>

<div class="dash">
  <div class="dash-main">
    <h2>Needs your attention <em>(<?= $new + $upcoming ?>)</em></h2>
    <div class="duo">
      <a class="tile sage" href="<?= admin_url('enquiries.php?status=new') ?>">
        <span class="chip"><?= $today ?> today</span>
        <?= $avatars($newNames, $new) ?>
        <b>New enquiries</b><span class="go"><?= icon('arrow') ?></span>
      </a>
      <a class="tile rose" href="<?= admin_url('enquiries.php') ?>">
        <span class="chip"><?= $upcoming ?> upcoming</span>
        <?= $avatars($visitNames, $upcoming) ?>
        <b>Home visits</b><span class="go"><?= icon('arrow') ?></span>
      </a>
    </div>

    <h2>Progress</h2>
    <div class="trio">
      <?php foreach ([['In Discussion', $contacted, 'enquiries.php?status=contacted', 'sage'], ['Converted', $converted, 'enquiries.php?status=converted', 'butter'], ['Subscribers', $count('SELECT COUNT(*) FROM subscribers'), 'subscribers.php', 'lilac']] as [$label, $n, $link, $tone]): ?>
        <a class="tile small <?= $tone ?>" href="<?= admin_url($link) ?>"><span><?= e($label) ?></span><b><?= $n ?></b><span class="go"><?= icon('arrow') ?></span></a>
      <?php endforeach; ?>
    </div>
    <div class="bars">
    <?php foreach ($bars as [$tag, $label, $done, $all, $link, $tone, $ic]): ?>
      <a class="tile bar <?= $tone ?>" href="<?= admin_url($link) ?>">
        <span class="head-line"><span class="dot"><?= icon($ic) ?></span><?= e($tag) ?></span>
        <span class="go"><?= icon('arrow') ?></span>
        <small><?= $done ?> of <?= $all ?> <?= e($label) ?></small>
        <b><?= $percent($done, $all) ?>% complete</b>
        <span class="track"><span style="width:<?= $percent($done, $all) ?>%"></span></span>
      </a>
    <?php endforeach; ?>
    </div>
  </div>

  <aside class="dash-side">
    <h2>Visit schedule</h2>
    <div class="calendar">
      <div class="cal-head">
        <strong><?= e($first->format('F Y')) ?></strong>
        <a href="?m=<?= (clone $first)->modify('-1 month')->format('Y-m') ?>" aria-label="Previous month">&#8249;</a>
        <a href="?m=<?= (clone $first)->modify('+1 month')->format('Y-m') ?>" aria-label="Next month">&#8250;</a>
      </div>
      <div class="cal-grid">
        <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d): ?><span class="dow"><?= $d ?></span><?php endforeach; ?>
        <?php for ($i = 1; $i < (int) $first->format('N'); $i++): ?><span></span><?php endfor; ?>
        <?php for ($d = 1, $days = (int) $first->format('t'); $d <= $days; $d++):
            $date = $first->format('Y-m-') . sprintf('%02d', $d);
            $class = trim(($date === date('Y-m-d') ? 'today ' : '') . (isset($booked[$date]) ? 'booked' : '')); ?>
          <span class="<?= $class ?>"<?= isset($booked[$date]) ? ' title="' . $booked[$date] . ' visit request(s)"' : '' ?>><?= $d ?></span>
        <?php endfor; ?>
      </div>
    </div>

    <?php foreach ($visits as $v): ?>
      <a class="event" href="<?= admin_url('enquiries.php?q=' . rawurlencode($v['name'])) ?>">
        <span class="dot"><?= icon('calendar') ?></span>
        <span><b><?= e($v['name']) ?></b><small><?= e(date('d M', strtotime($v['preferred_date']))) ?> &middot; <?= e(implode(', ', array_filter([$v['service'], $v['area']]))) ?></small></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$visits): ?><p class="event empty-note">No upcoming visits yet. Dates chosen in the booking form appear here.</p><?php endif; ?>

    <h2>Latest enquiries</h2>
    <?php foreach ($latest as $r): ?>
      <a class="event plain" href="<?= admin_url('enquiry-view.php?id=' . (int) $r['id']) ?>">
        <span class="dot"><?= e(mb_strtoupper(mb_substr($r['name'], 0, 1))) ?></span>
        <span><b><?= e($r['name']) ?></b><small><?= e($r['service'] ?: ucfirst($r['type'])) ?> &middot; <?= e(date('d M, g:i a', strtotime($r['created_at']))) ?></small></span>
        <span class="tag <?= e($r['status']) ?>"><?= e(LEAD_STATUSES[$r['status']] ?? $r['status']) ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$latest): ?><p class="event empty-note">No enquiries yet.</p><?php endif; ?>
  </aside>
</div>
<?php admin_footer(); ?>
