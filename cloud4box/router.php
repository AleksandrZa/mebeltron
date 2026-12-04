<?php
// Local PHP development router; not included in the hosting archive.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/.cms')||$path==='/cms.php'){http_response_code(403);exit;}
if($path==='/sitemap-images.xml'){require __DIR__.'/images-sitemap.php';return true;}
if($path==='/admin'||$path==='/admin/'){require __DIR__.'/admin/index.php';return true;}
if(is_file(__DIR__.$path))return false;
require __DIR__.'/index.php';
