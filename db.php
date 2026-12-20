<?php
// ---------- Settings ----------
const INVITE_CODE = '';
const START_POINTS = 1000;
define('DATA_DIR', __DIR__ . '/data');
// ------------------------------
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
if (!is_dir(DATA_DIR)) { mkdir(DATA_DIR, 0750, true); }
@file_put_contents(DATA_DIR . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
$db = new PDO('sqlite:' . DATA_DIR . '/game.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA journal_mode=WAL');
$db->exec('PRAGMA busy_timeout=5000');
$db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, username TEXT UNIQUE NOT NULL, pass TEXT NOT NULL, points REAL NOT NULL DEFAULT 1000, is_admin INT NOT NULL DEFAULT 0, banned INT NOT NULL DEFAULT 0, created INT NOT NULL);
CREATE TABLE IF NOT EXISTS rounds(id INTEGER PRIMARY KEY, mode INT NOT NULL, idx INT NOT NULL, result INT NOT NULL, UNIQUE(mode, idx));
CREATE TABLE IF NOT EXISTS bets(id INTEGER PRIMARY KEY, user_id INT NOT NULL, mode INT NOT NULL, idx INT NOT NULL, type TEXT NOT NULL, val TEXT NOT NULL, amt REAL NOT NULL, payout REAL, created INT NOT NULL);
CREATE TABLE IF NOT EXISTS crash(id INTEGER PRIMARY KEY, user_id INT NOT NULL, amt REAL NOT NULL, auto REAL NOT NULL DEFAULT 0, crash_at REAL NOT NULL, started REAL NOT NULL, cashed_m REAL, payout REAL, done INT NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS log(id INTEGER PRIMARY KEY, admin_id INT, user_id INT, action TEXT, detail TEXT, at INT);
CREATE TABLE IF NOT EXISTS forced_colour(mode INT NOT NULL, idx INT NOT NULL, result INT NOT NULL, PRIMARY KEY(mode, idx));
CREATE TABLE IF NOT EXISTS forced_crash(user_id INT PRIMARY KEY, crash_at REAL NOT NULL);
CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE IF NOT EXISTS deposits(id INTEGER PRIMARY KEY, user_id INT NOT NULL, amount REAL NOT NULL, utr TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'pending', created INT NOT NULL, done_at INT, UNIQUE(user_id, utr));");

function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_ok() { $t = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? ''); return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$t); }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function me() {
  global $db;
  if (empty($_SESSION['uid'])) return null;
  $s = $db->prepare('SELECT * FROM users WHERE id=?'); $s->execute([$_SESSION['uid']]); $u = $s->fetch();
  if (!$u || $u['banned']) { unset($_SESSION['uid']); return null; }
  return $u;
}
function logact($admin, $uid, $a, $d) {
  global $db;
  $db->prepare('INSERT INTO log(admin_id,user_id,action,detail,at) VALUES(?,?,?,?,?)')->execute([$admin, $uid, $a, $d, time()]);
}
function setting($k, $default = null) {
  global $db;
  $s = $db->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$k]);
  $r = $s->fetchColumn();
  return $r === false ? $default : $r;
}
function set_setting($k, $v) {
  global $db;
  $db->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k, (string)$v]);
}

// ---------- Colour game ----------
function colors($n) { return $n === 0 ? ['red', 'violet'] : ($n === 5 ? ['green', 'violet'] : ($n % 2 ? ['green'] : ['red'])); }
function round_result($mode, $idx) {
  global $db;
  $s = $db->prepare('SELECT result FROM rounds WHERE mode=? AND idx=?'); $s->execute([$mode, $idx]);
  $r = $s->fetchColumn();
  if ($r !== false) return (int)$r;
  $s2 = $db->prepare('SELECT result FROM forced_colour WHERE mode=? AND idx=?'); $s2->execute([$mode, $idx]);
  $fr = $s2->fetchColumn();
  if ($fr !== false) {
    $db->prepare('INSERT OR IGNORE INTO rounds(mode,idx,result) VALUES(?,?,?)')->execute([$mode, $idx, (int)$fr]);
    $db->prepare('DELETE FROM forced_colour WHERE mode=? AND idx=?')->execute([$mode, $idx]);
    return (int)$fr;
  }
  $db->prepare('INSERT OR IGNORE INTO rounds(mode,idx,result) VALUES(?,?,?)')->execute([$mode, $idx, random_int(0, 9)]);
  $s = $db->prepare('SELECT result FROM rounds WHERE mode=? AND idx=?'); $s->execute([$mode, $idx]);
  return (int)$s->fetchColumn();
}
function settle_colour() {
  global $db; $now = time();
  $rs = $db->query('SELECT DISTINCT mode,idx FROM bets WHERE payout IS NULL')->fetchAll();
  foreach ($rs as $r) {
    if (($r['idx'] + 1) * $r['mode'] > $now) continue;
    $n = round_result($r['mode'], $r['idx']); $c = colors($n);
    try {
      $db->exec('BEGIN IMMEDIATE');
      $s = $db->prepare('SELECT * FROM bets WHERE mode=? AND idx=? AND payout IS NULL'); $s->execute([$r['mode'], $r['idx']]);
      foreach ($s->fetchAll() as $b) {
        $p = 0;
        if ($b['type'] === 'n') { if ((int)$b['val'] === $n) $p = $b['amt'] * 9; }
        elseif (in_array($b['val'], $c, true)) { $p = $b['amt'] * ($b['val'] === 'violet' ? 4.5 : (($n === 0 || $n === 5) ? 1.5 : 2)); }
        $db->prepare('UPDATE bets SET payout=? WHERE id=?')->execute([$p, $b['id']]);
        if ($p > 0) $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$p, $b['user_id']]);
      }
      $db->exec('COMMIT');
    } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} }
  }
}

