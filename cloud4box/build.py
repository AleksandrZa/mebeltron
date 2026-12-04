"""Build a portable PHP deployment without putting live content or passwords in Git."""
from pathlib import Path
import json,re,shutil,sys,zipfile
repo=Path(__file__).resolve().parent.parent
target=Path(sys.argv[1] if len(sys.argv)>1 else 'D:/codex/release/mebeltron-cloud4box/public').resolve()
target.mkdir(parents=True,exist_ok=True)
cms=target/'.cms';(cms/'templates').mkdir(parents=True,exist_ok=True)
for path in (repo/'cloud4box').glob('*.php'):shutil.copy2(path,target/path.name)
shutil.copy2(repo/'cloud4box/.htaccess',target/'.htaccess')
for name in ['styles.css','app.js','assets','sitemap.xml','robots.txt']:
 src=repo/name;dst=target/name
 if src.is_dir():shutil.copytree(src,dst,dirs_exist_ok=True)
 else:shutil.copy2(src,dst)
base='https://mebeltronkrd.ru';old='https://mebeltron-krasnodar-studio.ambdxtr.chatgpt.site'
for name in ['index.html','works.html','about.html','approach.html']:
 s=(repo/name).read_text(encoding='utf-8').replace(old,base)
 (cms/'templates'/name).write_text(s,encoding='utf-8')
for name in ['sitemap.xml','robots.txt']:
 p=target/name;p.write_text(p.read_text(encoding='utf-8').replace(old,base),encoding='utf-8')
p=target/'robots.txt';p.write_text(p.read_text(encoding='utf-8').replace('Allow: /','Allow: /\nDisallow: /admin\nDisallow: /api.php\nDisallow: /setup.php\nDisallow: /.cms/'),encoding='utf-8')
full=json.loads((repo/'full-gallery-data.js').read_text(encoding='utf-8').split('=',1)[1].strip().rstrip(';'))
home=json.loads((repo/'gallery-data.js').read_text(encoding='utf-8').split('=',1)[1].strip().rstrip(';'))
app=(repo/'app.js').read_text(encoding='utf-8');featured={p['id'] for p in home}|set(re.findall(r"\['([^']+)','[^']+','[^']+'\]",app))
for p in full:p.update(featured=p['id'] in featured,deleted=False,src='/assets/'+p['id']+'.webp',thumb='/assets/'+p['id']+'-thumb.webp')
settings=dict(phone='+7 (918) 995-95-95',whatsapp='+79189959595',hours='10:00–19:00',city='Краснодар',street='Северная ул., 271/1',mapUrl='https://yandex.ru/maps/org/mebeltron/84202397781/',heroTitle='Корпусная мебель по вашим размерам.',heroDescription='Изготовим с гарантией точности и долговечности. Ваши идеи, привычки и пространство — основа каждого проекта.',aboutText='Мы создаём корпусную мебель по индивидуальным размерам в Краснодаре. Для кухонь, гостиных, спален и продуманного хранения — с вниманием к тому, как вы живёте.\n\nРаботаем с частными заказчиками и дизайнерами, занимаемся комплексным оснащением гостиниц и новостроек. Поможем выбрать материалы и найти решение под вашу задачу.')
(cms/'seed.json').write_text(json.dumps(dict(revision=1,settings=settings,photos=full),ensure_ascii=False),encoding='utf-8')
(cms/'.htaccess').write_text('Require all denied\n',encoding='utf-8')
(target/'uploads').mkdir(exist_ok=True)
(target/'uploads/.htaccess').write_text('Options -Indexes\n<FilesMatch "\\.(php|phtml|phar|cgi|pl)$">\nRequire all denied\n</FilesMatch>\n',encoding='utf-8')
for name in ['admin.html','admin.css','admin.js']:shutil.copy2(repo/'cloud4box'/name,target/name)
(target/'admin').mkdir(exist_ok=True)
(target/'admin/index.php').write_text("<?php header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: no-store');header('X-Frame-Options: DENY');readfile(dirname(__DIR__).'/admin.html');",encoding='utf-8')
app=app.replace('assets/${p.id}-thumb.webp','${p.thumb || `assets/${p.id}-thumb.webp`}').replace('img.src=`assets/${p.id}.webp`','img.src=p.src || `assets/${p.id}.webp`').replace("navigator.clipboard.writeText('+79189959595')","navigator.clipboard.writeText(window.shopPhone || '+79189959595')").replace("'Номер для звонка: +7 (918) 995-95-95'","'Номер для звонка: '+(window.shopPhone || '+7 (918) 995-95-95')")
# Dynamic titles are user content. Escape before inserting gallery HTML.
app=app.replace("const gallery=document", "const escapeHTML=s=>String(s).replace(/[&<>\"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;',\"'\":'&#39;'}[c]));\nconst gallery=document")
app=app.replace('alt="${p.title} — работа','alt="${escapeHTML(p.title)} — работа')
(target/'app.js').write_text(app,encoding='utf-8')
print('Built:',target,'Photos:',len(full))
