<?php
require __DIR__.'/cms.php';
header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');
$bootstrap=ROOT.'/.cms/install.php';
if(config()||!is_file($bootstrap)){http_response_code(404);exit('Установка недоступна.');}
$hash=require $bootstrap;$token=$_GET['token']??'';
if(!is_string($token)||!hash_equals($hash,hash('sha256',$token))){http_response_code(404);exit('Установка недоступна.');}
session_init();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??''))$error='Обновите страницу и повторите попытку.';
 elseif(!preg_match('/^[a-zA-Z0-9._-]{3,40}$/',$_POST['username']??''))$error='Логин: от 3 до 40 латинских букв, цифр, точек или дефисов.';
 elseif(strlen($_POST['password']??'')<12||strlen($_POST['password'])>200)$error='Пароль должен содержать от 12 до 200 символов.';
 elseif($_POST['password']!==($_POST['confirm']??''))$error='Пароли не совпадают.';
 else{$lock=fopen(private_dir().'/setup.lock','c');flock($lock,LOCK_EX);if(config()){$error='Аккаунт уже создан.';}else{atomic_write(private_dir().'/users.json',json_text([$_POST['username']=>['hash'=>password_hash($_POST['password'],PASSWORD_DEFAULT)]]));session_regenerate_id(true);$_SESSION['user']=$_POST['username'];$_SESSION['expires']=time()+28800;$_SESSION['csrf']=bin2hex(random_bytes(32));header('Location: /admin/');flock($lock,LOCK_UN);fclose($lock);exit;}flock($lock,LOCK_UN);fclose($lock);}
}
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Первый вход — Мебельтрон</title><link rel="stylesheet" href="/admin.css"></head><body><main class="login card" style="margin:8vh auto"><span class="brand">мебельтрон</span><h1>Создайте вход в панель</h1><p>Этот логин и пароль будут нужны для изменения контактов, текстов и фотографий сайта. После создания аккаунта эта страница отключится.</p><?php if($error):?><p role="alert" style="color:#a12727"><?=e($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><label>Логин<input name="username" autocomplete="username" required minlength="3" maxlength="40" pattern="[a-zA-Z0-9._\-]{3,40}"></label><label>Пароль<input type="password" name="password" autocomplete="new-password" required minlength="12" maxlength="200"></label><label>Повторите пароль<input type="password" name="confirm" autocomplete="new-password" required minlength="12" maxlength="200"></label><button class="primary">Создать доступ</button></form></main></body></html>
