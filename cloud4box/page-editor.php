<?php
declare(strict_types=1);

const EDITOR_PAGES = [
    'index.html' => 'Главная',
    'approach.html' => 'Наш подход',
    'works.html' => 'Наши работы',
    'about.html' => 'О нас',
    'shared' => 'Шапка, подвал и окно связи',
];

function template_document(string $page): DOMDocument {
    $html = file_get_contents(ROOT.'/.cms/templates/'.$page);
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_HTML_NODEFDTD);
        $dom->encoding = 'UTF-8';
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    return $dom;
}

function page_fields(DOMDocument $dom, bool $shared): array {
    $xpath = new DOMXPath($dom);
    $scope = $shared ? '//header | //footer | //dialog' : '//main | //head';
    $fields = [];
    foreach ($xpath->query($scope) as $root) {
        $group = match ($root->nodeName) {
            'head' => 'Поисковая выдача и превью ссылки',
            'header' => 'Шапка сайта',
            'footer' => 'Подвал сайта',
            'dialog' => 'Окно связи и просмотр фото',
            default => 'Основное содержимое',
        };
        $walk = function (DOMNode $node, string $block) use (&$walk, &$fields, $xpath, $root): void {
            if ($node instanceof DOMElement) {
                if (in_array($node->tagName, ['script','style','svg','noscript','iframe','address'], true)) return;
                $class = ' '.$node->getAttribute('class').' ';
                $id = $node->getAttribute('id');
                if (in_array($id, ['gallery','gallery-count','year','lightbox-image','hero-title','lightbox-caption','lightbox-count'], true)
                    || preg_match('/ (?:map-wrap|contact-large|about-copy|hero-description|header-phone|footer-bottom|call-details|copy-status) /', $class)) return;
                if ($node->tagName === 'section') {
                    $heading = $xpath->query('.//h1 | .//h2', $node)->item(0);
                    if ($heading) $block = trim($heading->textContent);
                    elseif ($node->hasAttribute('aria-label')) $block = $node->getAttribute('aria-label');
                }
                $attributes = [];
                if ($node->tagName === 'img' && $node->hasAttribute('src')) $attributes = ['src'=>'image','alt'=>'alt'];
                if ($node->tagName === 'a' && preg_match('~^https://~', $node->getAttribute('href'))
                    && !preg_match('~^https://(?:wa\.me|yandex\.(?:ru|com))/~', $node->getAttribute('href'))) $attributes['href'] = 'url';
                if ($node->tagName === 'meta') {
                    if ($node->getAttribute('name') === 'description') $attributes['content'] = 'description';
                    if (in_array($node->getAttribute('property'), ['og:title','og:description','og:image'], true))
                        $attributes['content'] = $node->getAttribute('property') === 'og:image' ? 'cover' : 'description';
                }
                foreach ($attributes as $attr=>$type) {
                    $key = substr(hash('sha256',$node->getNodePath().'@'.$attr),0,24);
                    $fields[$key] = ['node'=>$node,'attribute'=>$attr,'type'=>$type,'block'=>$block,'value'=>$node->getAttribute($attr)];
                }
            }
            $text = trim($node->nodeValue ?? '');
            if ($node instanceof DOMText && preg_match('/[\p{L}\p{N}]/u',$text)
                && ($root->nodeName !== 'head' || $node->parentNode->nodeName === 'title')) {
                $key = substr(hash('sha256',$node->getNodePath()),0,24);
                $fields[$key] = ['node'=>$node,'attribute'=>null,'type'=>'text','block'=>$block,'value'=>$text];
            }
            foreach ($node->childNodes as $child) $walk($child,$block);
        };
        $walk($root,$group);
    }
    return $fields;
}

function editor_catalog(array $state): array {
    $result = [];
    foreach (EDITOR_PAGES as $page => $label) {
        $shared = $page === 'shared';
        foreach (page_fields(template_document($shared ? 'index.html' : $page),$shared) as $key=>$field) {
            unset($field['node'],$field['attribute']);
            $field['key'] = $key;
            $field['current'] = $state['pages'][$page][$key] ?? $field['value'];
            $result[$page][] = $field;
        }
    }
    return $result;
}

function save_page_fields(array $state, string $page, array $values): array {
    $shared = $page === 'shared';
    $fields = page_fields(template_document($shared ? 'index.html' : $page),$shared);
    $images = array_fill_keys(array_column(array_filter($state['photos'],fn($p)=>!$p['deleted']),'src'),true);
    foreach ($values as $key=>$value) {
        if (!isset($fields[$key]) || !is_string($value) || strlen($value)>20000) fail(422,'Проверьте поля страницы.');
        $field = $fields[$key];
        if ($value === $field['value']) { unset($state['pages'][$page][$key]); continue; }
        if ($field['type']==='image' || $field['type']==='cover') {
            if (!isset($images[$value])) fail(422,'Выберите фотографию из галереи.');
        }
        if ($field['type']==='url' && (!filter_var($value,FILTER_VALIDATE_URL) || parse_url($value,PHP_URL_SCHEME)!=='https'))
            fail(422,'Введите ссылку, начинающуюся с https://.');
        $state['pages'][$page][$key] = $value;
    }
    return $state;
}

function apply_page_fields(DOMDocument $dom, string $page, array $state): void {
    $available = array_fill_keys(array_column(array_filter($state['photos'],fn($p)=>!$p['deleted']),'src'),true);
    foreach ([$page,'shared'] as $scope) {
        $values = $state['pages'][$scope] ?? [];
        if (!$values) continue;
        foreach (page_fields($dom,$scope==='shared') as $key=>$field) {
            if (!array_key_exists($key,$values)) continue;
            $value = $values[$key];
            $node = $field['node'];
            if ($field['type']==='image' || $field['type']==='cover') {
                if (!isset($available[$value])) continue;
                if ($field['type']==='cover') $value = BASE_URL.$value;
            }
            if ($field['attribute'] !== null) {
                $node->setAttribute($field['attribute'],$value);
            } else {
                preg_match('/^(\s*).*?(\s*)$/s',$node->nodeValue,$edges);
                $node->nodeValue = ($edges[1]??'').$value.($edges[2]??'');
            }
        }
    }
}
