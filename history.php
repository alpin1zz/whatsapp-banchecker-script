<?php

require_once __DIR__ . '/includes/history.php';

$logs = [];
foreach (History::all() as $phone => $v) {
    $logs[] = [
        'phone'            => $phone,
        'checks'           => $v['checks'] ?? 0,
        'banned'           => !empty($v['ban_last_seen']) && (empty($v['unbanned_first_seen']) || strtotime($v['ban_last_seen']) > strtotime($v['unbanned_first_seen'])),
        'last_reason'      => $v['last_reason'] ?? null,
        'violation_type'   => $v['violation_type'] ?? null,
        'appeal_status'    => 'NO_APPEAL_OPENED',
        'last_check'       => $v['last_check'] ?? null,
    ];
}
usort($logs, fn($a, $b) => strcmp($b['last_check'] ?? '', $a['last_check'] ?? ''));
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['logs' => $logs], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
