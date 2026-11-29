<?php
/** Phase 7: audit decisions with UTF-8-safe excerpts within existing 500-byte description limit. */
require_once __DIR__ . '/procurement-audit-log.php';
function uniAuditDecisionDescription(string $module, string $reference, string $status, string $remarks): string {
    $base = $module . ' ' . $reference . ' ' . $status . '.';
    $remarks = trim($remarks);
    $label = $status === 'rejected' ? ' Rejection reason: ' : ' Remarks: ';
    if ($remarks === '') return $base . ($status === 'rejected' ? ' Rejection reason: Not recorded.' : '');
    $text = $base . $label . $remarks;
    if (strlen($text) <= 500) return $text;
    $suffix = ' [truncated; see original decision]';
    $cut = substr($text, 0, 500 - strlen($suffix));
    while ($cut !== '' && !preg_match('//u', $cut)) $cut = substr($cut, 0, -1);
    return $cut . $suffix;
}
