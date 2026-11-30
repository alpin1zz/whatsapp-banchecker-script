<?php

declare(strict_types=1);

function wa_geo_lookup(string $raw): array {
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if ($digits === '') {
        return ['error' => 'no_digits'];
    }
    $digits = ltrim($digits, '0');

    $found = null; $national = null;
    $maxLen = min(3, strlen($digits));
    for ($L = $maxLen; $L >= 1; $L--) {
        $cc = (int)substr($digits, 0, $L);
        if (isset($GLOBALS['WA_CC_REGIONS'][$cc])) {
            $found = $cc;
            $national = substr($digits, $L);
            break;
        }
    }
    if ($found === null) {
        return ['error' => 'unknown_country_code', 'digits' => $digits];
    }

    $primary = $GLOBALS['WA_CC_REGIONS'][$found][0];
    $mdPrimary = isset($GLOBALS['WA_REGIONS'][$primary])
        ? $GLOBALS['WA_REGIONS'][$primary]
        : ($GLOBALS['WA_NONGEO'][(string)$found] ?? null);
    $waNpfp = $mdPrimary !== null ? ($GLOBALS['WA_NPPFX'][$primary]['npfp'] ?? null) : null;
    if ($mdPrimary !== null && $waNpfp !== null && $waNpfp !== '') {
        $nptr = $GLOBALS['WA_NPPFX'][$primary]['nptr'] ?? null;
        $m = [];
        if (@preg_match('/^(?:' . $waNpfp . ')/D', $national, $m) === 1) {
            $isViable = !empty($mdPrimary['general'])
                && @preg_match('/^(?:' . $mdPrimary['general'] . ')$/D', $national) === 1;

            $lastGroup = (count($m) > 1 && $m[count($m) - 1] !== '') ? $m[count($m) - 1] : null;
            $useTransform = ($nptr !== null && $nptr !== '' && $lastGroup !== null);
            $stripped = $useTransform
                ? preg_replace('/^(?:' . $waNpfp . ')/', $nptr, $national, 1)
                : preg_replace('/^(?:' . $waNpfp . ')/', '', $national, 1);
            if ($stripped !== null && $stripped !== $national) {

                $stillViable = !empty($mdPrimary['general'])
                    && @preg_match('/^(?:' . $mdPrimary['general'] . ')$/D', $stripped) === 1;
                if (!$isViable || $stillViable) {
                    $national = $stripped;
                }
            }
        }
    }

    $region = null;
    $regions = $GLOBALS['WA_CC_REGIONS'][$found];
    if (count($regions) === 1) {
        $region = $regions[0];

        if (!isset($GLOBALS['WA_REGIONS'][$region])) {
            $ng = $GLOBALS['WA_NONGEO'][(string)$found] ?? null;
            $out = [
                'e164' => '+' . $found . $national,
                'calling_code' => '+' . $found,
                'national' => $national,
                'iso' => $region, 'country' => null,
                'valid' => false, 'type' => null,
            ];
            if ($ng !== null && !empty($ng['general'])
                && wa_geo_desc_match($national, $ng['general'], $ng['pl'] ?? null)) {
                $t = wa_geo_number_type($ng, $national);
                $out['type'] = $t;
                if ($t !== 'unknown') {
                    $plStr = wa_geo_possible_lengths($ng, $national);
                    if ($plStr === null || $plStr === '') {
                        $out['valid'] = true;
                    } else {
                        $pl = array_map('intval', explode(',', $plStr));
                        $out['valid'] = in_array(strlen($national), $pl, true);
                    }

                    if ($out['valid']) {
                        $out['intl'] = wa_geo_format_intl($out['e164'], $region);
                    }
                }
            }
            return $out;
        }
    } else {
        foreach ($regions as $r) {
            $md = $GLOBALS['WA_REGIONS'][$r] ?? null;
            if ($md === null) continue;
            if (!empty($md['ld'])) {

                if (@preg_match('/^(?:' . $md['ld'] . ')/D', $national) === 1) {
                    $region = $r; break;
                }
                continue;
            }

            if (!empty($md['general'])) {
                $t = wa_geo_number_type($md, $national);
                if ($t !== 'unknown') { $region = $r; break; }
            }
        }
    }

    $out = [
        'e164'         => '+' . $found . $national,
        'calling_code' => '+' . $found,
        'national'     => $national,
        'iso'          => $region,
        'country'      => $region !== null
            ? ($GLOBALS['WA_REGION_NAMES'][$region] ?? $region)
            : null,
        'valid'        => false,
        'type'         => null,
    ];

    if ($region === null) {
        $out['error'] = 'unknown_region';
        return $out;
    }

    $md = $GLOBALS['WA_REGIONS'][$region];
    $type = wa_geo_number_type($md, $national);
    $out['type'] = $type;
    if ($type !== 'unknown') {
        $plStr = wa_geo_possible_lengths($md, $national);
        if ($plStr === null || $plStr === '') {
            $out['valid'] = true;
        } else {
            $pl = array_map('intval', explode(',', $plStr));
            $out['valid'] = in_array(strlen($national), $pl, true);
        }
    }

    if ($out['valid']) {
        $out['intl'] = wa_geo_format_intl($out['e164'], $region);
    }
    return $out;
}

