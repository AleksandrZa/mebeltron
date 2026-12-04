<?php
declare(strict_types=1);
require_once __DIR__.'/page-editor.php';
const ROOT = __DIR__;
const BASE_URL = 'https://mebeltronkrd.ru';
const CATEGORIES = ['kitchen','living','storage','details'];
function private_dir(): string { $dir=getenv('MEBELTRON_DATA_DIR') ?: dirname(ROOT).'/.mebeltron-private'; if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create private storage');return $dir; }
function json_text($v): string {return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
function fail(int $code,string $message): never {http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo json_text(['error'=>$message]);exit;}
function reply($data): never {header('Content-Type: application/json; charset=utf-8');echo json_text($data);exit;}
function read_state(): array { $file=private_dir().'/content.json';return json_decode(file_get_contents(is_file($file)?$file:ROOT.'/.cms/seed.json'),true,512,JSON_THROW_ON_ERROR); }
function atomic_write(string $file,string $data): void {$tmp=tempnam(dirname($file),'tmp-');try{if(file_put_contents($tmp,$data)===false)throw new RuntimeException('Write failed');chmod($tmp,0600);if(!rename($tmp,$file))throw new RuntimeException('Rename failed');}finally{if(is_file($tmp))unlink($tmp);}}
function mutate(callable $fn,?int $revision=null): array { $lock=fopen(private_dir().'/content.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Lock failed');try{$s=read_state();if($revision!==null&&$revision!==$s['revision'])fail(409,'Данные уже изменены в другой вкладке. Обновите страницу и повторите изменение.');$new=$fn($s);$new['revision']=$s['revision']+1;$new['updatedAt']=gmdate('c');$backup=private_dir().'/backup-'.($s['revision']%20).'.json';atomic_write($backup,json_text($s));atomic_write(private_dir().'/content.json',json_text($new));return $new;}finally{flock($lock,LOCK_UN);fclose($lock);}}
function config(): array { $path=private_dir().'/users.json';return is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[]; }
function session_init(): void {ini_set('session.use_strict_mode','1');session_name('mebeltron_admin');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Strict']);session_start();if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));}
function authorized(): bool {return isset($_SESSION['user'],$_SESSION['expires'])&&$_SESSION['expires']>time()&&isset(config()[$_SESSION['user']]);}
function csrf_check(): void {if(!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail(403,'Сессия устарела. Обновите страницу.');$origin=$_SERVER['HTTP_ORIGIN']??'';if($origin!==''&&parse_url($origin,PHP_URL_HOST)!==parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST))fail(403,'Недопустимый источник запроса.');}
function input(): array {if((int)($_SERVER['CONTENT_LENGTH']??0)>100000)fail(413,'Слишком большой запрос.');$v=json_decode(file_get_contents('php://input'),true);if(!is_array($v))fail(400,'Некорректный запрос.');return $v;}
function string_field($v,int $limit): string {if(!is_string($v)||trim($v)===''||strlen($v)>$limit*4||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$v))fail(422,'Проверьте заполнение полей.');return trim($v);}
function valid_settings(array $patch,array $old): array {
 $limits=['phone'=>30,'whatsapp'=>20,'hours'=>150,'city'=>100,'street'=>200,'mapUrl'=>500,'heroTitle'=>160,'heroDescription'=>800,'aboutText'=>5000];
 foreach($patch as $key=>$v){if(!isset($limits[$key]))fail(422,'Неизвестное поле.');$v=string_field($v,$limits[$key]);if(in_array($key,['phone','whatsapp'],true)&&!preg_match('/^\+?[\d\s()\-]{10,30}$/',$v))fail(422,'Проверьте номер телефона.');if($key==='mapUrl'){$u=parse_url($v);if(($u['scheme']??'')!=='https'||!in_array($u['host']??'',['yandex.ru','yandex.com','maps.yandex.ru'],true)||isset($u['user'])||!str_contains($u['path']??'','maps'))fail(422,'Укажите полную HTTPS-ссылку на Яндекс Карты.');}$old[$key]=$v;}return $old;
}
function rate_login(string $name,bool $success=false): void {
 $file=private_dir().'/login-limits.json';$lock=fopen(private_dir().'/login.lock','c');flock($lock,LOCK_EX);
 try{$all=is_file($file)?json_decode(file_get_contents($file),true):[];$all=array_filter($all??[],fn($x)=>$x['since']>time()-900);$keys=['ip:'.($_SERVER['REMOTE_ADDR']??'unknown'),'user:'.strtolower(substr($name,0,100))];foreach($keys as $key){$key=hash('sha256',$key);$row=$all[$key]??['since'=>time(),'count'=>0];if($success){unset($all[$key]);continue;}if($row['count']>=12)fail(429,'Слишком много попыток. Попробуйте через 15 минут.');$row['count']++;$all[$key]=$row;}atomic_write($file,json_text($all));}finally{flock($lock,LOCK_UN);fclose($lock);}
}
function api(): never {
 header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');session_init();$path=$_GET['path']??'';$method=$_SERVER['REQUEST_METHOD'];
 if($path==='session'&&$method==='GET')reply(['mode'=>'password','authenticated'=>authorized(),'csrf'=>$_SESSION['csrf'],'name'=>authorized()?$_SESSION['user']:null,'setupRequired'=>!config()]);
 if($path==='login'&&$method==='POST'){csrf_check();$body=input();$name=string_field($body['username']??null,80);$password=string_field($body['password']??null,200);rate_login($name);$hash=config()[$name]['hash']??'$2y$10$uWJWI6tBa3wn4M3WgoHKR.OIZ1GMvZSxZKYnKtfRRdS4oL6R0zVe6';if(!password_verify($password,$hash))fail(401,'Неверный логин или пароль.');rate_login($name,true);session_regenerate_id(true);$_SESSION['user']=$name;$_SESSION['expires']=time()+28800;$_SESSION['csrf']=bin2hex(random_bytes(32));reply(['csrf'=>$_SESSION['csrf']]);}
 if(!authorized())fail(401,'Войдите в панель управления.');
 if($path==='content'&&$method==='GET')reply(read_state());
 if($path==='pages'&&$method==='GET')reply(editor_catalog(read_state()));
 csrf_check();
 if($path==='pages'&&$method==='PATCH'){
  $body=input();$page=$body['page']??'';
  if(!is_string($page)||!isset(EDITOR_PAGES[$page])||!is_int($body['revision']??null)||!is_array($body['values']??null))fail(400,'Некорректный запрос.');
  reply(mutate(fn($state)=>save_page_fields($state,$page,$body['values']),$body['revision']));
 }
 if($path==='logout'&&$method==='POST'){$_SESSION=[];session_destroy();reply(['ok'=>true]);}
 if($path==='settings'&&$method==='PATCH'){$b=input();if(!is_array($b['settings']??null)||!is_int($b['revision']??null))fail(400,'Некорректный запрос.');reply(mutate(function($s)use($b){$s['settings']=valid_settings($b['settings'],$s['settings']);return $s;},$b['revision']));}
 if(preg_match('~^photos/([A-Za-z0-9_-]+)$~',$path,$m)&&$method==='PATCH'){$b=input();if(!is_int($b['revision']??null))fail(400,'Не указана версия.');reply(mutate(function($s)use($b,$m){foreach($s['photos'] as &$p){if($p['id']!==$m[1])continue;if(isset($b['title']))$p['title']=string_field($b['title'],160);if(isset($b['category'])){if(!in_array($b['category'],CATEGORIES,true))fail(422,'Неверный раздел.');$p['category']=$b['category'];}foreach(['featured','deleted'] as $k)if(array_key_exists($k,$b)){if(!is_bool($b[$k]))fail(422,'Неверное значение.');$p[$k]=$b[$k];}return $s;}fail(404,'Фотография не найдена.');},$b['revision']));}
 if($path==='photos'&&$method==='POST'){
  if((int)($_SERVER['CONTENT_LENGTH']??0)>8*1024*1024)fail(413,'Фотография слишком большая.');
  $title=string_field($_POST['title']??null,160);$category=$_POST['category']??'';if(!in_array($category,CATEGORIES,true))fail(422,'Неверный раздел.');$revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT);if($revision===false)fail(400,'Не указана версия.');
  if(!function_exists('imagecreatefromstring')||!function_exists('imagewebp'))fail(503,'На хостинге требуется расширение GD с поддержкой WebP.');
  $file=$_FILES['image']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>6*1024*1024||!is_uploaded_file($file['tmp_name']))fail(422,'Не удалось получить фотографию.');
  $size=@getimagesize($file['tmp_name']);if(!$size||!in_array($size['mime'],['image/webp','image/jpeg','image/png'],true)||$size[0]*$size[1]>16000000)fail(422,'Недопустимое изображение.');$img=@imagecreatefromstring(file_get_contents($file['tmp_name']));if(!$img)fail(422,'Повреждённое изображение.');
  $id='upload-'.bin2hex(random_bytes(16));$paths=[];
  try{foreach([1920=>'',640=>'-thumb'] as $max=>$suffix){$scale=min(1,$max/max($size[0],$size[1]));$res=imagescale($img,max(1,(int)round($size[0]*$scale)),max(1,(int)round($size[1]*$scale)));if(!$res)throw new RuntimeException('Image resize failed');$path=ROOT.'/uploads/'.$id.$suffix.'.webp';if(!is_dir(dirname($path)))mkdir(dirname($path),0755,true);if(!imagewebp($res,$path,84))throw new RuntimeException('Image write failed');imagedestroy($res);$paths[]=$path;}
   $result=mutate(function($s)use($id,$title,$category){array_unshift($s['photos'],['id'=>$id,'title'=>$title,'category'=>$category,'featured'=>($_POST['featured']??'false')==='true','deleted'=>false,'src'=>'/uploads/'.$id.'.webp','thumb'=>'/uploads/'.$id.'-thumb.webp']);return $s;},$revision);imagedestroy($img);reply($result);
  }catch(Throwable $e){foreach($paths as $p)if(is_file($p))unlink($p);imagedestroy($img);throw $e;}
 }
 fail(404,'Раздел не найден.');
}
function e(string $s): string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function card(array $p): string {return '<a class="gallery-card" href="'.e($p['src']).'" aria-label="Открыть фотографию: '.e($p['title']).'"><span class="gallery-image"><img src="'.e($p['thumb']).'" alt="'.e($p['title']).' — работа Мебельтрон" loading="lazy" width="800" height="1000"><span class="gallery-expand" aria-hidden="true">↗</span></span></a>';}
function render_page(string $name): string {
 $s=read_state();$v=$s['settings'];$dom=template_document($name);
 apply_page_fields($dom,$name,$s);
 $xp=new DOMXPath($dom);
 $set=function($query,$text)use($xp,$dom){foreach($xp->query($query) as $n){while($n->firstChild)$n->removeChild($n->firstChild);$n->appendChild($dom->createTextNode($text));}};
 $phone=preg_replace('/[^\d+]/','',$v['phone']);$wa=preg_replace('/\D/','',$v['whatsapp']);
 foreach($xp->query('//a[starts-with(@href,"tel:")]') as $n){$n->setAttribute('href','tel:'.$phone);if(!str_contains($n->getAttribute('class'),'button')){while($n->firstChild)$n->removeChild($n->firstChild);$n->appendChild($dom->createTextNode($v['phone']));if(str_contains($n->getAttribute('class'),'header-phone')){$small=$dom->createElement('small');$small->appendChild($dom->createTextNode($v['hours']));$n->appendChild($small);}}}
 foreach($xp->query('//a[starts-with(@href,"https://wa.me/")]') as $n)$n->setAttribute('href','https://wa.me/'.$wa);
 $set('//*[contains(concat(" ",normalize-space(@class)," ")," location-line ")]/span[1]',$v['city'].', '.$v['street']);
 $set('//address',$v['city'].', '.$v['street']);$set('//div[contains(@class,"footer-bottom")]/span[last()]',$v['city'].' · '.$v['street']);
 $set('//div[contains(@class,"contact-grid")]/div[2]/p[1]',$v['hours']);$set('//div[contains(@class,"call-details")]/span','Мебельтрон · '.$v['hours']);
 if($v['heroTitle']!=='Корпусная мебель по вашим размерам.')$set('//*[@id="hero-title"]',$v['heroTitle']);$set('//*[contains(@class,"hero-description")]',$v['heroDescription']);
 foreach($xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," about-copy ")]') as $n){while($n->firstChild)$n->removeChild($n->firstChild);foreach(preg_split('/\n\s*\n/',$v['aboutText']) as $paragraph){$p=$dom->createElement('p');$p->appendChild($dom->createTextNode($paragraph));$n->appendChild($p);}}
 foreach($xp->query('//a[contains(@href,"yandex.") and contains(@href,"/maps")]') as $n)$n->setAttribute('href',$v['mapUrl']);
 preg_match('~/(\d{6,})/?(?:\?|$)~',$v['mapUrl'],$org);$map=$org?'https://yandex.ru/map-widget/v1/?mode=search&oid='.$org[1].'&ol=biz&z=16':'https://yandex.ru/map-widget/v1/?text='.rawurlencode($v['city'].', '.$v['street']);
 foreach($xp->query('//iframe') as $n){$n->setAttribute('src',$map);$n->setAttribute('title','Мебельтрон — '.$v['city'].', '.$v['street']);}
 foreach($xp->query('//script[@type="application/ld+json"]') as $n){$data=json_decode($n->textContent,true);foreach($data['@graph'] as &$item)if(($item['@type']??'')==='FurnitureStore'){$item['telephone']=$phone;$item['address']['streetAddress']=$v['street'];$item['address']['addressLocality']=$v['city'];$item['areaServed']['name']=$v['city'];$item['hasMap']=$v['mapUrl'];$item['sameAs']=[$v['mapUrl']];}unset($item);$n->textContent=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP);}
 $photos=array_values(array_filter($s['photos'],fn($p)=>!$p['deleted']&&($name!=='index.html'||$p['featured'])));
 foreach($xp->query('//script[@src="gallery-data.js" or @src="full-gallery-data.js"]') as $n)$n->parentNode->removeChild($n);
 foreach($xp->query('//noscript') as $n)$n->parentNode->removeChild($n);
 $out=$dom->saveHTML();$out=preg_replace('/<\?xml[^>]+>\s*/','',$out);
 $boot='<script>window.fullPhotos='.json_encode($photos,JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';window.shopPhone='.json_encode($phone).';</script>';
 $out=str_replace('<script src="app.js"',$boot.'<script src="app.js"',$out);
 $count=$name==='index.html'?8:24;
 $out=preg_replace_callback('~(<div[^>]*id="gallery"[^>]*>).*?</div>~s',fn($m)=>$m[1].implode('',array_map('card',array_slice($photos,0,$count))).'</div>',$out,1);
 if(in_array($name,['index.html','works.html'],true)){$fallback='<noscript><style>.filters,#show-more,#gallery-count{display:none}</style><div class="gallery container">'.implode('',array_map('card',array_slice($photos,$count))).'</div></noscript>';$out=str_replace('</main>',$fallback.'</main>',$out);}
 $out=preg_replace('~Все работы <span>\d+</span>~','Все работы <span>'.count($photos).'</span>',$out);
 // Keep metadata aligned with the editable contact details as well as visible text.
 $out=str_replace(['+7 (918) 995-95-95','10:00–19:00','Северная улица, 271/1'],[e($v['phone']),e($v['hours']),e($v['street'])],$out);
 return $out;
}
