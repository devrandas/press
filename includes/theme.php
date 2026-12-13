<?php
/**
 * Tema terang / gelap.
 * - Pilihan disimpan per perangkat (localStorage "qhses-theme"), jadi tablet di ruang lantai ingat pilihannya
 *   dan tidak ikut berubah di perangkat lain milik pengguna yang sama.
 * - Belum pernah memilih: ikut pengaturan perangkat (THEME_DEFAULT=auto). Isi THEME_DEFAULT=dark atau
 *   THEME_DEFAULT=light di .env bila ingin tampilan awal tetap.
 * - Cetak dan PDF selalu terang (aturan gelap hanya berlaku di layar).
 */
function theme_default(): string
{
    $d = strtolower((string)env('THEME_DEFAULT', 'auto'));
    return in_array($d, ['dark', 'light'], true) ? $d : 'auto';
}

/** Taruh tepat setelah <link> stylesheet di <head>: memuat theme.css lalu menerapkan tema sebelum halaman tergambar (tanpa kedip). */
function theme_head(): string
{
    $v = (int)@filemtime(__DIR__ . '/../assets/theme.css');
    $def = theme_default();
    return '<link rel="stylesheet" href="assets/theme.css?v=' . $v . '"><script>(function(){'
        . 'var d=document.documentElement,K="qhses-theme",DEF="' . $def . '",mq=window.matchMedia?matchMedia("(prefers-color-scheme: dark)"):null;'
        . 'function get(){try{var v=localStorage.getItem(K);return v==="dark"||v==="light"?v:null}catch(e){return null}}'
        . 'function sys(){return mq&&mq.matches?"dark":"light"}'
        . 'function pick(){return get()||(DEF==="auto"?sys():DEF)}'
        . 'function paint(){var l=d.getAttribute("data-theme")==="dark"?"Ganti ke tampilan terang":"Ganti ke tampilan gelap",b=document.querySelectorAll("[data-theme-toggle]");'
        . 'for(var i=0;i<b.length;i++){b[i].setAttribute("aria-label",l);b[i].setAttribute("title",l)}}'
        . 'function set(t){d.setAttribute("data-theme",t);paint()}'
        . 'set(pick());document.addEventListener("DOMContentLoaded",paint);'
        . 'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("[data-theme-toggle]");if(!b)return;'
        . 'var t=d.getAttribute("data-theme")==="dark"?"light":"dark";try{localStorage.setItem(K,t)}catch(x){}set(t)});'
        . 'if(mq){var f=function(){if(!get()&&DEF==="auto")set(sys())};if(mq.addEventListener)mq.addEventListener("change",f);else if(mq.addListener)mq.addListener(f)}'
        . 'addEventListener("storage",function(e){if(e.key===K)set(pick())});'
        . '})();</script>';
}

/** Tombol ganti tema. Ikon menunjukkan tampilan tujuan (bulan di mode terang, matahari di mode gelap). $mod: '' | 'm' (bilah atas HP) | 'float' (halaman masuk). */
function theme_toggle(string $mod = ''): string
{
    return '<button type="button" class="theme-btn' . ($mod !== '' ? ' ' . $mod : '') . '" data-theme-toggle aria-label="Ganti tampilan terang atau gelap" title="Ganti tampilan terang atau gelap">'
        . '<span class="i-moon">' . icon('moon', 19) . '</span><span class="i-sun">' . icon('sun', 19) . '</span></button>';
}
