<?php
require __DIR__.'/cms.php';header('Content-Type: application/xml; charset=utf-8');echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"><url><loc>'.BASE_URL.'/works.html</loc>';
foreach(read_state()['photos'] as $p)if(!$p['deleted'])echo '<image:image><image:loc>'.e(BASE_URL.$p['src']).'</image:loc></image:image>';
echo '</url></urlset>';
