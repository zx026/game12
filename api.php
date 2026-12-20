<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
function out($a, $c = 200) { http_response_code($c); echo json_encode($a); exit; }
settle_colour();
$u = me(); if (!$u) out(['error' => 'login'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(['error' => 'Session expire ho gaya, page reload karo.'], 403);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$a = $in['a'] ?? '';
$uid = (int)$u['id'];
function pts() { global $db, $uid; $s = $db->prepare('SELECT points FROM users WHERE id=?'); $s->execute([$uid]); return (float)$s->fetchColumn(); }
function take($amt) {
  global $db, $uid;
  $s = $db->prepare('UPDATE users SET points=points-? WHERE id=? AND points>=?'); $s->execute([$amt, $uid, $amt]);
  return $s->rowCount() > 0;
}
function amount($v) { $x = floor((float)$v); return ($x >= 1 && $x <= 100000) ? $x : 0; }
function crash_out($c) {
  if (!$c) out(['error' => 'Round nahi mila']);
  $r = ['done' => (bool)$c['done'], 'points' => pts()];
  if ($c['done']) { $r['crash_at'] = (float)$c['crash_at']; $r['cashed_m'] = $c['cashed_m'] !== null ? (float)$c['cashed_m'] : null; $r['payout'] = (float)$c['payout']; }
  out($r);
}
switch ($a) {
  case 'state':
    $mode = (int)($in['mode'] ?? 30); if (!in_array($mode, [30, 60, 180], true)) $mode = 30;
    $now = microtime(true); $idx = (int)floor($now / $mode);
    round_result($mode, $idx - 1);
    $q = $db->prepare('SELECT idx,result FROM rounds WHERE mode=? AND idx<? ORDER BY idx DESC LIMIT 10'); $q->execute([$mode, $idx]); $hist = $q->fetchAll();
    $q = $db->prepare('SELECT type,val,amt FROM bets WHERE user_id=? AND mode=? AND idx=?'); $q->execute([$uid, $mode, $idx]); $mine = $q->fetchAll();
    $q = $db->prepare('SELECT COUNT(*) n, COALESCE(SUM(amt),0) s, COALESCE(SUM(payout),0) p FROM bets WHERE user_id=? AND mode=? AND idx=?'); $q->execute([$uid, $mode, $idx - 1]); $prev = $q->fetch(); $prev['idx'] = $idx - 1;
    $q = $db->prepare('SELECT crash_at FROM crash WHERE user_id=? AND done=1 ORDER BY id DESC LIMIT 15'); $q->execute([$uid]); $ch = array_map('floatval', array_column($q->fetchAll(), 'crash_at'));
    $q = $db->prepare('SELECT id FROM crash WHERE user_id=? AND done=0 ORDER BY id DESC LIMIT 1'); $q->execute([$uid]); $oid = $q->fetchColumn(); $open = null;
    if ($oid) { $c = crash_resolve((int)$oid, $uid); if ($c && !$c['done']) $open = ['id' => (int)$c['id'], 'started' => (float)$c['started'], 'amt' => (float)$c['amt']]; }
    out(['now' => $now, 'mode' => $mode, 'idx' => $idx, 'points' => pts(), 'hist' => $hist, 'mine' => $mine, 'prev' => $prev, 'chist' => $ch, 'open' => $open]);
  case 'bet':
    $mode = (int)($in['mode'] ?? 0); $type = $in['type'] ?? ''; $val = (string)($in['val'] ?? ''); $amt = amount($in['amt'] ?? 0);
    if (!in_array($mode, [30, 60, 180], true)) out(['error' => 'Galat mode']);
    if ($type === 'c' ? !in_array($val, ['green', 'violet', 'red'], true) : !($type === 'n' && preg_match('/^[0-9]$/', $val))) out(['error' => 'Galat bet']);
    if (!$amt) out(['error' => 'Bet 1 se 100000 points ke beech rakho']);
    $idx = (int)floor(microtime(true) / $mode);
    if (($idx + 1) * $mode - microtime(true) <= 20) out(['error' => 'Bet band hai (aakhri 20 second)']);
    try {
      $db->exec('BEGIN IMMEDIATE');
      if (!take($amt)) { $db->exec('ROLLBACK'); out(['error' => 'Itne points nahi hain']); }
      $db->prepare('INSERT INTO bets(user_id,mode,idx,type,val,amt,created) VALUES(?,?,?,?,?,?,?)')->execute([$uid, $mode, $idx, $type, $val, $amt, time()]);
      $db->exec('COMMIT');
    } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} out(['error' => 'Dobara try karo'], 500); }
    out(['ok' => true, 'points' => pts()]);
  case 'crash_start':
    $amt = amount($in['amt'] ?? 0); $auto = (float)($in['auto'] ?? 0); if ($auto < 1.01) $auto = 0;
    if (!$amt) out(['error' => 'Bet 1 se 100000 points ke beech rakho']);
    $q = $db->prepare('SELECT id FROM crash WHERE user_id=? AND done=0'); $q->execute([$uid]);
    foreach ($q->fetchAll() as $o) { $c = crash_resolve((int)$o['id'], $uid); if ($c && !$c['done']) out(['error' => 'Ek round abhi chal raha hai']); }
    $fs = $db->prepare('SELECT crash_at FROM forced_crash WHERE user_id=?'); $fs->execute([$uid]);
    $forced = $fs->fetchColumn();
    if ($forced !== false) { $ca = min(max((float)$forced, 1.0), 500.0); }
    else { $ca = min(max(floor(97 / (1 - random_int(0, 999999) / 1000000)) / 100, 1), 500); }
    $st = microtime(true);
    try {
      $db->exec('BEGIN IMMEDIATE');
      if (!take($amt)) { $db->exec('ROLLBACK'); out(['error' => 'Itne points nahi hain']); }
      $db->prepare('INSERT INTO crash(user_id,amt,auto,crash_at,started) VALUES(?,?,?,?,?)')->execute([$uid, $amt, $auto, $ca, $st]);
      $id = (int)$db->lastInsertId(); $db->exec('COMMIT');
    } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} out(['error' => 'Dobara try karo'], 500); }
    if ($forced !== false) $db->prepare('DELETE FROM forced_crash WHERE user_id=?')->execute([$uid]);
    out(['id' => $id, 'started' => $st, 'now' => microtime(true), 'points' => pts()]);
  case 'crash_status':
    crash_out(crash_resolve((int)($in['id'] ?? 0), $uid));
  case 'crash_cash':
    $id = (int)($in['id'] ?? 0); $c = crash_resolve($id, $uid);
    if ($c && !$c['done']) { crash_finish($c, floor(crash_m(microtime(true) - $c['started']) * 100) / 100); $c = crash_row($id, $uid); }
    crash_out($c);
  default: out(['error' => 'Unknown action'], 400);
}