// ---------- Crash game ----------
function crash_m($t) { return exp(0.12 * $t); }
function crash_row($id, $uid) { global $db; $s = $db->prepare('SELECT * FROM crash WHERE id=? AND user_id=?'); $s->execute([$id, $uid]); return $s->fetch(); }
function crash_finish($c, $m) {
  global $db;
  $p = $m > 0 ? floor($c['amt'] * $m * 100) / 100 : 0;
  try {
    $db->exec('BEGIN IMMEDIATE');
    $u = $db->prepare('UPDATE crash SET done=1, cashed_m=?, payout=? WHERE id=? AND done=0');
    $u->execute([$m > 0 ? $m : null, $p, $c['id']]);
    if ($u->rowCount() && $p > 0) $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$p, $c['user_id']]);
    $db->exec('COMMIT');
  } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} }
}
function crash_resolve($id, $uid) {
  $c = crash_row($id, $uid); if (!$c) return null;
  if (!$c['done']) {
    $m = crash_m(microtime(true) - $c['started']);
    if ($c['auto'] >= 1.01 && $c['auto'] < $c['crash_at'] && $m >= $c['auto']) crash_finish($c, floor($c['auto'] * 100) / 100);
    elseif ($m >= $c['crash_at']) crash_finish($c, 0);
    $c = crash_row($id, $uid);
  }
  return $c;
}

// ---------- BharatPe payment ----------
function bharatpe_configured() {
  return (bool)(setting('bp_merchant_id') && setting('bp_token'));
}
function bharatpe_fetch_txns() {
  $mid = setting('bp_merchant_id'); $tok = setting('bp_token');
  if (!$mid || !$tok) return ['error' => 'BharatPe configure nahi hai.'];
  if (!function_exists('curl_init')) return ['error' => 'PHP curl extension enable nahi hai.'];
  $endpoint = setting('bp_endpoint', 'https://payments-tesseract.bharatpe.in/api/v1/merchant/transactions');
  $url = $endpoint . '?module=PAYMENT_QR&merchantId=' . urlencode($mid);
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['token: ' . $tok],
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true,
  ]);
  $res = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($res === false) return ['error' => 'Network: ' . $err];
  if ($code !== 200) return ['error' => 'HTTP ' . $code, 'raw' => substr($res, 0, 500)];
  $j = json_decode($res, true);
  if (!is_array($j)) return ['error' => 'Galat JSON aaya', 'raw' => substr($res, 0, 500)];
  return ['data' => $j];
}
function bharatpe_parse_txns($data) {
  if (!is_array($data)) return [];
  $pool = [];
  $walk = function($arr) use (&$pool, &$walk) {
    if (!is_array($arr)) return;
    if (isset($arr['utr']) || isset($arr['UTR']) || (isset($arr['amount']) && isset($arr['status']))) { $pool[] = $arr; return; }
    foreach ($arr as $v) if (is_array($v)) $walk($v);
  };
  $walk($data);
  $out = [];
  foreach ($pool as $tx) {
    $out[] = [
      'utr'    => (string)($tx['utr'] ?? $tx['UTR'] ?? $tx['transactionId'] ?? $tx['txnId'] ?? ''),
      'amount' => (float)($tx['amount'] ?? $tx['amt'] ?? 0),
      'status' => (string)($tx['status'] ?? $tx['txnStatus'] ?? $tx['state'] ?? ''),
      'time'   => (string)($tx['txnDate'] ?? $tx['date'] ?? $tx['transactionDate'] ?? $tx['createdAt'] ?? ''),
    ];
  }
  return $out;
}
