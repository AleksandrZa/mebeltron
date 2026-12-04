<?php
require __DIR__.'/cms.php';
header('X-Content-Type-Options: nosniff');header('X-Frame-Options: SAMEORIGIN');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$pages=['/'=>'index.html','/index.php'=>'index.html','/index.html'=>'index.html','/works.html'=>'works.html','/about.html'=>'about.html','/approach.html'=>'approach.html'];
if(!isset($pages[$path])){http_response_code(404);echo 'Страница не найдена. <a href="/">На главную</a>';exit;}
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-cache');
try{echo render_page($pages[$path]);}catch(Throwable $e){error_log($e->getMessage());http_response_code(503);echo 'Сайт временно недоступен. Попробуйте позже.';}
