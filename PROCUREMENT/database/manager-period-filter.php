<?php
/** Validated Manila calendar period, inclusive start and exclusive end. */
function uniManagerPeriod(): ?array {
    $from = $_GET['date_from'] ?? '';
    $to = $_GET['date_to'] ?? '';
    if ($from === '' && $to === '') return null;
    $tz = new DateTimeZone('Asia/Manila');
    $parse = static function ($value) use ($tz): ?DateTimeImmutable {
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) return null;
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
        return $d && $d->format('Y-m-d') === $value && (int)$d->format('Y') >= 2000 && (int)$d->format('Y') <= 2100 ? $d : null;
    };
    $a = $parse($from); $b = $parse($to);
    if (!$a || !$b || $a > $b) throw new InvalidArgumentException('Choose a valid start and end date.');
    return ['start'=>$a->format('Y-m-d'), 'end'=>$b->modify('+1 day')->format('Y-m-d'), 'last'=>$b->format('Y-m-d'), 'year'=>(int)$a->format('Y'), 'start_month'=>(int)$a->format('n'), 'last_month'=>(int)$b->format('n')];
}
function uniManagerSingleYear(array $p): bool { return substr($p['start'],0,4) === substr($p['last'],0,4); }
/** Only use a fixed SQL expression authored by the application and dates validated above. */
function uniManagerPeriodSql(?array $p, string $column): string {
    if (!$p) return '';
    return " AND {$column} >= '" . $p['start'] . "' AND {$column} < '" . $p['end'] . "' ";
}
