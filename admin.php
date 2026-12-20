<?php
require __DIR__ . '/db.php'; settle_colour();
$me = me(); if (!$me || !$me['is_admin']) { http_response_code(403); exit('Sirf admin ke liye. <a href="login.php">Login</a>'); }
$flash = '';
$bpTxns = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok()) { $flash = 'Page expire ho gaya.'; }
  else {
    $act = $_POST['act'] ?? '';
    // ===== FORCE / EDIT =====
    if ($act === 'force_colour') {
      $m = (int)($_POST['m'] ?? 0); $ix = (int)($_POST['ix'] ?? -1); $rv = (int)($_POST['rv'] ?? -1);
      if (!in_array($m, [30, 60, 180], true)) $flash = 'Galat mode.';
      elseif ($ix < 0) $flash = 'Galat round number.';
      elseif ($rv < 0 || $rv > 9) $flash = 'Result 0 se 9 ke beech.';
      else {
        $chk = $db->prepare('SELECT result FROM rounds WHERE mode=? AND idx=?'); $chk->execute([$m, $ix]);
        if ($chk->fetchColumn() !== false) $flash = 'Yeh round pehle se settle.';
        else {
          $db->prepare('INSERT OR REPLACE INTO forced_colour(mode,idx,result) VALUES(?,?,?)')->execute([$m, $ix, $rv]);
          logact($me['id'], null, 'force_colour', "{$m}s #{$ix} => {$rv}");
          $flash = "Force set: {$m}s #{$ix} => {$rv}.";
        }
      }
    }
    elseif ($act === 'force_bet_win' || $act === 'force_bet_lose') {
      $bid = (int)($_POST['bid'] ?? 0);
      $chk = $db->prepare('SELECT b.*, u.username FROM bets b JOIN users u ON u.id=b.user_id WHERE b.id=?');
      $chk->execute([$bid]); $b = $chk->fetch();
      if (!$b) $flash = 'Bet nahi mili.';
      elseif ($b['payout'] !== null) $flash = 'Yeh bet settle ho chuki hai.';
      else {
        $winning = $b['type'] === 'n' ? [(int)$b['val']] : ($b['val'] === 'green' ? [1,3,5,7,9] : ($b['val'] === 'red' ? [0,2,4,6,8] : ($b['val'] === 'violet' ? [0,5] : [])));
        $losing = array_values(array_diff(range(0, 9), $winning));
        $pool = $act === 'force_bet_win' ? $winning : $losing;
        if (empty($pool)) $flash = 'Is bet ke liye aisa result nahi ban sakta.';
        else {
          $chkr = $db->prepare('SELECT result FROM rounds WHERE mode=? AND idx=?'); $chkr->execute([$b['mode'], $b['idx']]);
          if ($chkr->fetchColumn() !== false) $flash = 'Yeh round pehle se settle.';
          else {
            $pick = $pool[array_rand($pool)];
            $db->prepare('INSERT OR REPLACE INTO forced_colour(mode,idx,result) VALUES(?,?,?)')->execute([$b['mode'], $b['idx'], $pick]);
            logact($me['id'], $b['user_id'], $act, "bet #{$bid} => result {$pick}");
            $flash = "Bet #{$bid} ({$b['username']}) => " . ($act === 'force_bet_win' ? 'JEET' : 'HAAR') . ": {$b['mode']}s #{$b['idx']} => {$pick}.";
          }
        }
      }
    }
    elseif ($act === 'force_crash') {
      $tu = (int)($_POST['tu'] ?? 0); $ca = (float)($_POST['v'] ?? 0);
      if ($ca < 1.0) $ca = 1.0; if ($ca > 500) $ca = 500;
      $chk = $db->prepare('SELECT username FROM users WHERE id=?'); $chk->execute([$tu]);
      $tn = $chk->fetchColumn();
      if ($tn === false) $flash = 'User nahi mila.';
      else {
        $db->prepare('INSERT OR REPLACE INTO forced_crash(user_id,crash_at) VALUES(?,?)')->execute([$tu, $ca]);
        logact($me['id'], $tu, 'force_crash', "{$ca}x");
        $flash = "{$tn} ka agla crash point {$ca}x.";
      }
    }
    elseif ($act === 'set_crash_at') {
      $cid = (int)($_POST['cid'] ?? 0); $ca = (float)($_POST['v'] ?? 0);
      if ($ca < 1.0) $ca = 1.0; if ($ca > 500) $ca = 500;
      $chk = $db->prepare('SELECT * FROM crash WHERE id=?'); $chk->execute([$cid]); $cr = $chk->fetch();
      if (!$cr) $flash = 'Crash nahi mila.';
      elseif ($cr['done']) $flash = 'Yeh crash khatam. Payout edit karo.';
      else {
        $db->prepare('UPDATE crash SET crash_at=? WHERE id=?')->execute([$ca, $cid]);
        logact($me['id'], $cr['user_id'], 'set_crash_at', "#{$cid} => {$ca}x");
        $flash = "Crash #{$cid} ka point {$ca}x.";
      }
    }
    elseif ($act === 'edit_bet_payout') {
      $bid = (int)($_POST['bid'] ?? 0); $np = max(0, (float)($_POST['v'] ?? 0));
      $chk = $db->prepare('SELECT * FROM bets WHERE id=?'); $chk->execute([$bid]); $b = $chk->fetch();
      if (!$b) $flash = 'Bet nahi mili.';
      else {
        $oldVal = $b['payout'] === null ? 0 : (float)$b['payout'];
        $diff = $np - $oldVal;
        try {
          $db->exec('BEGIN IMMEDIATE');
          $db->prepare('UPDATE bets SET payout=? WHERE id=?')->execute([$np, $bid]);
          if ($diff != 0) $db->prepare('UPDATE users SET points=MAX(0,points+?) WHERE id=?')->execute([$diff, $b['user_id']]);
          $db->exec('COMMIT');
        } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} $flash = 'Fail.'; }
        if (!$flash) {
          logact($me['id'], $b['user_id'], 'edit_bet_payout', "#{$bid} {$oldVal} => {$np}");
          $flash = "Bet #{$bid} payout {$np}.";
        }
      }
    }
    elseif ($act === 'edit_crash_payout') {
      $cid = (int)($_POST['cid'] ?? 0); $np = max(0, (float)($_POST['v'] ?? 0));
      $chk = $db->prepare('SELECT * FROM crash WHERE id=?'); $chk->execute([$cid]); $c = $chk->fetch();
      if (!$c) $flash = 'Crash nahi mila.';
      elseif (!$c['done']) $flash = 'Pehle crash khatam ho.';
      else {
        $oldVal = (float)($c['payout'] ?? 0);
        $diff = $np - $oldVal;
        try {
          $db->exec('BEGIN IMMEDIATE');
          $db->prepare('UPDATE crash SET payout=? WHERE id=?')->execute([$np, $cid]);
          if ($diff != 0) $db->prepare('UPDATE users SET points=MAX(0,points+?) WHERE id=?')->execute([$diff, $c['user_id']]);
          $db->exec('COMMIT');
        } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} $flash = 'Fail.'; }
        if (!$flash) {
          logact($me['id'], $c['user_id'], 'edit_crash_payout', "#{$cid} {$oldVal} => {$np}");
          $flash = "Crash #{$cid} payout {$np}.";
        }
      }
    }
    // ===== BHARATPE =====
    elseif ($act === 'save_bp_settings') {
      set_setting('bp_merchant_id', trim($_POST['mid'] ?? ''));
      set_setting('bp_token', trim($_POST['tok'] ?? ''));
      set_setting('bp_rate', (string)max(0.01, (float)($_POST['rate'] ?? 1)));
      set_setting('bp_qr_url', trim($_POST['qr'] ?? ''));
      set_setting('bp_upi', trim($_POST['upi'] ?? ''));
      set_setting('bp_endpoint', trim($_POST['ep'] ?? 'https://payments-tesseract.bharatpe.in/api/v1/merchant/transactions'));
      logact($me['id'], null, 'save_bp_settings', 'updated');
      $flash = 'BharatPe settings save.';
    }
    elseif ($act === 'test_bp') {
      $r = bharatpe_fetch_txns();
      if (isset($r['error'])) $flash = 'BharatPe error: ' . $r['error'];
      else { $bpTxns = bharatpe_parse_txns($r['data']); $flash = count($bpTxns) . ' transactions mile.'; }
    }
    // ===== DEPOSIT: AUTO-VERIFY APPROVE =====
    elseif ($act === 'approve_deposit') {
      $did = (int)($_POST['did'] ?? 0);
      $chk = $db->prepare('SELECT * FROM deposits WHERE id=?'); $chk->execute([$did]); $dep = $chk->fetch();
      if (!$dep) $flash = 'Deposit nahi mila.';
      elseif ($dep['status'] !== 'pending') $flash = 'Yeh deposit pehle se ' . $dep['status'] . '.';
      else {
        $r = bharatpe_fetch_txns();
        if (isset($r['error'])) { $flash = 'BharatPe verify fail: ' . $r['error'] . ' — "Force approve" use karo ya baad mein try karo.'; }
        else {
          $txns = bharatpe_parse_txns($r['data']);
          $matched = null;
          foreach ($txns as $tx) if (strcasecmp($tx['utr'], $dep['utr']) === 0) { $matched = $tx; break; }
          if (!$matched) $flash = "BharatPe mein UTR {$dep['utr']} nahi mila. Manually confirm karo, ya reject.";
          elseif (stripos($matched['status'], 'SUCCESS') === false && stripos($matched['status'], 'COMPLETED') === false) $flash = "BharatPe status '{$matched['status']}' hai (SUCCESS nahi). Approve nahi.";
          elseif (abs($matched['amount'] - $dep['amount']) > 0.01) $flash = "Amount mismatch! User ₹{$dep['amount']}, BharatPe ₹{$matched['amount']}.";
          else {
            $rate = (float)setting('bp_rate', 1); $pts = round($dep['amount'] * $rate, 2);
            try {
              $db->exec('BEGIN IMMEDIATE');
              $u2 = $db->prepare('UPDATE deposits SET status=?, done_at=? WHERE id=? AND status=?');
              $u2->execute(['approved', time(), $did, 'pending']);
              if ($u2->rowCount()) $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$pts, $dep['user_id']]);
              $db->exec('COMMIT');
              logact($me['id'], $dep['user_id'], 'approve_deposit', "dep #$did ₹{$dep['amount']} -> {$pts}pts (verified)");
              $flash = "BharatPe verified. {$pts} points add.";
            } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} $flash = 'Fail.'; }
          }
        }
      }
    }
    // ===== DEPOSIT: FORCE APPROVE (BharatPe down ho / manual confirm) =====
    elseif ($act === 'force_approve_deposit') {
      $did = (int)($_POST['did'] ?? 0);
      $chk = $db->prepare('SELECT * FROM deposits WHERE id=?'); $chk->execute([$did]); $dep = $chk->fetch();
      if (!$dep) $flash = 'Deposit nahi mila.';
      elseif ($dep['status'] !== 'pending') $flash = 'Yeh deposit pehle se ' . $dep['status'] . '.';
      else {
        $rate = (float)setting('bp_rate', 1); $pts = round($dep['amount'] * $rate, 2);
        try {
          $db->exec('BEGIN IMMEDIATE');
          $u2 = $db->prepare('UPDATE deposits SET status=?, done_at=? WHERE id=? AND status=?');
          $u2->execute(['approved', time(), $did, 'pending']);
          if ($u2->rowCount()) $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$pts, $dep['user_id']]);
          $db->exec('COMMIT');
          logact($me['id'], $dep['user_id'], 'force_approve_deposit', "dep #$did ₹{$dep['amount']} -> {$pts}pts (manual)");
          $flash = "Force approve. {$pts} points add (BharatPe verify nahi kiya — zimmedari tumhari).";
        } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} $flash = 'Fail.'; }
      }
    }
    elseif ($act === 'reject_deposit') {
      $did = (int)($_POST['did'] ?? 0);
      $u2 = $db->prepare('UPDATE deposits SET status=?, done_at=? WHERE id=? AND status=?');
      $u2->execute(['rejected', time(), $did, 'pending']);
      logact($me['id'], null, 'reject_deposit', "dep #$did");
      $flash = 'Reject.';
    }
    // ===== USER ACTIONS =====
    else {
      $uid = (int)($_POST['uid'] ?? 0);
      $s = $db->prepare('SELECT * FROM users WHERE id=?'); $s->execute([$uid]); $t = $s->fetch();
      if (!$t) $flash = 'User nahi mila.';
      elseif ($act === 'set_points') { $v = round((float)$_POST['v'], 2); $db->prepare('UPDATE users SET points=? WHERE id=?')->execute([max(0, $v), $uid]); logact($me['id'], $uid, 'set_points', $t['points'] . ' -> ' . max(0, $v)); $flash = 'Points set.'; }
      elseif ($act === 'add_points') { $v = round((float)$_POST['v'], 2); $db->prepare('UPDATE users SET points=MAX(0,points+?) WHERE id=?')->execute([$v, $uid]); logact($me['id'], $uid, 'add_points', (string)$v); $flash = 'Points badle.'; }
      elseif ($act === 'reset_pw') { $p = (string)$_POST['v']; if (strlen($p) < 6) $flash = 'Password kam se kam 6.'; else { $db->prepare('UPDATE users SET pass=? WHERE id=?')->execute([password_hash($p, PASSWORD_DEFAULT), $uid]); logact($me['id'], $uid, 'reset_pw', ''); $flash = 'Password badla.'; } }
      elseif ($uid === (int)$me['id']) $flash = 'Apne aap par nahi.';
      elseif ($act === 'ban' || $act === 'unban') { $db->prepare('UPDATE users SET banned=? WHERE id=?')->execute([$act === 'ban' ? 1 : 0, $uid]); logact($me['id'], $uid, $act, ''); $flash = $act === 'ban' ? 'Ban.' : 'Unban.'; }
      elseif ($act === 'toggle_admin') { $db->prepare('UPDATE users SET is_admin=1-is_admin WHERE id=?')->execute([$uid]); logact($me['id'], $uid, 'toggle_admin', ''); $flash = 'Admin role badla.'; }
    }
  }
}
$users = $db->query('SELECT u.*, (SELECT COALESCE(SUM(payout-amt),0) FROM bets WHERE user_id=u.id AND payout IS NOT NULL) + (SELECT COALESCE(SUM(payout-amt),0) FROM crash WHERE user_id=u.id AND done=1) AS net FROM users u ORDER BY id')->fetchAll();
$bets = $db->query('SELECT b.*, u.username FROM bets b JOIN users u ON u.id=b.user_id ORDER BY b.id DESC LIMIT 100')->fetchAll();
$crash = $db->query('SELECT c.*, u.username FROM crash c JOIN users u ON u.id=c.user_id ORDER BY c.id DESC LIMIT 100')->fetchAll();
$rounds = $db->query('SELECT * FROM rounds ORDER BY id DESC LIMIT 60')->fetchAll();
$log = $db->query('SELECT l.*, a.username an, t.username tn FROM log l LEFT JOIN users a ON a.id=l.admin_id LEFT JOIN users t ON t.id=l.user_id ORDER BY l.id DESC LIMIT 50')->fetchAll();
$tot = $db->query('SELECT COUNT(*) n, COALESCE(SUM(points),0) p FROM users')->fetch();
$pendingBets = $db->query('SELECT b.*, u.username FROM bets b JOIN users u ON u.id=b.user_id WHERE b.payout IS NULL ORDER BY b.mode, b.idx, b.id')->fetchAll();
$fcol = $db->query('SELECT * FROM forced_colour ORDER BY mode, idx')->fetchAll();
$fcr = $db->query('SELECT fc.*, u.username FROM forced_crash fc LEFT JOIN users u ON u.id=fc.user_id')->fetchAll();
$allDeps = $db->query('SELECT d.*, u.username FROM deposits d JOIN users u ON u.id=d.user_id ORDER BY d.id DESC LIMIT 100')->fetchAll();
$pendDeps = array_values(array_filter($allDeps, fn($x) => $x['status'] === 'pending'));
$nowM = microtime(true); $cur = [];
foreach ([30, 60, 180] as $mm) { $ci = (int)floor($nowM / $mm); $cur[$mm] = ['idx' => $ci, 'rem' => max(0, round(($ci + 1) * $mm - $nowM))]; }
function d($t) { return date('d M H:i:s', (int)$t); }
?><!DOCTYPE html>
<html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Admin</title>
<style>
:root{--bg:#f3f5fa;--p:#fff;--ink:#14213d;--m:#5b6b86;--l:#d3dcec;--a:#e8590c;--g:#1fa463;--r:#c92a2a;color-scheme:light dark}
@media(prefers-color-scheme:dark){:root{--bg:#101a33;--p:#18264a;--ink:#eef3ff;--m:#9fb0d3;--l:#2c3d69;--a:#ffa94d;--g:#3ddc8e;--r:#ff7b7b}}
body{margin:0;background:var(--bg);color:var(--ink);font-family:system-ui,sans-serif;padding:16px}
h1,h2{margin:0 0 10px}h2{font-size:1.1rem;margin-top:22px}.top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}a{color:var(--a)}
.w{overflow-x:auto;background:var(--p);border:1px solid var(--l);border-radius:12px}table{border-collapse:collapse;width:100%;font-size:.85rem;min-width:640px}
th,td{padding:7px 8px;border-bottom:1px solid var(--l);text-align:left;vertical-align:middle}th{color:var(--m);font-weight:500}
form{display:inline-flex;gap:4px;margin:2px 4px 2px 0}input,select{font:inherit;font-size:.82rem;width:84px;padding:4px 6px;border:1px solid var(--l);border-radius:6px;background:var(--bg);color:var(--ink)}
button{font:inherit;font-size:.82rem;padding:4px 9px;border:1px solid var(--l);border-radius:6px;background:var(--bg);color:var(--ink);cursor:pointer}button.d{border-color:var(--r);color:var(--r)}
.f{background:var(--p);border:1px solid var(--a);padding:8px 12px;border-radius:8px;margin:10px 0}.n{color:var(--m);font-size:.8rem}.neg{color:var(--r)}.pos{color:var(--g)}
.gw{background:var(--g);color:#fff;border-color:var(--g)}.lw{background:var(--r);color:#fff;border-color:var(--r)}
.box{padding:12px;background:var(--p);border:1px solid var(--l);border-radius:12px;margin-bottom:12px}
.box h3{margin:14px 0 6px;font-size:.95rem}.box h3:first-child{margin-top:0}
.warn{font-size:.8rem;color:var(--r);font-weight:600}
.chip{display:inline-block;padding:2px 9px;margin:0 4px 4px 0;border:1px solid var(--l);border-radius:99px;font-size:.82rem;font-weight:700}
</style></head><body>
<div class="top"><h1>Admin panel</h1><div><a href="play.php">Game</a> &middot; <a href="login.php?out=1">Logout</a></div></div>
<p class="n"><?= (int)$tot['n'] ?> users &middot; kul points: <?= h(round($tot['p'], 2)) ?>.</p>
<?php if ($flash): ?><div class="f"><?= h($flash) ?></div><?php endif; ?>

<!-- FORCE CONTROLS -->
<div class="box">
<div class="warn">&#9888; Force powers game fairness todti hain.</div>
<h3>Current round status</h3>
<p class="n"><?php foreach ($cur as $mm => $v): ?><b><?= $mm ?>s</b> #<?= $v['idx'] ?> (<?= $v['rem'] ?>s) &nbsp;<?php endforeach; ?></p>
<h3>Colour game result force</h3>
<form method="post" id="fcf">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="force_colour">
<select name="m"><option value="30">30s</option><option value="60">60s</option><option value="180">180s</option></select>
idx: <input name="ix" type="number" min="0" required> Result (0-9): <input name="rv" type="number" min="0" max="9" required>
<button>Force</button>
</form>
<h3>Crash point force (agla crash)</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="force_crash">
User: <select name="tu"><?php foreach ($users as $x): ?><option value="<?= (int)$x['id'] ?>"><?= h($x['username']) ?> (ID <?= (int)$x['id'] ?>)</option><?php endforeach; ?></select>
Point: <input name="v" type="number" step="0.01" min="1" max="500" required placeholder="1.00-500">
<button>Force</button>
</form>
<p class="n">1.00 = turant crash (haar). Bada = jeetne ka mauka.</p>
<?php if (!empty($fcol) || !empty($fcr)): ?>
<h3>Pending forces</h3>
<?php if (!empty($fcol)): ?><p class="n"><b>Colour:</b>
<?php foreach ($fcol as $f): ?><span class="chip"><?= (int)$f['mode'] ?>s #<?= (int)$f['idx'] ?> => <?= (int)$f['result'] ?></span><?php endforeach; ?>
</p><?php endif; ?>
<?php if (!empty($fcr)): ?><p class="n"><b>Crash (next round):</b>
<?php foreach ($fcr as $f): ?><span class="chip"><?= h($f['username'] ?? 'User#' . $f['user_id']) ?> => <?= h($f['crash_at']) ?>x</span><?php endforeach; ?>
</p><?php endif; ?>
<?php endif; ?>
</div>

<!-- BHARATPE -->
<h2>BharatPe Payments</h2>
<div class="box">
<h3>Settings</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="save_bp_settings">
Merchant ID: <input name="mid" value="<?= h(setting('bp_merchant_id', '')) ?>" style="width:140px" required>
Token: <input name="tok" value="<?= h(setting('bp_token', '')) ?>" style="width:260px" required>
Points/₹: <input name="rate" type="number" step="0.01" min="0.01" value="<?= h(setting('bp_rate', '1')) ?>">
QR URL: <input name="qr" value="<?= h(setting('bp_qr_url', '')) ?>" style="width:220px">
UPI ID: <input name="upi" value="<?= h(setting('bp_upi', '')) ?>" placeholder="name@bank">
Endpoint: <input name="ep" value="<?= h(setting('bp_endpoint', 'https://payments-tesseract.bharatpe.in/api/v1/merchant/transactions')) ?>" style="width:340px">
<button>Save</button>
</form>
<p class="n">Token sensitive hai.</p>
<?php if (bharatpe_configured()): ?>
<form method="post" style="margin-top:8px">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="test_bp">
<button>Test BharatPe connection</button>
</form>
<?php else: ?><p class="n">Abhi configure nahi hai.</p><?php endif; ?>
</div>

<?php if ($bpTxns !== null): ?>
<h3>BharatPe transactions (latest)</h3>
<div class="w"><table>
<tr><th>UTR</th><th>Amount</th><th>Status</th><th>Time</th></tr>
<?php if (empty($bpTxns)): ?><tr><td colspan="4">Koi transaction nahi mila.</td></tr>
<?php else: foreach ($bpTxns as $tx): ?>
<tr><td><code><?= h($tx['utr']) ?></code></td><td>₹<?= h($tx['amount']) ?></td><td><?= h($tx['status']) ?></td><td><?= h($tx['time']) ?></td></tr>
<?php endforeach; endif; ?>
</table></div>
<?php endif; ?>

<h3>Pending deposits (<?= count($pendDeps) ?>)</h3>
<?php if (empty($pendDeps)): ?><p class="n">Koi pending deposit nahi.</p>
<?php else: ?>
<div class="w"><table>
<tr><th>ID</th><th>Time</th><th>User</th><th>Amount</th><th>UTR</th><th>Action</th></tr>
<?php foreach ($pendDeps as $d): ?>
<tr>
<td><?= (int)$d['id'] ?></td><td><?= date('d M H:i', (int)$d['created']) ?></td><td><?= h($d['username']) ?></td>
<td>₹<?= h($d['amount']) ?></td><td><code><?= h($d['utr']) ?></code></td>
<td>
<form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="approve_deposit"><input type="hidden" name="did" value="<?= (int)$d['id'] ?>"><button class="gw">Approve (verify)</button></form>
<form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="force_approve_deposit"><input type="hidden" name="did" value="<?= (int)$d['id'] ?>"><button title="BharatPe verify nahi karega">Force Approve</button></form>
<form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="reject_deposit"><input type="hidden" name="did" value="<?= (int)$d['id'] ?>"><button class="lw">Reject</button></form>
</td>
</tr>
<?php endforeach; ?>
</table></div>
<p class="n">Approve = BharatPe se live verify hoga (UTR + amount + SUCCESS). Force Approve = bina verify.</p>
<?php endif; ?>

<h3>Recent deposits (last 100)</h3>
<div class="w"><table>
<tr><th>ID</th><th>Time</th><th>User</th><th>Amount</th><th>UTR</th><th>Status</th><th>Done</th></tr>
<?php foreach ($allDeps as $d): ?>
<tr><td><?= (int)$d['id'] ?></td><td><?= date('d M H:i', (int)$d['created']) ?></td><td><?= h($d['username']) ?></td><td>₹<?= h($d['amount']) ?></td><td><code><?= h($d['utr']) ?></code></td><td><?= h($d['status']) ?></td><td><?= $d['done_at'] ? date('d M H:i', (int)$d['done_at']) : '-' ?></td></tr>
<?php endforeach; ?>
</table></div>

<!-- USERS -->
<h2>Users</h2><div class="w"><table><tr><th>ID</th><th>Username</th><th>Points</th><th>Net</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($users as $x): $f = '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="uid" value="' . (int)$x['id'] . '">'; ?>
<tr><td><?= (int)$x['id'] ?></td><td><?= h($x['username']) ?><?= $x['is_admin'] ? ' (admin)' : '' ?></td><td><?= h(round($x['points'], 2)) ?></td>
<td class="<?= $x['net'] < 0 ? 'neg' : 'pos' ?>"><?= h(round($x['net'], 2)) ?></td><td><?= $x['banned'] ? 'Banned' : 'Active' ?></td><td>
<form method="post"><?= $f ?><input type="hidden" name="act" value="set_points"><input name="v" type="number" step="0.01" placeholder="set" required><button>Set</button></form>
<form method="post"><?= $f ?><input type="hidden" name="act" value="add_points"><input name="v" type="number" step="0.01" placeholder="+/-" required><button>Add</button></form>
<form method="post"><?= $f ?><input type="hidden" name="act" value="reset_pw"><input name="v" type="text" placeholder="naya pw" required><button>Reset pw</button></form>
<?php if ((int)$x['id'] !== (int)$me['id']): ?>
<form method="post"><?= $f ?><input type="hidden" name="act" value="<?= $x['banned'] ? 'unban' : 'ban' ?>"><button class="<?= $x['banned'] ? '' : 'd' ?>"><?= $x['banned'] ? 'Unban' : 'Ban' ?></button></form>
<form method="post"><?= $f ?><input type="hidden" name="act" value="toggle_admin"><button><?= $x['is_admin'] ? 'Admin hatao' : 'Admin banao' ?></button></form>
<?php endif; ?></td></tr>
<?php endforeach; ?></table></div>

<!-- PENDING BETS -->
<h2>Pending bets (live)</h2>
<?php if (empty($pendingBets)): ?><p class="n">Koi pending bet nahi.</p>
<?php else: ?>
<div class="w"><table>
<tr><th>Round</th><th>User</th><th>Bet</th><th>Amt</th><th>Win</th><th>Lose</th><th>Edit Payout</th></tr>
<?php foreach ($pendingBets as $b): ?>
<tr>
<td><?= (int)$b['mode'] ?>s #<?= (int)$b['idx'] ?></td>
<td><?= h($b['username']) ?></td>
<td><?= $b['type'] === 'n' ? 'Number ' : '' ?><?= h($b['val']) ?></td>
<td><?= h($b['amt']) ?></td>
<td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="force_bet_win"><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>"><button class="gw">Win</button></form></td>
<td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="force_bet_lose"><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>"><button class="lw">Lose</button></form></td>
<td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="edit_bet_payout"><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>"><input name="v" type="number" step="0.01" min="0" placeholder="payout" required><button>Set</button></form></td>
</tr>
<?php endforeach; ?>
</table></div>
<?php endif; ?>

<!-- HISTORY -->
<h2>Rang Khel: pichli 100 bets</h2><div class="w"><table><tr><th>Time</th><th>User</th><th>Round</th><th>Bet</th><th>Amount</th><th>Payout</th></tr>
<?php foreach ($bets as $b): ?><tr><td><?= d($b['created']) ?></td><td><?= h($b['username']) ?></td><td><?= (int)$b['mode'] ?>s #<?= (int)$b['idx'] ?></td><td><?= $b['type'] === 'n' ? 'Number ' : '' ?><?= h($b['val']) ?></td><td><?= h($b['amt']) ?></td><td><?= $b['payout'] === null ? 'pending' : h(round($b['payout'], 2)) ?></td></tr><?php endforeach; ?></table></div>

<h2>Rang Khel: round results</h2><div class="w"><table><tr><th>Round</th><th>Time</th><th>Number</th></tr>
<?php foreach ($rounds as $r): ?><tr><td><?= (int)$r['mode'] ?>s #<?= (int)$r['idx'] ?></td><td><?= d($r['idx'] * $r['mode']) ?></td><td><?= (int)$r['result'] ?></td></tr><?php endforeach; ?></table></div>

<h2>Udaan (Crash): pichle 100 rounds</h2><div class="w"><table>
<tr><th>User</th><th>Bet</th><th>Auto</th><th>Crash point</th><th>Cash out</th><th>Payout</th><th>Status</th><th>Edit</th></tr>
<?php foreach ($crash as $c): ?>
<tr>
<td><?= h($c['username']) ?></td><td><?= h($c['amt']) ?></td><td><?= $c['auto'] > 0 ? h($c['auto']) : '-' ?></td>
<td><?= h($c['crash_at']) ?>x</td><td><?= $c['cashed_m'] !== null ? h(round($c['cashed_m'], 2)) . 'x' : '-' ?></td>
<td><?= h($c['payout'] ?? '-') ?></td><td><?= $c['done'] ? 'Khatam' : 'Chal raha' ?></td>
<td>
<?php if (!$c['done']): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="set_crash_at"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input name="v" type="number" step="0.01" min="1" max="500" placeholder="crash_at" required><button>Set point</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="set_crash_at"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="v" value="1.00"><button class="lw">Instant crash</button></form>
<?php else: ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="act" value="edit_crash_payout"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input name="v" type="number" step="0.01" min="0" placeholder="payout" required><button>Set payout</button></form>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?></table></div>

<h2>Admin ka record</h2><div class="w"><table><tr><th>Time</th><th>Admin</th><th>User</th><th>Action</th><th>Detail</th></tr>
<?php foreach ($log as $l): ?><tr><td><?= d($l['at']) ?></td><td><?= h($l['an']) ?></td><td><?= h($l['tn']) ?></td><td><?= h($l['action']) ?></td><td><?= h($l['detail']) ?></td></tr><?php endforeach; ?></table></div>

<script>
(function(){
  var cur = <?= json_encode($cur) ?>;
  var f = document.getElementById('fcf');
  if (!f) return;
  function upd() { var m = f.m.value; if (cur[m]) f.ix.value = cur[m].idx; }
  f.m.addEventListener('change', upd); upd();
})();
</script>
</body></html>
