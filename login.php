<?php
require_once __DIR__.'/config/bootstrap.php';
if (loggedIn()) redirect('index.php');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 checkCsrf();
 $username=trim($_POST['username']??''); $password=$_POST['password']??'';
 $st=$pdo->prepare('SELECT * FROM users WHERE username=?'); $st->execute([$username]); $u=$st->fetch();
 if ($u && password_verify($password,$u['password'])) {
  session_regenerate_id(true); $_SESSION['user_id']=$u['id']; $_SESSION['full_name']=$u['full_name']; redirect('index.php');
 } else $error='Username atau password tidak sesuai.';
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login - SPK Provider</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/style.css" rel="stylesheet"></head><body class="login-page"><div class="login-card"><div class="login-logo"><i class="fa-solid fa-wifi"></i></div><h3>SPK Provider</h3><p class="text-muted">Sistem Pendukung Keputusan Internet Sekolah</p><?php if($error): ?><div class="alert alert-danger"><?=e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><label class="form-label">Username</label><input class="form-control mb-3" name="username" required autofocus><label class="form-label">Password</label><input class="form-control mb-4" type="password" name="password" required><button class="btn btn-primary w-100">Masuk</button></form><small class="text-muted d-block mt-3">Akun awal: admin / password</small></div><script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/js/all.min.js"></script></body></html>
