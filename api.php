<?php

set_time_limit(60);

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Europe/Berlin');
}

$ENGINE = __DIR__ . '/engine/engine.js';
require_once __DIR__ . '/includes/geography_data.php';
require_once __DIR__ . '/includes/geography.php';
require_once __DIR__ . '/includes/dictionaries.php';
require_once __DIR__ . '/includes/history.php';

function respond_json(array $obj, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($obj, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function norm_number(string $raw): array {
    $d = preg_replace('/\D/', '', $raw);
    if (strlen($d) < 8 || strlen($d) > 15) return [];
    return ['phone' => '+' . $d, 'digits' => $d];
}

function wa_requester_country(): ?string {
    $al = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
    foreach (explode(',', $al) as $tag) {
        $tag = trim(explode(';', $tag)[0]);
        if (preg_match('/^[A-Za-z]{2,3}-([A-Za-z]{2})$/', $tag, $m)) {
            return strtoupper($m[1]);
        }
    }
    return null;
}

function wa_requester_tz(): ?string {
    $tzParam = $_GET['tz'] ?? null;
    if (is_string($tzParam) && $tzParam !== ''
        && in_array($tzParam, DateTimeZone::listIdentifiers(), true)) {
        return $tzParam;
    }
    $cc = wa_requester_country();
    if ($cc === null) return null;
    return DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $cc)[0] ?? null;
}

if (!isset($_GET['number?']) && !isset($_GET['number']) && !isset($_GET['num'])) {
    respond_json(['error' => 'no_request', 'api' => '/api.php?number?=+905555555555']);
}

$raw = $_GET['number?'] ?? $_GET['number'] ?? $_GET['num'];
$n = norm_number($raw);
if (!$n) respond_json(['error' => 'bad_number', 'hint' => 'Format: +905555555555'], 400);

$ts = date('c');

$geo = wa_geo_lookup($n['digits']);

$cmd = 'LD_LIBRARY_PATH= node ' . escapeshellarg($ENGINE) . ' ' . escapeshellarg($n['digits']) . ' 2>&1';
$raw_out = shell_exec($cmd);
$out = json_decode(trim((string)$raw_out), true);

if (!is_array($out) || !isset($out['wa_response'])) {
    respond_json([
        'error'  => 'engine_error',
        'detail' => is_string($raw_out) ? substr(trim($raw_out), 0, 400) : 'no output',
    ], 502);
}

$w = $out['wa_response'];

$hist = History::get($n['phone']);

$data = wa_build_result($w, $n['digits'], null, $geo, $hist, $out['ban_appeal_status'] ?? null);

History::truncate();

if ($data['banned']) {
    if (($data['appeal']['status'] ?? null) === 'NO_APPEAL_OPENED') {
        $data['appeal']['appealable'] = 'yes';
    }
} else {
    $data['appeal'] = null;
}

if (in_array($data['ban_status'] ?? null, $GLOBALS['WA_MOD_BLOCK_REASONS'], true)) {
    $data['banned'] = null;
}

$banTimeOut = null;
if (is_array($data['ban_time'])) {
    $serverNow = new DateTime('now', new DateTimeZone('UTC'));
    $banTimeOut['server'] = $serverNow->format('Y-m-d H:i:s') . ' UTC';

    $reqTz = wa_requester_tz();
    if ($reqTz !== null) {
        $dtLocal = new DateTime('now', new DateTimeZone($reqTz));
        $banTimeOut['local'] = $dtLocal->format('Y-m-d H:i:s T') . ' (' . $reqTz . ')';
    }
}

$out = [

    'phone'            => $data['phone'],
    'number_valid'     => $data['phone_country']['valid'] ?? null,
    'intl'             => $data['phone_country']['intl'] ?? null,
    'iso'              => $data['phone_country']['iso'] ?? null,
    'country'          => $data['phone_country']['country'] ?? null,
    'banned'           => $data['banned'],
    'ban_status'       => $data['ban_status'],
    'ban_type'         => $data['ban_type'],
    'ban_time_server'  => $banTimeOut['server'] ?? null,
    'ban_time_local'   => $banTimeOut['local'] ?? null,
    'violation_type'   => $data['violation']['type'] ?? null,
    'appealable'       => wa_appealable_label($data['appeal']['appealable'] ?? null),
    'appeal_status'    => $data['appeal']['status'] ?? null,
    'appeal_created_at'=> isset($data['appeal']['created_at']['gmt3'])
                        ? $data['appeal']['created_at']['gmt3']
                        : ($data['appeal']['created_at'] ?? null),
    'is_eu_smb'        => $data['appeal']['is_eu_smb'] ?? null,
];

respond_json(array_filter($out, fn($v) => $v !== null), 200);