function wa_geo_number_type(array $md, string $national): string {
    if (!empty($md['general']) && !wa_geo_desc_match($national, $md['general'], $md['pl'] ?? null)) {
        return 'unknown';
    }
    foreach (['PREMIUM_RATE','TOLL_FREE','SHARED_COST','VOIP','PERSONAL_NUMBER',
              'PAGER','UAN','VOICEMAIL'] as $t) {
        $d = $md['types'][$t] ?? null;
        if ($d && !empty($d['p']) && wa_geo_desc_match($national, $d['p'], $d['pl'] ?: null)) {
            return strtolower($t);
        }
    }
    $fx = $md['types']['FIXED_LINE'] ?? null;
    $mo = $md['types']['MOBILE'] ?? null;
    $fxMatch = $fx && !empty($fx['p']) && wa_geo_desc_match($national, $fx['p'], $fx['pl']);
    if ($fxMatch) {

        if (($md['samefixmob'] ?? false)) return 'fixed_line_or_mobile';
        if ($mo && !empty($mo['p']) && wa_geo_desc_match($national, $mo['p'], $mo['pl'])) {
            return 'fixed_line_or_mobile';
        }
        return 'fixed_line';
    }

    if (!($md['samefixmob'] ?? false) && $mo && !empty($mo['p'])
        && wa_geo_desc_match($national, $mo['p'], $mo['pl'])) {
        return 'mobile';
    }
    return 'unknown';
}

function wa_geo_desc_match(string $national, string $pattern, ?string $plStr): bool {
    if ($plStr !== null && $plStr !== '') {
        $pl = array_map('intval', explode(',', $plStr));
        if (!in_array(strlen($national), $pl, true)) {
            return false;
        }
    }

    return @preg_match('/^(?:' . $pattern . ')$/D', $national) === 1;
}

function wa_geo_possible_lengths(array $md, string $national): ?string {
    $order = ['PREMIUM_RATE','TOLL_FREE','SHARED_COST','VOIP','PERSONAL_NUMBER',
              'PAGER','UAN','VOICEMAIL','FIXED_LINE','MOBILE'];
    foreach ($order as $t) {
        $d = $md['types'][$t] ?? null;
        if ($d && !empty($d['p']) && wa_geo_desc_match($national, $d['p'], $d['pl'])) {
            return ($d['pl'] !== '' ? $d['pl'] : ($md['pl'] ?? null));
        }
    }
    return $md['pl'] ?? null;
}

function wa_geo_format_intl(string $e164, string $region): string {
    $d = substr($e164, 1);
    $maxLen = min(3, strlen($d));
    $cc = ''; $primary = null;
    for ($L = $maxLen; $L >= 1; $L--) {
        $c = (int)substr($d, 0, $L);
        if (isset($GLOBALS['WA_CC_REGIONS'][$c])) {
            $cc = (string)$c;
            $primary = $GLOBALS['WA_CC_REGIONS'][$c][0];
            break;
        }
    }
    if ($cc === '') return $e164;
    $nat = substr($d, strlen($cc));

    $rules = $GLOBALS['WA_FMT'][$primary] ?? null;
    if ($rules === null) {

        $rules = $GLOBALS['WA_FMT_NONGEO'][(string)$cc] ?? null;
    }
    if (is_array($rules)) {
        foreach ($rules as $rule) {
            if ($rule['ld'] !== '') {
                $ldPats = explode('&&', $rule['ld']);

                $last = $ldPats[count($ldPats) - 1];
                if (@preg_match('/^(?:' . $last . ')/D', $nat) !== 1) {
                    continue;
                }
            }
            if (@preg_match('/^(?:' . $rule['p'] . ')$/D', $nat) === 1) {
                $out = @preg_replace('/^(?:' . $rule['p'] . ')$/', $rule['f'], $nat);
                if (is_string($out) && $out !== '') {
                    return '+' . $cc . ' ' . wa_geo_sk_slash($cc, $out);
                }
                break;
            }
        }

        return '+' . $cc . ' ' . wa_geo_sk_slash($cc, $nat);
    }

    return '+' . $cc . ' ' . wa_geo_sk_slash($cc, $nat);
}

function wa_geo_sk_slash(string $cc, string $formatted): string {
    if ($cc !== '421') return $formatted;
    $sp = strpos($formatted, ' ');
    if ($sp === false) return $formatted;
    $area = substr($formatted, 0, $sp);
    if (!preg_match('/^(?:[2-59]\d{2}|[2-5]\d)$/', $area)) return $formatted;
    return $area . '/' . substr($formatted, $sp + 1);
}
