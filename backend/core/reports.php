<?php
// Date-range reports and Excel (CSV) downloads for the admin.
declare(strict_types=1);

require_once __DIR__ . '/leads.php';

/**
 * Reads ?from=&to= (YYYY-MM-DD). Missing or invalid values fall back to this month until today.
 * @return array{0:string,1:string}
 */
function report_range(array $source): array
{
    $valid = function (string $key) use ($source): ?string {
        $v = input($key, 10, $source);
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    };
    $from = $valid('from') ?? date('Y-m-01');
    $to = $valid('to') ?? date('Y-m-d');
    return $from <= $to ? [$from, $to] : [$to, $from];
}

/** SQL parameters covering the whole of both days */
function report_bounds(string $from, string $to): array
{
    return [$from . ' 00:00:00', $to . ' 23:59:59'];
}

/** Enquiries received in the range, each with its follow-up history in $row['history'] */
function report_enquiries(string $from, string $to, string $status = ''): array
{
    $where = 'e.created_at BETWEEN ? AND ?';
    $params = report_bounds($from, $to);
    if (isset(LEAD_STATUSES[$status])) {
        $where .= ' AND e.status = ?';
        $params[] = $status;
    }
    $rows = db_all("SELECT e.* FROM enquiries e WHERE $where ORDER BY e.id", $params);
    $history = [];
    foreach (db_all("SELECT n.* FROM enquiry_notes n JOIN enquiries e ON e.id = n.enquiry_id WHERE $where ORDER BY n.id", $params) as $n) {
        $history[$n['enquiry_id']][] = $n;
    }
    foreach ($rows as &$r) $r['history'] = $history[$r['id']] ?? [];
    return $rows;
}

/** One line per follow-up: "02 Dec 2026, admin: In Discussion - comment" */
function note_text(array $n): string
{
    $text = date('d M Y', strtotime($n['created_at'])) . ', ' . $n['admin_name'] . ': ' . (LEAD_STATUSES[$n['status_to']] ?? $n['status_to']);
    if ($n['reason']) $text .= ' (' . $n['reason'] . ')';
    if ($n['comment']) $text .= ' - ' . $n['comment'];
    return $text;
}

/** Everything shown on the report page and written into the downloaded report */
function report_data(string $from, string $to): array
{
    $b = report_bounds($from, $to);
    $all = report_enquiries($from, $to);
    $real = array_values(array_filter($all, fn($r) => $r['status'] !== 'spam'));

    $statuses = array_fill_keys(array_keys(LEAD_STATUSES), 0);
    $reasons = [];
    foreach ($all as $r) {
        $statuses[$r['status']] = ($statuses[$r['status']] ?? 0) + 1;
        if ($r['status'] === 'cancelled') {
            // the latest cancellation note holds the reason
            $reason = 'Not recorded';
            foreach ($r['history'] as $n) if ($n['reason']) $reason = $n['reason'];
            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
        }
    }
    arsort($reasons);

    // follow-up work done in the range, including on older enquiries
    $activity = db_all('SELECT n.*, e.name, e.phone FROM enquiry_notes n JOIN enquiries e ON e.id = n.enquiry_id
        WHERE n.created_at BETWEEN ? AND ? ORDER BY n.id DESC', $b);
    $byAdmin = [];
    foreach ($activity as $n) $byAdmin[$n['admin_name']] = ($byAdmin[$n['admin_name']] ?? 0) + 1;

    $posts = has_module('posts') ? db_all("SELECT title, status, created_at, published_at, updated_at FROM posts
        WHERE published_at BETWEEN ? AND ? OR created_at BETWEEN ? AND ? OR updated_at BETWEEN ? AND ? ORDER BY COALESCE(published_at, created_at)", array_merge($b, $b, $b)) : [];
    $pages = has_module('pages') ? db_all('SELECT title, status, created_at, updated_at FROM pages
        WHERE created_at BETWEEN ? AND ? OR updated_at BETWEEN ? AND ? ORDER BY created_at', array_merge($b, $b)) : [];

    $inRange = fn(?string $date) => $date !== null && $date >= $b[0] && $date <= $b[1];
    $talked = count(array_filter($real, fn($r) => (bool) $r['history']));

    $summary = [
        'Enquiries received' => count($real),
        'Followed up (spoken to)' => $talked,
        'Not yet contacted' => count($real) - $talked,
        'Converted' => $statuses['converted'],
        'Cancelled' => $statuses['cancelled'],
        'New subscribers' => (int) db_value('SELECT COUNT(*) FROM subscribers WHERE created_at BETWEEN ? AND ?', $b),
    ];
    if (has_module('posts')) {
        $summary['Blogs published'] = count(array_filter($posts, fn($p) => $p['status'] === 'published' && $inRange($p['published_at'])));
        $summary['Blogs written'] = count(array_filter($posts, fn($p) => $inRange($p['created_at'])));
    }
    if (has_module('pages')) $summary['Pages created'] = count(array_filter($pages, fn($p) => $inRange($p['created_at'])));

    return compact('summary', 'statuses', 'reasons', 'activity', 'byAdmin', 'posts', 'pages') + ['enquiries' => $all];
}

/** Sends rows as a CSV file that Excel opens correctly, then stops */
function csv_download(string $filename, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Hindi and other non-English text
    foreach ($rows as $row) {
        // a cell starting with these characters would run as a formula in a spreadsheet
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $row), ',', '"', '');
    }
    exit;
}

/** Header row plus one row per enquiry, with the whole conversation in the last column */
function enquiry_sheet(array $enquiries): array
{
    $date = fn(?string $d, string $format = 'd M Y') => $d ? date($format, strtotime($d)) : '';
    $rows = [['Received', 'Name', 'Phone', 'Email', 'Area', 'Service', 'Message', 'Preferred visit', 'Status', 'Cancel reason', 'Next follow-up', 'Follow-ups', 'Comments / response']];
    foreach ($enquiries as $r) {
        $reason = '';
        foreach ($r['history'] as $n) if ($n['reason']) $reason = $n['reason'];
        $rows[] = [$date($r['created_at'], 'd M Y H:i'), $r['name'], $r['phone'], $r['email'], $r['area'], $r['service'], $r['message'], $date($r['preferred_date']),
            LEAD_STATUSES[$r['status']] ?? $r['status'], $r['status'] === 'cancelled' ? $reason : '', $date($r['follow_up_date']), count($r['history']),
            implode("\n", array_map('note_text', $r['history']))];
    }
    return $rows;
}
