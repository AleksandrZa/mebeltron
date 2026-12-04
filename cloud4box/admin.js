'use strict';
const $=s=>document.querySelector(s);
let state,csrf='',editing=null,shown=24,dirty=false,mode='password';
const categories={kitchen:'Кухни',living:'Жилые пространства',storage:'Хранение',details:'Детали интерьера'};
function notice(text,error=false){$('#status').textContent=text;$('#status').classList.toggle('error',error);}
async function api(path,options={}){
 const headers={...options.headers};if(csrf)headers['X-CSRF-Token']=csrf;
 if(options.body&&!(options.body instanceof FormData)){headers['Content-Type']='application/json';options.body=JSON.stringify(options.body);}
 const response=await fetch('/api.php?path='+encodeURIComponent(path),{...options,headers,credentials:'same-origin',cache:'no-store'});
 const data=await response.json().catch(()=>({error:'Сервер вернул непонятный ответ.'}));
 if(!response.ok){if(response.status===401){$('#workspace').hidden=true;$('#login').hidden=false;}throw new Error(data.error||'Не удалось сохранить изменения. Попробуйте ещё раз.');}return data;
}
async function busy(form,task){const controls=[...form.querySelectorAll('button')];controls.forEach(b=>b.disabled=true);try{await task();}catch(e){notice(e.message,true);}finally{controls.forEach(b=>b.disabled=false);}}
function fields(form,values){for(const [key,value] of Object.entries(values)){const input=form.elements.namedItem(key);if(!input)continue;if(input.type==='checkbox')input.checked=!!value;else input.value=value??'';}}
function formValues(form){return Object.fromEntries(new FormData(form));}
function fill(){fields($('#contacts-form'),state.settings);fields($('#texts-form'),state.settings);$('#photo-total').textContent=state.photos.filter(p=>!p.deleted).length;renderPhotos();}
async function load(){state=await api('content');fill();}
function selectTab(name){if(dirty&&!confirm('Есть несохранённые изменения. Перейти в другой раздел?'))return;dirty=false;fill();document.querySelectorAll('.tab').forEach(t=>t.hidden=t.id!==name);document.querySelectorAll('[data-tab]').forEach(b=>{if(b.dataset.tab===name)b.setAttribute('aria-current','page');else b.removeAttribute('aria-current');});$('#page-title').textContent={contacts:'Контакты магазина',texts:'Тексты на сайте',photos:'Фотографии работ'}[name];$('#page-intro').textContent={contacts:'Актуальная информация для ваших клиентов.',texts:'Расскажите о магазине своими словами.',photos:'Добавляйте работы и выбирайте лучшие кадры для главной.'}[name];}
document.querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>selectTab(b.dataset.tab)));
for(const id of ['contacts-form','texts-form']){
 const form=$('#'+id);form.addEventListener('input',()=>dirty=true);
 form.addEventListener('submit',e=>{e.preventDefault();busy(form,async()=>{notice('Сохраняем изменения…');const result=await api('settings',{method:'PATCH',body:{revision:state.revision,settings:formValues(form)}});state=result;dirty=false;fill();notice('Сохранено. Информация на сайте обновлена.');});});
}
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
function renderPhotos(){
 const query=$('#photo-search').value.toLowerCase(),filter=$('#photo-filter').value;
 const list=state.photos.filter(p=>(filter==='deleted'?p.deleted:!p.deleted)&&(filter==='all'||filter==='deleted'||filter==='featured'&&p.featured||p.category===filter)&&p.title.toLowerCase().includes(query));
 $('#photo-grid').replaceChildren(...list.slice(0,shown).map(p=>{const b=document.createElement('button');b.type='button';b.className='photo-tile';const img=document.createElement('img');img.src=p.thumb;img.alt=p.title;img.loading='lazy';const label=document.createElement('span');label.textContent=p.title;const sub=document.createElement('small');sub.textContent=p.deleted?'В корзине':p.featured?'На главной · '+categories[p.category]:categories[p.category];label.append(sub);b.append(img,label);b.addEventListener('click',()=>edit(p));return b;}));
 $('#empty').hidden=!!list.length;$('#more').hidden=list.length<=shown;$('#photo-count').textContent=`Показано ${Math.min(shown,list.length)} из ${list.length}`;
}
$('#photo-search').addEventListener('input',()=>{shown=24;renderPhotos();});$('#photo-filter').addEventListener('change',()=>{shown=24;renderPhotos();});$('#more').addEventListener('click',()=>{shown+=24;renderPhotos();});
function edit(p){editing=p;fields($('#photo-form'),p);$('#edit-image').src=p.src;$('#delete-photo').textContent=p.deleted?'Вернуть на сайт':'Убрать с сайта';$('#photo-dialog').showModal();}
$('.close').addEventListener('click',()=>$('#photo-dialog').close());
$('#photo-form').addEventListener('submit',e=>{e.preventDefault();busy(e.currentTarget,async()=>{const form=$('#photo-form');state=await api('photos/'+encodeURIComponent(editing.id),{method:'PATCH',body:{revision:state.revision,...formValues(form),featured:form.elements.featured.checked}});$('#photo-dialog').close();fill();notice('Фотография обновлена.');});});
$('#delete-photo').addEventListener('click',()=>busy($('#photo-form'),async()=>{state=await api('photos/'+encodeURIComponent(editing.id),{method:'PATCH',body:{revision:state.revision,deleted:!editing.deleted}});$('#photo-dialog').close();fill();notice(editing.deleted?'Фотография возвращена на сайт.':'Фотография убрана с сайта. Её можно восстановить из корзины.');}));
let previews=[];$('#files').addEventListener('change',()=>{previews.forEach(URL.revokeObjectURL);previews=[];$('#upload-preview').replaceChildren(...[...$('#files').files].map(f=>{const img=document.createElement('img');const url=URL.createObjectURL(f);previews.push(url);img.src=url;img.alt=f.name;return img;}));});
async function optimize(file){
 if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>15*1024*1024)throw new Error('Выберите JPEG, PNG или WebP размером до 15 МБ.');
 const bitmap=await createImageBitmap(file);if(bitmap.width*bitmap.height>50000000){bitmap.close();throw new Error('Слишком большое разрешение фотографии. Максимум — 50 мегапикселей.');}
 async function resize(max){const scale=Math.min(1,max/Math.max(bitmap.width,bitmap.height));const canvas=document.createElement('canvas');canvas.width=Math.round(bitmap.width*scale);canvas.height=Math.round(bitmap.height*scale);canvas.getContext('2d').drawImage(bitmap,0,0,canvas.width,canvas.height);return new Promise((resolve,reject)=>canvas.toBlob(blob=>blob?resolve(blob):reject(new Error('Не удалось обработать фото.')),'image/webp',.84));}
 try{return {image:await resize(1920),thumbnail:await resize(640)};}finally{bitmap.close();}
}
$('#upload-form').addEventListener('submit',e=>{e.preventDefault();busy(e.currentTarget,async()=>{const form=$('#upload-form'),files=[...$('#files').files];if(files.length>20)throw new Error('Добавляйте не больше 20 фотографий за один раз.');const progress=$('#upload-progress');progress.hidden=false;let done=0;try{for(const file of files){notice(`Загружаем ${done+1} из ${files.length}…`);const converted=await optimize(file);const body=new FormData();body.set('image',converted.image,'image.webp');body.set('thumbnail',converted.thumbnail,'thumbnail.webp');body.set('title',form.elements.title.value);body.set('category',form.elements.category.value);body.set('featured',String(form.elements.featured.checked));body.set('revision',String(state.revision));state=await api('photos',{method:'POST',body});done++;progress.value=100*done/files.length;}form.reset();previews.forEach(URL.revokeObjectURL);previews=[];$('#upload-preview').replaceChildren();fill();notice(`Добавлено фотографий: ${done}. Они уже на сайте.`);}catch(error){fill();notice(`Добавлено ${done} из ${files.length}. ${error.message}`,true);}finally{progress.hidden=true;}});});
$('#login-form').addEventListener('submit',e=>{e.preventDefault();busy(e.currentTarget,async()=>{const result=await api('login',{method:'POST',body:formValues(e.currentTarget)});csrf=result.csrf;$('#login-form').reset();await start();});});
$('#logout').addEventListener('click',async()=>{if(dirty&&!confirm('Выйти без сохранения изменений?'))return;try{dirty=false;if(mode==='chatgpt'){location.href='/signout-with-chatgpt?return_to=%2Fadmin';return;}await api('logout',{method:'POST'});location.reload();}catch(e){notice(e.message,true);}});
async function start(){try{const session=await api('session');mode=session.mode;csrf=session.csrf||'';$('#chatgpt-login').hidden=mode!=='chatgpt';$('#login-form').hidden=mode==='chatgpt';if(!session.authenticated){$('#login').hidden=false;notice('');return;}$('#account').textContent=session.name||'Редактор сайта';await load();$('#login').hidden=true;$('#workspace').hidden=false;notice('');}catch(e){notice(e.message,true);}}
const pages = {
 'index.html':'Главная', 'approach.html':'Наш подход', 'works.html':'Наши работы',
 'about.html':'О нас', shared:'Шапка, подвал и окно связи'
};
let pageCatalog;
const pageForm = $('#texts-form');
const pageEditor = document.createElement('section');
pageEditor.className = 'card';
pageEditor.innerHTML = '<h2>Остальное содержимое страниц</h2><p>Выберите страницу, раскройте нужный блок и сохраните изменения. Фото можно выбрать из раздела «Фотографии».</p><form id="page-form"><label>Страница<select id="page-picker"></select></label><div id="page-fields"></div><button class="primary" type="submit">Сохранить страницу</button></form>';
pageForm.after(pageEditor);
const pagePicker = $('#page-picker');
for (const [value,label] of Object.entries(pages)) pagePicker.add(new Option(label,value));
let currentPage = pagePicker.value;
function renderPageEditor(){
 const groups = new Map(), fields = $('#page-fields');
 fields.replaceChildren();
 for (const field of pageCatalog[currentPage] || []) {
  if (!groups.has(field.block)) {
   const details = document.createElement('details');
   details.style.margin = '18px 0';
   const summary = document.createElement('summary');
   summary.textContent = field.block;
   details.append(summary);
   groups.set(field.block,details);
   fields.append(details);
  }
  const label = document.createElement('label');
  const caption = {image:'Фотография',cover:'Фото для превью ссылки',alt:'Описание фото',url:'Адрес ссылки',description:'Описание для поиска и ссылок'}[field.type];
  label.textContent = caption || field.value.slice(0,100);
  let control;
  if (['image','cover'].includes(field.type)) {
   control = document.createElement('select');
   control.add(new Option('Фото из шаблона',field.value));
   const preview = document.createElement('img');
   preview.alt = ''; preview.loading = 'lazy'; preview.width = 144;
   preview.style.cssText = 'display:block;margin-top:8px;max-height:100px;object-fit:contain;object-position:left';
   for (const photo of state.photos.filter(p=>!p.deleted)) {
    if(photo.src !== field.value) control.add(new Option(photo.title+' · '+photo.id,photo.src));
   }
   preview.src = field.current;
   control.addEventListener('change',()=>preview.src=control.value);
   label.append(control,preview);
  } else {
   control = document.createElement(field.value.length>85?'textarea':'input');
   control.maxLength = 5000;
   if(control.tagName==='TEXTAREA') control.rows=3;
   label.append(control);
  }
  control.name = field.key;
  control.value = field.current;
  if (control.tagName==='SELECT' && !control.value) control.value=field.value;
  control.dataset.saved = control.value;
  groups.get(field.block).append(label);
 }
}
async function loadPageEditor(){
 try { pageCatalog=await api('pages');renderPageEditor(); }
 catch(e){notice(e.message,true);}
}
document.querySelector('[data-tab="texts"]').addEventListener('click',()=>{
 if (!$('#texts').hidden && !dirty) loadPageEditor();
});
pagePicker.addEventListener('change',()=>{
 if (dirty&&!confirm('Перейти без сохранения изменений?')) {pagePicker.value=currentPage;return;}
 dirty=false; fields(pageForm,state.settings); currentPage=pagePicker.value; renderPageEditor();
});
$('#page-form').addEventListener('input',()=>dirty=true);
$('#page-form').addEventListener('submit',event=>{
 event.preventDefault();
 busy(event.currentTarget,async()=>{
  const changes = {};
  for (const control of $('#page-fields').querySelectorAll('[data-saved]')) {
   if (control.value!==control.dataset.saved) changes[control.name]=control.value;
  }
  if (!Object.keys(changes).length) {notice('На странице нет изменений.');return;}
  notice('Сохраняем страницу…');
  state=await api('pages',{method:'PATCH',body:{page:currentPage,revision:state.revision,values:changes}});
  dirty=false;await loadPageEditor();notice('Страница сохранена.');
 });
});
start();
