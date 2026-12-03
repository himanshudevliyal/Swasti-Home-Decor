<?php
// Lead follow-up: statuses, reasons and history of every enquiry.
declare(strict_types=1);

const LEAD_STATUSES = [
    'new' => 'New Lead',
    'pending' => 'Pending',
    'contacted' => 'In Discussion',
    'converted' => 'Converted',
    'cancelled' => 'Cancelled',
    'spam' => 'Spam',
];
const CANCEL_REASONS = ['Price too high', 'Not interested now', 'Chose another vendor', 'Outside service area', 'Not reachable', 'Wrong number', 'Other'];

/**
 * Applies a follow-up to an enquiry and writes it to the history.
 * @throws InvalidArgumentException with a message that can be shown to the admin
 */
function update_lead(int $id, string $status, string $comment, string $reason, ?string $followUp, string $admin): void
{
    $lead = db_one('SELECT status, follow_up_date FROM enquiries WHERE id = ?', [$id]);
    if (!$lead) throw new InvalidArgumentException('This enquiry no longer exists.');
    if (!isset(LEAD_STATUSES[$status])) throw new InvalidArgumentException('Please choose a status.');
    if (has_markup($comment)) throw new InvalidArgumentException('Comments must be plain text.');
    if ($status === 'cancelled') {
        if (!in_array($reason, CANCEL_REASONS, true)) throw new InvalidArgumentException('Please choose why this lead was cancelled.');
        if ($reason === 'Other' && $comment === '') throw new InvalidArgumentException('Please write the reason in the comment box.');
    } else {
        $reason = '';
    }
    if ($followUp !== null) {
        $d = DateTime::createFromFormat('!Y-m-d', $followUp);
        if (!$d || $d->format('Y-m-d') !== $followUp) throw new InvalidArgumentException('Follow-up date is not valid.');
    }
    // finished leads need no further follow-up
    if (in_array($status, ['converted', 'cancelled', 'spam'], true)) $followUp = null;

    $changed = $status !== $lead['status'];
    if (!$changed && $comment === '' && $reason === '' && $followUp === $lead['follow_up_date']) {
        throw new InvalidArgumentException('Nothing to save. Change the status, date or add a comment.');
    }
    db_run('UPDATE enquiries SET status = ?, follow_up_date = ? WHERE id = ?', [$status, $followUp, $id]);
    db_run('INSERT INTO enquiry_notes (enquiry_id, admin_name, status_from, status_to, reason, comment, follow_up_date) VALUES (?,?,?,?,?,?,?)',
        [$id, $admin, $lead['status'], $status, $reason ?: null, $comment ?: null, $followUp]);
}
