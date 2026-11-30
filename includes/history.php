<?php

declare(strict_types=1);

final class History
{
    private static string $logFile = __DIR__ . '/../storage/logs/whatsapp.log';

    private static function parse(): array
    {
        $recs = [];
        if (!is_file(self::$logFile)) return $recs;
        $fh = @fopen(self::$logFile, 'r');
        if (!$fh) return $recs;

        $re = '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3}) ([IWE])\/ \[([^\]]+)\] (.*)$/';

        $curNum = null;
        while (($line = fgets($fh)) !== false) {
            $line = rtrim($line, "\r\n");
            if (!preg_match($re, $line, $m)) continue;
            [$_, $ts, $lvl, $thread, $msg] = $m;

            if (preg_match('/^checker\/number \+(\d+)$/', $msg, $n)) {
                $curNum = '+' . $n[1];
                $recs[$curNum] = $recs[$curNum] ?? ['phone' => $curNum, 'checks' => 0];
                continue;
            }

            if (preg_match('/^reg\/(\S+) number=\+(\d+)/', $msg, $n)) {
                $curNum = '+' . $n[2];
                $recs[$curNum] = $recs[$curNum] ?? ['phone' => $curNum, 'checks' => 0];
                $recs[$curNum]['last_check'] = $ts;
                $recs[$curNum]['last_reason'] = ($n[1] === 'null' || $n[1] === 'unknown') ? null : $n[1];
                continue;
            }

            if ($curNum === null) continue;
            $p = $curNum;
            $recs[$p] = $recs[$p] ?? ['phone' => $p, 'checks' => 0];

            if ($msg === 'register-phone') {
                $recs[$p]['checks']++;
                $recs[$p]['last_check'] = $ts;
            } elseif ($msg === 'registrationutils/dialog/ban cancelable=true') {

                if (empty($recs[$p]['ban_first_seen'])) $recs[$p]['ban_first_seen'] = $ts;
                $recs[$p]['ban_last_seen'] = $ts;
            } elseif (preg_match('/^registration\/response\/error (\S+)/', $msg, $e)) {
                $recs[$p]['last_reason'] = $e[1];

                if (!empty($recs[$p]['ban_last_seen'])
                    && str_replace(' ', 'T', substr($ts, 0, 19)) > substr($recs[$p]['ban_last_seen'], 0, 19)
                    && $e[1] !== 'blocked' && $e[1] !== 'temporarily_unavailable'
                    && empty($recs[$p]['unbanned_first_seen'])) {
                    $recs[$p]['unbanned_first_seen'] = $ts;
                }
            } elseif (preg_match('/^violation_type=(\S+)/', $msg, $v)) {
                $recs[$p]['violation_type'] = $v[1];
            } elseif (preg_match('/^violated_policy=(\S+)/', $msg, $v)) {
                $recs[$p]['violated_policy'] = $v[1];
            } elseif (preg_match('/^SpamWarningActivity started with code (\d+) and expiry \(in seconds\) (-?\d+)/', $msg, $s)) {

                $recs[$p]['spam_warning_code'] = $s[1];
                $recs[$p]['spam_warning_expiry'] = (int)$s[2];
            }
        }
        fclose($fh);
        return $recs;
    }

    public static function get(string $phone): ?array
    {
        return self::parse()[$phone] ?? null;
    }

    public static function all(): array
    {
        return self::parse();
    }

    public static function truncate(): void
    {
        @file_put_contents(self::$logFile, '');
    }
}
