<?php

$WA_MOD_BLOCK_REASONS = ['too_recent', 'too_many', 'too_many_all_methods', 'too_many_guesses', 'temporarily_unavailable'];

$WA_APPEALABLE = [
    'yes' => ['en' => 'Appeal available (Request review)'],
    'no'  => ['en' => 'Appeal not available'],
];

function wa_appealable_label(?string $v): ?string {
    if ($v === null) return null;
    $d = $GLOBALS['WA_APPEALABLE'][$v] ?? null;
    return is_array($d) ? ($d['en'] ?? $v) : $v;
}

$WA_MOD_BLOCK_REASONS = ['too_recent', 'too_many', 'too_many_all_methods', 'too_many_guesses', 'temporarily_unavailable'];

function wa_time_block(?string $iso): ?array {
    if (!$iso) return null;
    try { $dt = new DateTimeImmutable($iso); }
    catch (Exception $e) { return null; }
    $tr  = $dt->setTimezone(new DateTimeZone('+03:00'));
    $loc = $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
    $utc = $dt->setTimezone(new DateTimeZone('UTC'));
    return [
        'date'   => $tr->format('Y-m-d'),
        'time'   => $tr->format('H:i:s'),
        'tz'     => 'GMT+3',
        'gmt3'   => $tr->format('Y-m-d H:i:s') . ' GMT+3',
        'cet'    => $loc->format('Y-m-d H:i:s') . ' ' . $loc->format('T'),
        'iso'    => $dt->format('c'),
        'utc'    => $utc->format('c'),
    ];
}

$WA_EU_ISO = ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU',
              'IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'];

function wa_build_result(array $w, string $digits, ?array $ref, ?array $geo, ?array $hist,
                         ?array $server = null): array {
    $reason = $w['reason'] ?? null;
    $banned = ($reason === 'blocked');

    $srvOk = is_array($server) && !empty($server['parse_ok']);

    $phone = '+' . $digits;
    $country = null;
    if (is_array($geo) && empty($geo['error'])) {
        $country = [
            'intl'         => $geo['intl'] ?? null,
            'national'     => $geo['national'] ?? null,
            'calling_code' => $geo['calling_code'] ?? null,
            'iso'          => $geo['iso'] ?? null,
            'country'      => $geo['country'] ?? null,
            'valid'        => $geo['valid'] ?? null,
        ];
    }

    $isEU = is_array($geo) && in_array($geo['iso'] ?? null, $GLOBALS['WA_EU_ISO'], true);
    $modBlock = in_array($reason, $GLOBALS['WA_MOD_BLOCK_REASONS'], true);
    $notRegistered = ($reason === 'incorrect' || $reason === 'new' || ($reason === null && ($w['status'] ?? null) === 'ok'));

    $banStatus = $banned ? 'banned' : ($modBlock ? ($reason ?? 'unknown') : ($notRegistered ? 'not_banned' : 'unknown'));

    $vCode = isset($w['violation_type']) ? (string)$w['violation_type'] : null;

    if ($ref !== null && !empty($ref['ban_type'])) {
        $banType = (string)$ref['ban_type'];
    } elseif ($banned && $srvOk && strtolower((string)($server['status'] ?? '')) === 'banned') {
        $banType = 'permanent';
    } elseif ($modBlock) {
        $banType = null;
    } else {
        $banType = null;
    }

    $banTime = null;
    if ($srvOk && !empty($server['ban_time'])) {
        $iso = gmdate('Y-m-d\TH:i:s\Z', (int)$server['ban_time']);
        $banTime = wa_time_block($iso);
    } elseif ($ref !== null && !empty($ref['ban_time'])) {
        $banTime = wa_time_block($ref['ban_time']);
    } elseif ($hist && !empty($hist['ban_first_seen'])) {

        $iso = str_replace(' ', 'T', substr($hist['ban_first_seen'], 0, 19)) . date('P');
        try { $banTime = wa_time_block($iso); }
        catch (Exception $e) { $banTime = null; }
    }

    $appealable = null;
    if ($ref !== null && isset($ref['appealable'])) {

        $appealable = ($ref['appealable'] === 'evet') ? 'yes'
                    : (($ref['appealable'] === 'hayır') ? 'no' : $ref['appealable']);
    } elseif ($banned) {
        if ($banType === 'temporary') {
            $appealable = 'yes';
        } elseif ($banType === 'permanent') {
            $appealable = $isEU ? 'yes' : 'no';
        }
    } else {
        $appealable = $banned ? null : ($modBlock ? null : 'no');
    }

    $appealStatus = 'NO_APPEAL_OPENED';
    $appealCreatedAt = null;
    if ($srvOk && !empty($server['status'])) {
        $st = strtoupper((string)$server['status']);

        $appealStatus = ($st === 'BANNED') ? 'banned' : (($st === 'UNBANNED') ? 'unbanned' : $st);
        if (!empty($server['appeal_creation_time'])) {
            $iso = gmdate('Y-m-d\TH:i:s\Z', (int)$server['appeal_creation_time']);
            $appealCreatedAt = wa_time_block($iso);
        }
    } elseif ($ref !== null && !empty($ref['appeal_status'])) {
        $appealStatus = (string)$ref['appeal_status'];
        if (!empty($ref['appeal_created_at'])) {
            $appealCreatedAt = wa_time_block($ref['appeal_created_at']);
        }
    } elseif ($hist && !empty($hist['appeal'])) {
        $a = $hist['appeal'];
        if (!empty($a['status'])) {
            $appealStatus = (string)$a['status'];
            if (!empty($a['filed_at'])) {
                $iso = str_replace(' ', 'T', substr($a['filed_at'], 0, 19)) . date('P');
                try { $appealCreatedAt = wa_time_block($iso); }
                catch (Exception $e) { $appealCreatedAt = null; }
            }
        }
    }

    if ($banned && $appealStatus === 'banned') {
        $banType = 'permanent';
    }

    return [
        'phone'         => $phone,
        'phone_country' => $country,

        'banned'      => $banned,
        'ban_status'  => $banStatus,

        'ban_type'        => $banType,

        'ban_time'        => $banTime,

        'violation' => array_merge([

            'type'             => $vCode,
        ], array_filter([

            'violated_policy'     => $w['violated_policy'] ?? null,
            'violation_reason'    => $w['violation_reason'] ?? null,
            'custom_block_screen' => $w['custom_block_screen'] ?? null,
        ], fn($x) => $x !== null && $x !== '')),

        'appeal' => [
            'appealable'        => $appealable,
            'status'            => $appealStatus,
            'created_at'        => $appealCreatedAt,
            'is_eu_smb'         => $isEU,
        ],
    ];
}
