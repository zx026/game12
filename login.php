<?php
require __DIR__ . '/db.php';
if (isset($_GET['out'])) { session_destroy(); header('Location: login.php'); exit; }
$err = ''; $tab = ($_GET['t'] ?? '') === 'new' ? 'new' : 'in';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $un = trim($_POST['username'] ?? ''); $pw = (string)($_POST['password'] ?? '');
  if (!csrf_ok()) $err = 'Page expire ho gaya, dobara try karo.';
  elseif (($_POST['do'] ?? '') === 'new') {
    $tab = 'new';
    if (INVITE_CODE !== '' && !hash_equals(INVITE_CODE, (string)($_POST['invite'] ?? ''))) $err = 'Invite code galat hai.';
    elseif (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $un)) $err = 'Username 3-20 akshar ka ho.';
    elseif (strlen($pw) < 6) $err = 'Password kam se kam 6 akshar.';
    else {
      $first = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
      try {
        $db->prepare('INSERT INTO users(username,pass,points,is_admin,created) VALUES(?,?,?,?,?)')->execute([$un, password_hash($pw, PASSWORD_DEFAULT), START_POINTS, $first ? 1 : 0, time()]);
        session_regenerate_id(true); $_SESSION['uid'] = (int)$db->lastInsertId(); header('Location: play.php'); exit;
      } catch (Throwable $e) { $err = 'Yeh username pehle se hai.'; }
    }
  } else {
    $s = $db->prepare('SELECT * FROM users WHERE username=? COLLATE NOCASE'); $s->execute([$un]); $u = $s->fetch();
    if ($u && password_verify($pw, $u['pass']) && !$u['banned']) { session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; header('Location: play.php'); exit; }
    sleep(1); $err = ($u && $u['banned']) ? 'Account band hai.' : 'Username ya password galat.';
  }
}
?><!DOCTYPE html>
<html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login</title>
<style>
:root{--bg:#eef3fb;--p:#fff;--ink:#14213d;--m:#5b6b86;--l:#c9d8ec;--a:#e8590c;color-scheme:light dark}
@media(prefers-color-scheme:dark){:root{--bg:#101a33;--p:#18264a;--ink:#eef3ff;--m:#9fb0d3;--l:#2c3d69;--a:#ffa94d}}
body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--bg);color:var(--ink);font-family:system-ui,sans-serif;padding:16px}
.c{background:var(--p);border:1px solid var(--l);border-radius:14px;padding:22px;width:100%;max-width:360px}
h1{margin:0 0 4px;font-size:1.4rem}p{color:var(--m);margin:0 0 14px;font-size:.9rem}
.t{display:flex;gap:8px;margin-bottom:14px}.t a{flex:1;text-align:center;padding:8px;border:1px solid var(--l);border-radius:8px;color:var(--ink);text-decoration:none}.t a.on{background:var(--a);color:#fff;border-color:var(--a)}
label{display:block;font-size:.85rem;color:var(--m);margin:10px 0 4px}
input{width:100%;font:inherit;padding:10px;border-radius:8px;border:1px solid var(--l);background:var(--bg);color:var(--ink)}
button{width:100%;margin-top:16px;font:inherit;font-weight:700;padding:12px;border:0;border-radius:10px;background:var(--a);color:#fff;cursor:pointer}
.e{color:#c92a2a;font-weight:600;margin:12px 0 0;font-size:.9rem}small{display:block;margin-top:14px;color:var(--m);text-align:center}
</style></head><body><div class="c">
<h1>Udaan &amp; Rang Khel</h1><p>Dosto ke liye practice game: fake points.</p>
<div class="t"><a href="login.php" class="<?= $tab === 'in' ? 'on' : '' ?>">Login</a><a href="login.php?t=new" class="<?= $tab === 'new' ? 'on' : '' ?>">Naya account</a></div>
<form method="post" autocomplete="on">
<input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="<?= $tab ?>">
<label for="u">Username</label><input id="u" name="username" required maxlength="20" value="<?= h($_POST['username'] ?? '') ?>">
<label for="p">Password</label><input id="p" name="password" type="password" required>
<?php if ($tab === 'new' && INVITE_CODE !== ''): ?><label for="i">Invite code</label><input id="i" name="invite" required><?php endif; ?>
<?php if ($err): ?><p class="e"><?= h($err) ?></p><?php endif; ?>
<button><?= $tab === 'new' ? 'Account banao' : 'Login karo' ?></button>
</form><small>Sirf fake points. Real paisa nahi.</small></div></body></html>
