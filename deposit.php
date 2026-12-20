<?php
require __DIR__ . '/db.php';
$u = me(); if (!$u) { header('Location: login.php'); exit; }
$msg = ''; $msgOk = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
  $amt = round((float)($_POST['amount'] ?? 0), 2);
  $utr = trim((string)($_POST['utr'] ?? ''));
  if ($amt < 1 || $amt > 100000) $msg = 'Amount 1 se 100000 ke beech.';
  elseif (strlen($utr) < 6 || strlen($utr) > 60) $msg = 'UTR 6-60 akshar ka.';
  else {
    $chk = $db->prepare('SELECT id, user_id, status FROM deposits WHERE utr=? LIMIT 1');
    $chk->execute([$utr]);
    $used = $chk->fetch();
    if ($used) {
      $msg = 'Yeh UTR pehle use ho chuka hai (status: ' . $used['status'] . '). Naya payment karke naya UTR daalo.';
    } else {
      try {
        $db->prepare('INSERT INTO deposits(user_id,amount,utr,created) VALUES(?,?,?,?)')
           ->execute([$u['id'], $amt, $utr, time()]);
        $msg = 'Request bhej di. Admin verify karke points add karega.'; $msgOk = true;
      } catch (Throwable $e) { $msg = 'Yeh UTR pehle submit kar chuke ho.'; }
    }
  }
}
$qr = setting('bp_qr_url', '');
$upi = setting('bp_upi', '');
$rate = (float)setting('bp_rate', 1);
$configured = bharatpe_configured();
$s = $db->prepare('SELECT * FROM deposits WHERE user_id=? ORDER BY id DESC LIMIT 30'); $s->execute([$u['id']]); $mine = $s->fetchAll();
?><!DOCTYPE html>
<html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Deposit</title>
<style>
:root{--bg:#eef3fb;--p:#fff;--ink:#14213d;--m:#5b6b86;--l:#c9d8ec;--a:#e8590c;--g:#1fa463;--r:#c92a2a;color-scheme:light dark}
@media(prefers-color-scheme:dark){:root{--bg:#101a33;--p:#18264a;--ink:#eef3ff;--m:#9fb0d3;--l:#2c3d69;--a:#ffa94d;--g:#3ddc8e;--r:#ff7b7b}}
body{margin:0;background:var(--bg);color:var(--ink);font-family:system-ui,sans-serif;padding:16px}
.c{max-width:520px;margin:0 auto}
.card{background:var(--p);border:1px solid var(--l);border-radius:12px;padding:14px;margin-bottom:12px}
h1{margin:0 0 10px;font-size:1.3rem}h2{font-size:1rem;margin:14px 0 6px}
a{color:var(--a)}
label{display:block;font-size:.85rem;color:var(--m);margin:8px 0 3px}
input{width:100%;font:inherit;padding:9px;border-radius:8px;border:1px solid var(--l);background:var(--bg);color:var(--ink);box-sizing:border-box}
button{width:100%;margin-top:12px;font:inherit;font-weight:700;padding:12px;border:0;border-radius:10px;background:var(--a);color:#fff;cursor:pointer}
.msg{padding:8px 12px;border-radius:8px;margin:10px 0}.msg.ok{background:#d3f9d8;color:#1a7f37}.msg.err{background:#ffe3e3;color:#c92a2a}
@media(prefers-color-scheme:dark){.msg.ok{background:#0f3a23;color:#3ddc8e}.msg.err{background:#3a1414;color:#ff7b7b}}
table{width:100%;border-collapse:collapse;font-size:.88rem}th,td{padding:6px 4px;border-bottom:1px solid var(--l);text-align:left}th{color:var(--m);font-weight:500}
.pend{color:var(--a)}.app{color:var(--g)}.rej{color:var(--r)}
.qr{text-align:center;padding:10px}.qr img{max-width:260px;border-radius:10px;border:1px solid var(--l)}
.upi{font-family:monospace;background:var(--bg);padding:4px 8px;border-radius:6px;border:1px solid var(--l);display:inline-block}
.note{font-size:.8rem;color:var(--m)}
</style></head><body><div class="c">
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
<h1>Deposit</h1>
<div><a href="play.php">Game</a> &middot; <a href="login.php?out=1">Logout</a></div>
</div>
<?php if (!$configured): ?><div class="card"><p>Admin ne abhi payment configure nahi kiya. Thodi der baad try karo.</p></div>
<?php else: ?>
<div class="card">
<h2>Kaise pay karein</h2>
<p class="note">Rate: <b>₹1 = <?= h($rate) ?> point</b>.</p>
<?php if ($qr): ?><div class="qr"><img src="<?= h($qr) ?>" alt="QR"></div><?php endif; ?>
<?php if ($upi): ?><p>UPI ID: <span class="upi"><?= h($upi) ?></span></p><?php endif; ?>
<?php if (!$qr && !$upi): ?><p class="note">QR ya UPI set nahi hai.</p><?php endif; ?>
</div>
<div class="card">
<h2>Payment ke baad form bharo</h2>
<?php if ($msg): ?><div class="msg <?= $msgOk ? 'ok' : 'err' ?>"><?= h($msg) ?></div><?php endif; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
<label for="a">Amount (₹)</label><input id="a" name="amount" type="number" step="0.01" min="1" required placeholder="100">
<label for="u">UTR / Transaction Reference</label>
<input id="u" name="utr" type="text" required minlength="6" maxlength="60" placeholder="123456789012">
<button>Submit</button>
</form>
<p class="note">Ek UTR sirf ek baar use ho sakta hai. Naya payment = naya UTR.</p>
</div>
<?php endif; ?>
<div class="card">
<h2>Tumhare deposits</h2>
<?php if (empty($mine)): ?><p class="note">Abhi tak koi deposit nahi.</p>
<?php else: ?>
<table><tr><th>Time</th><th>Amount</th><th>UTR</th><th>Status</th></tr>
<?php foreach ($mine as $d): $cls = $d['status'] === 'pending' ? 'pend' : ($d['status'] === 'approved' ? 'app' : 'rej'); ?>
<tr><td><?= date('d M H:i', (int)$d['created']) ?></td><td>₹<?= h($d['amount']) ?></td><td><code><?= h($d['utr']) ?></code></td><td class="<?= $cls ?>"><?= h($d['status']) ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
</div>
</div></body></html>
