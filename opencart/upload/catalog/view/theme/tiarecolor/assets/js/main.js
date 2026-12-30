/* tiarecolor.ua — головна сторінка. Без залежностей. */
(function () {
  'use strict';

  var $ = function (sel, ctx) { return (ctx || document).querySelector(sel); };
  var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };
  var escHtml = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- OpenCart: запити ---------- */
  var OC = window.TC_OC || {};
  var ocUrl = function (route) { return (OC.base || '') + 'index.php?route=' + route; };
  var NO_NET = 'Немає зв’язку із сервером. Перевірте інтернет і спробуйте ще раз.';
  function ocPost(route, data) {
    var body = data instanceof FormData ? data : new URLSearchParams();
    if (!(data instanceof FormData)) {
      Object.keys(data || {}).forEach(function (k) { [].concat(data[k]).forEach(function (v) { body.append(k, v); }); });
    }
    return fetch(route.indexOf('://') > -1 || route.indexOf('index.php') === 0 ? route : ocUrl(route), {
      method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.text(); }).then(function (t) {
      try { return JSON.parse(t); } catch (err) { return { error: { warning: 'Помилка сервера. Спробуйте ще раз.' } }; }
    }, function () { return { error: { warning: NO_NET } }; });
  }
  // strict — сторінка помилки сервера (500, 503) теж вважається збоєм
  function ocGet(url, strict) {
    return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) {
      if (strict && !r.ok) throw new Error('HTTP ' + r.status);
      return r.text();
    });
  }
  // перший текст помилки з відповіді OpenCart ({error: '…'} або {error: {поле: '…'}})
  function ocError(json) {
    if (!json || !json.error) return '';
    if (typeof json.error === 'string') return json.error;
    var out = '';
    (function walk(o) { Object.keys(o).some(function (k) { if (typeof o[k] === 'string') { out = o[k]; return true; } walk(o[k]); return !!out; }); })(json.error);
    return out.replace(/<[^>]+>/g, '');
  }
  var toastEl = null, toastTimer = null;
  function toast(html) {
    if (!toastEl) { toastEl = document.createElement('div'); toastEl.className = 'toast'; toastEl.setAttribute('role', 'status'); document.body.appendChild(toastEl); }
    toastEl.innerHTML = html; toastEl.hidden = false;
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.hidden = true; }, 4000);
  }

  /* ---------- Форми: текст помилки під полем (перевірка в браузері й відповідь сервера {errors: {поле: текст}}) ---------- */
  function fieldBox(f) { return (f.type === 'radio' && f.closest('fieldset')) || f.closest('.field') || f.closest('.check') || f.parentNode; }
  function clearFieldError(f) {
    var w = fieldBox(f);
    if (!w) return;
    w.classList.remove('is-invalid');
    f.removeAttribute('aria-invalid');
    $$('[data-field-error]', w.classList.contains('check') ? w.parentNode : w).forEach(function (n) {
      if (n.getAttribute('data-field-error') !== f.name) return;
      describe(f, n.id, false);
      n.remove();
    });
  }
  // aria-describedby поля: додати або прибрати id підказки, не чіпаючи решти
  function describe(f, id, on) {
    if (!id) return;
    var ids = (f.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (x) { return x && x !== id; });
    if (on) ids.push(id);
    if (ids.length) f.setAttribute('aria-describedby', ids.join(' ')); else f.removeAttribute('aria-describedby');
  }
  var errorId = 0;
  function setFieldError(f, text) {
    clearFieldError(f);
    var w = fieldBox(f), s = document.createElement('span');
    w.classList.add('is-invalid');
    f.setAttribute('aria-invalid', 'true');
    s.className = 'field__error'; s.setAttribute('data-field-error', f.name); s.textContent = text;
    s.id = 'field-error-' + (++errorId);
    describe(f, s.id, true);
    if (w.classList.contains('check')) w.insertAdjacentElement('afterend', s); else w.appendChild(s);
  }
  var MISSING = { email: 'Вкажіть e-mail', password: 'Вкажіть пароль', password2: 'Повторіть пароль', confirm: 'Повторіть пароль', firstname: 'Вкажіть ім’я', lastname: 'Вкажіть прізвище', name: 'Вкажіть ім’я', telephone: 'Вкажіть телефон', phone: 'Вкажіть телефон', city: 'Вкажіть місто', branch: 'Вкажіть відділення', locker: 'Вкажіть поштомат', address: 'Вкажіть адресу', recipient: 'Вкажіть отримувача', message: 'Напишіть повідомлення', agree: 'Потрібна ваша згода', order_id: 'Вкажіть номер замовлення', product: 'Вкажіть товар', model: 'Вкажіть артикул', return_reason_id: 'Оберіть причину повернення' };
  function fieldMessage(f) {
    var v = f.validity;
    if (v.valueMissing) return MISSING[f.name] || (f.type === 'checkbox' ? 'Поставте галочку, щоб продовжити' : 'Заповніть це поле');
    if (v.customError) return f.validationMessage;
    if (v.typeMismatch) return 'Перевірте e-mail: наприклад, name@gmail.com';
    if (v.tooShort) return 'Щонайменше ' + f.minLength + ' символів, зараз ' + f.value.length;
    if (v.rangeOverflow) return 'Не більше ' + f.max;
    if (v.rangeUnderflow) return 'Не менше ' + f.min;
    if (v.badInput || v.stepMismatch) return 'Вкажіть ціле число';
    return f.validationMessage || 'Перевірте це поле';
  }
  function showFirst(f) {
    f.focus({ preventScroll: true });
    f.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
  }
  function clearErrors(form) {
    [].slice.call(form.elements).forEach(function (f) { if (f.getAttribute('aria-invalid')) clearFieldError(f); });
    $$('[data-field-error]', form).forEach(function (n) { n.remove(); });
  }
  // true — усе заповнено; інакше позначає поля й підводить до першого
  function checkForm(form) {
    var first = null;
    clearErrors(form);
    [].slice.call(form.elements).forEach(function (f) {
      if (!f.willValidate || f.disabled || f.type === 'submit' || f.type === 'button') return;
      if (f.validity.valid) { clearFieldError(f); return; }
      if (f.type === 'radio') {
        // одна помилка на групу — у кінці її блоку
        var group = f.closest('fieldset');
        if (group && !$('[data-field-error]', group)) setFieldError(f, fieldMessage(f));
        first = first || f;
        return;
      }
      setFieldError(f, fieldMessage(f));
      first = first || f;
    });
    if (first) showFirst(first);
    return !first;
  }
  // відповідь сервера: errors — під полями; повертає загальну помилку, якщо вона є
  function serverErrors(form, json) {
    var first = null, common = json.error ? ocError(json) : '';
    Object.keys(json.errors || {}).forEach(function (k) {
      var f = [].slice.call(form.elements).filter(function (x) { return (x.name === k || x.name === k + '[]') && !x.disabled && x.type !== 'hidden'; })[0];
      if (f) { setFieldError(f, json.errors[k]); first = first || f; } else common = common || json.errors[k];
    });
    if (first) showFirst(first);
    return common;
  }
  ['input', 'change'].forEach(function (ev) {
    document.addEventListener(ev, function (e) {
      var f = e.target;
      if (f.type === 'radio' && f.closest('fieldset')) f = $('[aria-invalid="true"]', f.closest('fieldset')) || f;
      if (f.getAttribute && f.getAttribute('aria-invalid')) clearFieldError(f);
    });
  });

  /* ---------- Телефон: +38 (067) 254-56-45; іноземний номер — з «+» і кодом країни ---------- */
  function phoneParts(v) {
    var s = v.trim(), d = s.replace(/\D/g, '');
    if (s.charAt(0) === '+' && '38'.indexOf(d.slice(0, 2)) !== 0) return { foreign: true, d: d.slice(0, 15), extra: d.length > 15 };
    if (s.charAt(0) === '+' && d.length < 2) return { foreign: true, d: d };
    // +381, +385, +386… — Сербія, Хорватія, Словенія, а не «+38» і номер. «+38 67 123 45 67» і «+38671234567» (забули нуль) — усе-таки український,
    // а «+386 71 234 567» — ні: код країни відділено після трьох цифр (так само його записує й phoneFormat)
    if (/^\+\s*38[1-9]/.test(s) && !(d.length === 11 && !/^\+\s*38[1-9][\s().-]/.test(s) && /^38(39|50|63|66|67|68|73|75|77|89|9[1-9])/.test(d))) return { foreign: true, d: d.slice(0, 15), extra: d.length > 15 };
    if (d.indexOf('38') === 0) d = d.slice(2); else if (d.indexOf('80') === 0 && d.length > 9) d = d.slice(1);
    d = d.replace(/^0*380?(?=\d{0,9}$)/, function (m) { return m.indexOf('380') > -1 ? '0' : m; }).replace(/^0+/, '0');
    if (d && d.charAt(0) !== '0') d = '0' + d;
    return { foreign: false, d: d.slice(0, 10), extra: d.length > 10 };
  }
  function phoneFormat(v) {
    var p = phoneParts(v), d = p.d;
    if (p.foreign) return '+' + (/^38\d/.test(d) ? d.slice(0, 3) + ' ' + d.slice(3) : d).trim();
    if (!d) return v.trim() === '+38' ? '+38' : '';   // далі може бути і «+380…», і «+381…»
    return '+38 (' + d.slice(0, 3) + (d.length > 3 ? ') ' + d.slice(3, 6) : '') + (d.length > 6 ? '-' + d.slice(6, 8) : '') + (d.length > 8 ? '-' + d.slice(8, 10) : '');
  }
  function phoneField(i) {
    var check = function () {
      var p = phoneParts(i.value), ok = !i.value || (!p.extra && (p.foreign ? p.d.length >= 9 : p.d.length === 10));
      i.setCustomValidity(ok ? '' : p.extra ? 'У номері забагато цифр. Перевірте його' : 'Вкажіть номер повністю: +38 (0XX) XXX-XX-XX');
    };
    if (i.value && !phoneParts(i.value).extra) i.value = phoneFormat(i.value);
    check();
    i.addEventListener('focus', function () { if (!i.value) { i.value = '+38 (0'; setTimeout(function () { if (i.value === '+38 (0') try { i.setSelectionRange(6, 6); } catch (err) { /* */ } }, 0); } });
    i.addEventListener('blur', function () { if (phoneParts(i.value).d.length < 2) i.value = ''; check(); });
    i.addEventListener('input', function (e) {
      var v = i.value, pos = i.selectionStart, after = v.slice(pos).replace(/\D/g, '').length;
      var out = phoneFormat(v), del = e.inputType && e.inputType.indexOf('delete') === 0;
      // вставлено номер із зайвою цифрою (або далі правлять такий) — лишаємо як є, перевірка попросить виправити; під час набору зайве не вводиться
      if (phoneParts(v).extra && !/^insert(Composition)?Text$/.test(e.inputType || '')) { check(); return; }
      if (del && /^\+?3?8?\s*\(?0?$/.test(v)) out = v.length > 1 && /0$/.test(v) ? v : '';
      if (out !== v) {
        i.value = out;
        // курсор лишається на тому самому місці, навіть якщо правили середину номера
        for (var k = out.length, n = 0; k > 0 && n < after; k--) if (/\d/.test(out.charAt(k - 1))) n++;
        try { i.setSelectionRange(k, k); } catch (err) { /* */ }
      }
      check();
    });
  }
  setTimeout(function () { $$('[data-phone]').forEach(phoneField); }, 0);

  /* ---------- «Показати пароль» ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-eye]');
    if (!b) return;
    var i = $('input', b.parentNode), on = i.type === 'password';
    i.type = on ? 'text' : 'password';
    b.setAttribute('aria-pressed', String(on));
    b.setAttribute('aria-label', on ? 'Приховати пароль' : 'Показати пароль');
    i.focus({ preventScroll: true });
  });

  /* ---------- Плавна прокрутка колесом (Lenis) ----------
     Лише для миші/тачпада і без «зменшення руху». На тачах — нативна прокрутка.
     Внутрішні прокручувані блоки (меню, модалки, списки) Lenis не чіпає. */
  var lenis = null;
  if (window.Lenis && !reduceMotion && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    lenis = new window.Lenis({
      autoRaf: true, lerp: 0.11, allowNestedScroll: true, stopInertiaOnNavigate: true,
      prevent: function (node) { return node.matches('dialog, [data-drawer], [data-minicart], [data-mega], .select__panel, .filters'); }
    });
    var syncScrollLock = function () {
      var locked = document.documentElement.classList.contains('has-modal') || document.body.classList.contains('is-locked');
      if (locked) lenis.stop(); else lenis.start();
    };
    new MutationObserver(syncScrollLock).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    new MutationObserver(syncScrollLock).observe(document.body, { attributes: true, attributeFilter: ['class'] });
  }
  function scrollToY(y) {
    if (lenis) lenis.scrollTo(y);
    else window.scrollTo({ top: y, behavior: reduceMotion ? 'auto' : 'smooth' });
  }

  /* ---------- Overlay / scroll lock ---------- */
  var overlay = $('[data-overlay]');
  var openLayer = null; // 'mega' | 'drawer'

  function showOverlay(kind) {
    if (kind !== 'search') searchClose();   // каталог, меню, фільтр чи кошик відкрились — підказки пошуку ховаються
    overlay.hidden = false;
    overlay.classList.toggle('is-drawer', kind === 'drawer');
    overlay.classList.toggle('is-cart', kind === 'cart');
    document.body.classList.add('is-locked');
    openLayer = kind;
  }
  function hideOverlay() {
    overlay.hidden = true;
    overlay.classList.remove('is-drawer', 'is-cart');
    document.body.classList.remove('is-locked');
    openLayer = null;
  }

  /* ---------- Mega menu ---------- */
  var megaCur = null;   // кнопка відкритої панелі
  function megaPanel(b) { return document.getElementById(b.getAttribute('aria-controls')); }
  function megaHide(b) {
    b.setAttribute('aria-expanded', 'false');
    var p = megaPanel(b);
    if (p) p.hidden = true;
  }

  function setMega(open, btn) {
    if (!open) {
      if (!megaCur) return;
      megaHide(megaCur);
      megaCur = null;
      if (openLayer === 'mega') hideOverlay();
      return;
    }
    var panel = btn && megaPanel(btn);
    if (!panel) return;
    if (megaCur && megaCur !== btn) megaHide(megaCur);
    btn.setAttribute('aria-expanded', 'true');
    panel.hidden = false;
    megaCur = btn;
    closeDrawer();
    showOverlay('mega');
  }
  var megaHovered = 0;  // панель щойно відкрилась наведенням — клік, що йде слідом, її не закриває
  $$('[data-mega-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (megaCur === b && Date.now() - megaHovered < 500) return;
      setMega(megaCur !== b, b);
    });
    // коли одна панель уже відкрита — наведення на інший пункт перемикає її, на звичайне випадне меню — закриває
    b.addEventListener('mouseenter', function () { if (megaCur && megaCur !== b) { setMega(true, b); megaHovered = Date.now(); } });
  });
  $$('.nav__item--dropdown').forEach(function (li) {
    li.addEventListener('mouseenter', function () { if (megaCur) setMega(false); });
  });
  // банер «Підбір за типом волосся» в меню каталогу: відкриває меню «Готові рішення» — там список типів
  $$('[data-mega-open]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var b = $('[data-mega-toggle][aria-controls="' + a.getAttribute('data-mega-open') + '"]');
      if (!b || !b.getClientRects().length || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      setMega(true, b);
      var first = $('.mega__body a', megaPanel(b));
      if (first) first.focus({ preventScroll: true });
    });
  });

  /* ---------- Drawer ---------- */
  var drawer = $('[data-drawer]');
  var drawerOpenBtn = $('[data-drawer-open]');
  var lastFocus = null;

  function openDrawer() {
    if (!drawer) return;
    setMega(false);
    lastFocus = document.activeElement;
    drawer.hidden = false;
    drawerOpenBtn && drawerOpenBtn.setAttribute('aria-expanded', 'true');
    showOverlay('drawer');
    var first = $('.drawer__close', drawer);
    first && first.focus();
  }
  function closeDrawer() {
    if (!drawer || drawer.hidden) return;
    searchClose();
    drawer.hidden = true;
    resetDrawerPanels();
    drawerOpenBtn && drawerOpenBtn.setAttribute('aria-expanded', 'false');
    if (openLayer === 'drawer') hideOverlay();
    lastFocus && lastFocus.focus && lastFocus.focus();
  }
  // пункт сторінки, на якій ви зараз, у меню — жирним рожевим
  if (drawer) {
    var here = (location.origin + location.pathname).replace(/\/$/, '') + location.search;
    $$('a[href]', drawer).forEach(function (a) {
      if (a.href.replace(/#.*$/, '').replace(/\/$/, '') !== here) return;
      a.classList.add('is-current');
      a.setAttribute('aria-current', 'page');
    });
    // натиснутий пункт лишається рожевим, доки відкривається сторінка
    var untap = function () { $$('.is-tapped', drawer).forEach(function (a) { a.classList.remove('is-tapped'); }); };
    drawer.addEventListener('click', function (e) {
      var a = e.target.closest('a[href]');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
      untap();
      a.classList.add('is-tapped');
    });
    // повернулися кнопкою «Назад»: браузер показує сторінку такою, як її лишили, — меню має бути закрите
    window.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      untap();
      closeDrawer();
    });
  }
  // стрілка «назад» біля хлібних крихт на телефоні й планшеті: на попередню сторінку, а якщо прийшли не з сайту — у розділ вище
  $$('.breadcrumbs').forEach(function (nav) {
    var links = $$('a[href]', nav);
    if (!links.length) return;
    var back = document.createElement('a');
    back.className = 'breadcrumbs__back';
    back.href = links[links.length - 1].href;
    back.setAttribute('aria-label', 'Назад');
    back.innerHTML = '<svg class="icon" viewBox="0 0 20 14" aria-hidden="true"><path d="M19 7H1m6-6L1 7l6 6"/></svg>';
    back.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || history.length < 2 || document.referrer.indexOf(location.origin + '/') !== 0) return;
      e.preventDefault();
      history.back();
    });
    nav.insertBefore(back, nav.firstChild);
  });
  drawerOpenBtn && drawerOpenBtn.addEventListener('click', openDrawer);
  $$('[data-drawer-close]').forEach(function (b) { b.addEventListener('click', closeDrawer); });

  // другий рівень бургера: панель виїжджає поверх основного списку
  function resetDrawerPanels() {
    $$('[data-drawer-panel]').forEach(function (p) { p.classList.remove('is-open'); p.setAttribute('inert', ''); });
    $$('[data-drawer-sub]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    drawer && drawer.classList.remove('has-sub');
  }
  $$('[data-drawer-sub]').forEach(function (b) {
    b.addEventListener('click', function () {
      var panel = document.getElementById(b.getAttribute('aria-controls'));
      if (!panel) return;
      drawer.scrollTop = 0;
      drawer.classList.add('has-sub');
      panel.scrollTop = 0;
      panel.removeAttribute('inert');
      panel.classList.add('is-open');
      b.setAttribute('aria-expanded', 'true');
      var back = $('[data-drawer-back]', panel);
      back && back.focus({ preventScroll: true });
    });
  });
  $$('[data-drawer-back]').forEach(function (back) {
    back.addEventListener('click', function () {
      var panel = back.closest('[data-drawer-panel]');
      var opener = $('[aria-controls="' + panel.id + '"]', drawer);
      panel.classList.remove('is-open');
      panel.setAttribute('inert', '');
      drawer.classList.remove('has-sub');
      if (opener) { opener.setAttribute('aria-expanded', 'false'); opener.focus({ preventScroll: true }); }
    });
  });

  overlay && overlay.addEventListener('click', function () { setMega(false); closeDrawer(); closeMini(); searchClose(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { setMega(false); closeDrawer(); closeMini(); }
  });
  window.addEventListener('resize', function () {
    if (window.innerWidth < 1024 && openLayer === 'mega') setMega(false);
  });

  /* ---------- Пошук на планшеті/мобільному ---------- */
  var searchToggle = $('[data-search-toggle]');
  var headerSearch = $('.header__search');
  if (searchToggle && headerSearch) {
    searchToggle.setAttribute('aria-expanded', 'false');
    var setSearch = function (open) {
      headerSearch.classList.toggle('is-open', open);
      searchToggle.setAttribute('aria-expanded', String(open));
      if (open) $('.search__input', headerSearch).focus();
    };
    searchToggle.addEventListener('click', function (e) {
      e.preventDefault();
      setSearch(!headerSearch.classList.contains('is-open'));
    });
    // клік будь-де поза полем пошуку його закриває
    document.addEventListener('click', function (e) {
      if (!headerSearch.classList.contains('is-open')) return;
      if (headerSearch.contains(e.target) || searchToggle.contains(e.target)) return;
      setSearch(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' || !headerSearch.classList.contains('is-open')) return;
      setSearch(false);
      searchToggle.focus();
    });
  }

  /* ---------- Розумний пошук: вікно підказок ----------
     Вікно приходить готовим із сервера (extension/tiarecolor/search/suggest): запити, розділи, бренди, сторінки, товари з цінами. Тут — набір із
     паузою, клавіатура, історія запитів (лише в цьому браузері), «у кошик» просто з підказок і статистика «що шукають» для адмінки. */
  var SEARCH_KEY = 'tc_search';
  var searchSeen = {};   // відповіді сервера за введеним текстом
  var searchClose = function () {};
  // як кодує адреси сам магазин: інакше сторінка результатів відкривається через зайве перенаправлення
  function searchCode(q) { return encodeURIComponent(q).replace(/[!'()*]/g, function (c) { return '%' + c.charCodeAt(0).toString(16).toUpperCase(); }); }
  function searchHistory() {
    try {
      var l = JSON.parse(localStorage.getItem(SEARCH_KEY));
      return Array.isArray(l) ? l.filter(function (q) { return typeof q === 'string' && q; }).slice(0, 8) : [];
    } catch (err) { return []; }
  }
  function searchHistorySet(l) { try { localStorage.setItem(SEARCH_KEY, JSON.stringify(l.slice(0, 8))); } catch (err) { /* приватний режим */ } }
  function searchRemember(q) {
    q = String(q || '').trim().slice(0, 80);
    if (q.length < 2) return;
    searchHistorySet([q].concat(searchHistory().filter(function (x) { return x.toLowerCase() !== q.toLowerCase(); })));
  }
  // click: 0 — нічого не знайшли, 1 — відкрили товар, розділ чи сторінку або поклали в кошик, 2 — відкрили сторінку результатів (сам пошук порахує вона)
  function searchLog(q, click) {
    if (!q) return;
    var body = new URLSearchParams({ search: q, click: click || 0 });
    if (navigator.sendBeacon && navigator.sendBeacon(ocUrl('extension/tiarecolor/search/log'), body)) return;
    fetch(ocUrl('extension/tiarecolor/search/log'), { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
  }

  $$('form.search').forEach(function (form, n) {
    var input = $('input[name="search"]', form);
    if (!input || !window.TC_OC) return;
    var drawerMode = form.classList.contains('drawer__search');   // у бургер-меню вікно стоїть замість пунктів меню
    var shade = form.classList.contains('header__search');        // у шапці сторінка за вікном темнішає, як у каталозі
    var box = document.createElement('div');
    var timer = null, slow = null, zero = null, ctrl = null;
    var active = -1, typed = input.value, focused = 0, quiet = false, logged = {};

    box.className = 'search-panel' + (drawerMode ? ' search-panel--flow' : '');
    box.id = 'search-panel-' + (n + 1);
    box.hidden = true;
    box.setAttribute('role', 'dialog');   // усередині звичайні посилання й кнопки, тому не listbox
    box.setAttribute('aria-label', 'Підказки пошуку');
    box.setAttribute('data-lenis-prevent', '');
    if (drawerMode) form.closest('.drawer__head').insertAdjacentElement('afterend', box); else form.appendChild(box);
    // для екранних читачів: скільки знайдено
    var say = document.createElement('span'), saying = null;
    say.className = 'visually-hidden';
    say.setAttribute('role', 'status');
    form.appendChild(say);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-haspopup', 'dialog');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', box.id);
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('autocapitalize', 'off');
    input.setAttribute('spellcheck', 'false');
    input.setAttribute('enterkeyhint', 'search');

    function options() { return $$('[data-search-option]', box); }
    function text() { return typed.replace(/\s+/g, ' ').replace(/^ /, '').slice(0, 80); }
    function action(q) { return form.action.replace(/[?#].*$/, '') + '?search=' + searchCode(q); }

    // висота — до низу екрана або до клавіатури телефона
    function fit() {
      if (box.hidden || drawerMode) return;
      var vv = window.visualViewport;
      var bottom = vv ? vv.offsetTop + vv.height : window.innerHeight;
      box.style.maxHeight = Math.max(160, Math.floor(bottom - box.getBoundingClientRect().top - 12)) + 'px';
    }
    function open() {
      if (!box.hidden) { fit(); return; }
      searchClose();
      box.hidden = false;
      form.classList.add('has-panel');
      input.setAttribute('aria-expanded', 'true');
      if (drawerMode) drawer.classList.add('is-searching');
      if (shade) { setMega(false); showOverlay('search'); }
      searchClose = close;
      fit();
    }
    // зупинити запит, що ще йде: вікно закрили або вже відкривається інша сторінка
    function stop() {
      clearTimeout(timer); clearTimeout(slow); clearTimeout(zero); clearTimeout(saying);
      if (ctrl) { ctrl.abort(); ctrl = null; }
    }
    function close() {
      stop();
      say.textContent = '';
      form.classList.remove('is-loading');
      setActive(-1);
      if (box.hidden) return;
      box.hidden = true;
      form.classList.remove('has-panel');
      input.setAttribute('aria-expanded', 'false');
      if (drawerMode) drawer.classList.remove('is-searching');
      if (openLayer === 'search') hideOverlay();
      searchClose = function () {};
    }

    function setActive(i, scroll) {
      var list = options(), old = $('.is-active[data-search-option]', box);
      old && old.classList.remove('is-active');
      active = i;
      if (i < 0 || !list[i]) {
        active = -1;
        input.removeAttribute('aria-activedescendant');
        if (input.value !== typed) input.value = typed;
        return;
      }
      list[i].classList.add('is-active');
      input.setAttribute('aria-activedescendant', list[i].id);
      // вибраний готовий запит видно в полі, його можна доповнити
      input.value = list[i].getAttribute('data-search-text') || typed;
      if (scroll) list[i].scrollIntoView({ block: 'nearest' });
    }

    function historyHtml() {
      var l = searchHistory().slice(0, 5);
      if (!l.length) return '';
      return '<div class="sp__group" role="group" aria-label="Ви шукали"><div class="sp__title">Ви шукали<button class="sp__clear" type="button" data-search-clear>Очистити</button></div>' + l.map(function (q) {
        return '<div class="sp__row"><a class="sp__line sp__line--idea" data-search-option href="' + escHtml(action(q)) + '" data-search-text="' + escHtml(q) + '"><svg class="icon sp__clock" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M8 4.4V8l2.4 1.6"/></svg><span>' + escHtml(q) + '</span></a>'
          + '<button class="sp__x" type="button" data-search-forget="' + escHtml(q) + '" aria-label="Прибрати «' + escHtml(q) + '» з історії"><svg class="icon icon--x-small" aria-hidden="true"><use href="#i-x-small"></use></svg></button></div>';
      }).join('') + '</div>';
    }

    function show(html, q) {
      form.classList.remove('is-loading');
      clearTimeout(slow);
      box.innerHTML = html;
      active = -1;
      input.removeAttribute('aria-activedescendant');
      if (q === '') { var root = $('.sp', box); root && root.insertAdjacentHTML('afterbegin', historyHtml()); }
      options().forEach(function (o, i) { o.id = box.id + '-' + i; });
      box.scrollTop = 0;
      if (!options().length && !$('.sp__note', box)) { close(); return; }
      open();
      var sp = $('.sp', box), total = sp ? +sp.getAttribute('data-total') : 0, note = $('.sp__note', box);
      clearTimeout(saying);
      saying = setTimeout(function () {
        say.textContent = q === '' ? '' : (note ? note.textContent + ' ' : '') + (total > 0 ? 'Знайдено товарів: ' + total + '. Підказки — стрілками вгору й вниз.' : '');
      }, 700);
      // так і не знайшли: через дві секунди без змін — у статистику
      clearTimeout(zero);
      if (q.length > 2 && sp && total === 0 && !$('.sp__cols', sp) && !logged[q]) zero = setTimeout(function () { logged[q] = true; searchLog(q, 0); }, 2000);
    }

    function load(now) {
      var q = text();
      clearTimeout(timer);
      if (q.trim() === '') q = '';
      if (searchSeen[q]) { if (ctrl) { ctrl.abort(); ctrl = null; } show(searchSeen[q], q); return; }
      timer = setTimeout(function () {
        if (ctrl) ctrl.abort();
        ctrl = window.AbortController ? new AbortController() : null;
        var mine = ctrl;
        clearTimeout(slow);
        slow = setTimeout(function () { form.classList.add('is-loading'); }, 250);
        fetch(ocUrl('extension/tiarecolor/search/suggest&search=' + searchCode(q)), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: mine ? mine.signal : undefined }).then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.text();
        }).then(function (html) {
          if (html.indexOf('class="sp"') < 0) throw new Error('panel');
          searchSeen[q] = html;
          if (mine === ctrl && q === (text().trim() === '' ? '' : text()) && (document.activeElement === input || box.contains(document.activeElement))) show(html, q);
        }).catch(function (err) {
          if (err && err.name === 'AbortError') return;
          clearTimeout(slow);
          form.classList.remove('is-loading');
          // підказки — лише допомога: пошук за Enter працює й без них
          if (mine === ctrl && q !== '') show('<div class="sp" data-total="-1"><p class="sp__note">Підказки зараз недоступні. Натисніть Enter — покажемо результати.</p></div>', q);
        });
      }, now ? 0 : 170);
    }

    function go(o, e) {
      var sp = $('.sp', box);
      var save = o.getAttribute('data-search-text') || (sp && sp.getAttribute('data-save')) || '';
      searchRemember(save);
      if (o.hasAttribute('data-search-text')) searchLog(save, 2);
      else if (o.classList.contains('sp__all')) searchLog(text().trim(), 2);
      else searchLog(save || text().trim(), 1);
      // з клавіатури: Ctrl + Enter — у новій вкладці
      if (e && e.type === 'keydown') { if (e.ctrlKey || e.metaKey) window.open(o.href, '_blank', 'noopener'); else { stop(); location.href = o.href; } }
    }

    input.addEventListener('focus', function () { focused = Date.now(); if (box.hidden && !quiet) { typed = input.value; load(true); } });
    input.addEventListener('click', function () { if (box.hidden && Date.now() - focused > 500) { typed = input.value; load(true); } });
    input.addEventListener('input', function () { typed = input.value; setActive(-1); if (!quiet) load(); });
    input.addEventListener('keydown', function (e) {
      if (e.isComposing) return;
      var list = options();
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (box.hidden) { load(true); return; }
        if (!list.length) return;
        var next = active + (e.key === 'ArrowDown' ? 1 : -1);
        setActive(next >= list.length ? -1 : (next < -1 ? list.length - 1 : next), true);
      } else if (e.key === 'Enter' && active > -1 && list[active] && !box.hidden) {
        e.preventDefault();
        go(list[active], e);
      }
    });
    // Esc: перше натискання закриває підказки (де б не стояв курсор), друге — саме поле на телефоні чи бургер-меню
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' || e.isComposing) return;
      // друге натискання: браузер сам стирає введене — вікно через це не відкривається знову
      if (box.hidden) { quiet = true; setTimeout(function () { quiet = false; }, 0); return; }
      e.preventDefault(); e.stopPropagation();
      close();
      if (document.activeElement !== input) { quiet = true; input.focus({ preventScroll: true }); quiet = false; }
    }, true);
    form.addEventListener('submit', function (e) {
      var q = input.value.replace(/\s+/g, ' ').trim();
      if (!q) { e.preventDefault(); input.focus(); return; }
      if ($('input[name="route"]', form)) return;
      e.preventDefault();
      stop();
      form.classList.add('is-loading');
      location.href = action(q);
    });

    box.addEventListener('mousedown', function (e) { if (!e.target.closest('a, button')) e.preventDefault(); });   // клік між рядками не забирає курсор із поля
    box.addEventListener('mousemove', function () { if (active > -1) setActive(-1); });
    box.addEventListener('focusin', function () { if (active > -1) setActive(-1); });
    // гортають підказки на телефоні — клавіатура ховається й не закриває їх
    box.addEventListener('touchmove', function () { if (document.activeElement === input) input.blur(); }, { passive: true });
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (b) {
        e.preventDefault(); e.stopPropagation();
        if (b.hasAttribute('data-search-clear')) searchHistorySet([]);
        if (b.hasAttribute('data-search-forget')) { var f = b.getAttribute('data-search-forget'); searchHistorySet(searchHistory().filter(function (x) { return x !== f; })); }
        if (b.hasAttribute('data-search-clear') || b.hasAttribute('data-search-forget')) { input.focus({ preventScroll: true }); if (searchSeen['']) show(searchSeen[''], ''); return; }
        if (b.hasAttribute('data-search-buy')) buy(b);
        return;
      }
      var o = e.target.closest('[data-search-option]');
      if (o) go(o);
    });
    function buy(b) {
      if (b.classList.contains('is-loading')) return;
      var id = b.getAttribute('data-search-buy');
      b.classList.add('is-loading');
      addToCart({ product_id: id, qty: 1 }, true).then(function (ok) {
        b.classList.remove('is-loading');
        if (!ok) return;
        b.classList.add('is-added');
        setTimeout(function () { b.classList.remove('is-added'); }, 1600);
        searchLog($('.sp', box).getAttribute('data-save') || text().trim(), 1);
        // товар має з'явитися і в самому замовленні: у кошику сторінка відкривається знову, на оформленні оновлюються склад і суми, введене в полях лишається
        if (document.body.classList.contains('page-cart')) { location.reload(); return; }
        if ($('[data-checkout]')) refreshCheckout('keep');
        renderMini(id);
        toast('Товар додано в кошик');
      });
    }

    // клік чи Tab поза пошуком закриває вікно
    document.addEventListener('pointerdown', function (e) {
      if (box.hidden || form.contains(e.target) || box.contains(e.target)) return;
      close();
    });
    [form, box].forEach(function (el) {
      el.addEventListener('focusout', function (e) {
        if (!box.hidden && e.relatedTarget && !form.contains(e.relatedTarget) && !box.contains(e.relatedTarget)) close();
      });
    });
    window.addEventListener('resize', fit);
    if (window.visualViewport) { visualViewport.addEventListener('resize', fit); visualViewport.addEventListener('scroll', fit); }
    window.addEventListener('pageshow', function (e) { if (e.persisted) { close(); form.classList.remove('is-loading'); } });
  });
  // сторінка результатів: запит, за яким щось знайдено, — в історію
  (function () {
    var page = $('[data-search-query]');
    if (page) searchRemember(page.getAttribute('data-search-query'));
  })();

  /* ---------- Slider (scroll-snap + стрілки + точки) ---------- */
  /* ---------- Перетягування мишею (grab) ---------- */
  // Тач і тачпад прокручують стрічки нативно; тут — тягання мишею з інерцією та доводкою до картки.
  function snapPoints(track) {
    var tr = track.getBoundingClientRect();
    var pad = parseFloat(getComputedStyle(track).scrollPaddingLeft) || 0;
    var max = track.scrollWidth - track.clientWidth;
    return Array.prototype.map.call(track.children, function (c) {
      return Math.max(0, Math.min(max, c.getBoundingClientRect().left - tr.left + track.scrollLeft - pad));
    });
  }
  function initGrab(track, hooks) {
    hooks = hooks || {};
    var st = null, suppress = false, freeTimer = 0;
    function scrollable() { return track.scrollWidth > track.clientWidth + 1; }
    function refresh() { track.classList.toggle('is-grab', scrollable()); }
    function unfree(delay) {
      clearTimeout(freeTimer);
      freeTimer = setTimeout(function () { if (!st) track.classList.remove('is-free'); }, delay);
    }

    track.addEventListener('dragstart', function (e) { e.preventDefault(); });
    track.addEventListener('pointerdown', function (e) {
      if (e.pointerType !== 'mouse' || e.button !== 0 || !scrollable()) return;
      if (e.target.closest('input, select, textarea')) return;
      hooks.start && hooks.start();
      st = {
        id: e.pointerId, x: e.clientX, left: track.scrollLeft, moved: false, v: 0, lx: e.clientX, lt: e.timeStamp,
        snap: getComputedStyle(track).scrollSnapType.indexOf('none') === -1
      };
    });
    window.addEventListener('pointermove', function (e) {
      if (!st || e.pointerId !== st.id) return;
      if (!st.moved) {
        if (Math.abs(e.clientX - st.x) < 6) return;
        st.moved = true;
        st.x = e.clientX; st.left = track.scrollLeft; st.lx = e.clientX; st.lt = e.timeStamp;
        clearTimeout(freeTimer);
        track.classList.add('is-dragging', 'is-free');
      }
      track.scrollLeft = st.left - (e.clientX - st.x);
      var dt = e.timeStamp - st.lt;
      if (dt > 0) {
        st.v = 0.7 * ((e.clientX - st.lx) / dt) + 0.3 * st.v;
        st.lx = e.clientX; st.lt = e.timeStamp;
      }
    });
    function end(e) {
      if (!st || e.pointerId !== st.id) return;
      var s = st; st = null;
      if (!s.moved) { hooks.end && hooks.end(); return; }
      track.classList.remove('is-dragging');
      suppress = true;
      setTimeout(function () { suppress = false; }, 0);

      var max = track.scrollWidth - track.clientWidth;
      var cur = track.scrollLeft;
      var v = e.timeStamp - s.lt > 100 ? 0 : s.v;       // px/мс; миша зупинилась — інерції немає
      var x = cur - v * 220;                             // куди «докотиться» за інерцією
      if (s.snap) {
        var pts = snapPoints(track), best = pts[0];
        pts.forEach(function (p) { if (Math.abs(p - x) < Math.abs(best - x)) best = p; });
        // помітно потягнули, а доводка повертає назад — гортаємо на сусідню картку в бік руху
        var moved = cur - s.left;
        if (Math.abs(moved) > 40 && Math.abs(best - s.left) < 2) {
          var dir = moved > 0 ? 1 : -1, cand = null;
          pts.forEach(function (p) {
            if ((p - s.left) * dir > 2 && (cand === null || Math.abs(p - s.left) < Math.abs(cand - s.left))) cand = p;
          });
          if (cand !== null) best = cand;
        }
        x = best;
      }
      x = Math.max(0, Math.min(max, x));
      hooks.end && hooks.end();
      if (Math.abs(x - cur) < 1) { unfree(0); return; }
      track.scrollTo({ left: x, behavior: reduceMotion ? 'auto' : 'smooth' });
      unfree(400);
    }
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
    // після перетягування клік по картці/посиланню не спрацьовує
    track.addEventListener('click', function (e) {
      if (suppress) { e.preventDefault(); e.stopPropagation(); suppress = false; }
    }, true);
    // знімаємо «вільний» режим, коли доводка закінчилась
    track.addEventListener('scroll', function () {
      if (!st && track.classList.contains('is-free')) unfree(140);
    }, { passive: true });

    refresh();
    window.addEventListener('resize', refresh);
    window.addEventListener('load', refresh);
    return { refresh: refresh };
  }

  /* ---------- Слайдер (зациклений) ---------- */
  // Нативна прокрутка зі scroll-snap. Для нескінченності з обох боків додаються копії карток;
  // коли прокрутка зупиняється, позиція непомітно переноситься на ту саму картку в «оригінальному» наборі.
  function initSlider(root, opts) {
    opts = opts || {};
    var track = $(opts.track || '[data-slider-track]', root);
    var prev = $(opts.prev || '[data-slider-prev]', root);
    var next = $(opts.next || '[data-slider-next]', root);
    var dotsWrap = $(opts.dots || '[data-slider-dots]', root);
    if (!track || !track.children.length) return null;

    var items = Array.prototype.slice.call(track.children);
    var N = items.length;
    var loop = false, perPage = 1, pages = 1, dots = [];
    var target = null, busy = false, idle = 0, raf = 0, lastW = 0;

    function css() { return getComputedStyle(track); }
    function gap() { return parseFloat(css().columnGap) || 0; }
    function pad() { return parseFloat(css().scrollPaddingLeft) || 0; }
    function stepW() { return items[0].getBoundingClientRect().width + gap(); }
    function period() { return N * stepW(); }
    function maxScroll() { return Math.max(0, track.scrollWidth - track.clientWidth); }
    // позиція прокрутки, за якої перша оригінальна картка стоїть на своєму місці
    function base() { return items[0].getBoundingClientRect().left - track.getBoundingClientRect().left + track.scrollLeft - pad(); }
    function vIndex() { return Math.round((track.scrollLeft - base()) / stepW()); }
    function mod(i) { return ((i % N) + N) % N; }
    function setLeft(x) {
      track.style.scrollBehavior = 'auto';
      track.scrollLeft = x;
      track.style.scrollBehavior = '';
    }

    function makeClone(el) {
      var c = el.cloneNode(true);
      c.setAttribute('data-clone', '');
      c.setAttribute('aria-hidden', 'true');
      c.removeAttribute('id');
      $$('[id]', c).forEach(function (n) { n.removeAttribute('id'); });
      $$('a, button, input, select, textarea, [tabindex]', c).forEach(function (n) { n.setAttribute('tabindex', '-1'); });
      $$('h1', c).forEach(function (h) {           // h1 на сторінці має бути один
        var h2 = document.createElement('h2');
        h2.className = h.className;
        h2.innerHTML = h.innerHTML;
        h.parentNode.replaceChild(h2, h);
      });
      return c;
    }
    function build() {
      $$('[data-clone]', track).forEach(function (c) { c.parentNode.removeChild(c); });
      perPage = opts.full ? 1 : Math.max(1, Math.floor((track.clientWidth - gap()) / stepW()));
      loop = N > perPage;
      if (loop) {
        // копій стільки, щоб у будь-який бік вистачило прокрутки щонайменше на екран
        var copies = Math.max(1, Math.ceil((track.clientWidth * 1.5 - 3 * pad()) / period()));
        var before = document.createDocumentFragment(), after = document.createDocumentFragment();
        for (var k = 0; k < copies; k++) {
          items.forEach(function (el) { before.appendChild(makeClone(el)); after.appendChild(makeClone(el)); });
        }
        track.insertBefore(before, track.firstChild);
        track.appendChild(after);
      }
      pages = loop ? Math.ceil(N / perPage) : 1;
      root.classList.toggle('is-static', !loop);
    }
    // переносить позицію на еквівалентну ближче до середини стрічки; повертає зсув у періодах
    function normalize() {
      if (!loop) return 0;
      var p = period(), a = (maxScroll() - p) / 2, x = track.scrollLeft, s = 0;
      while (x + s * p < a) s++;
      while (x + s * p >= a + p) s--;
      if (s) setLeft(x + s * p);
      return s;
    }
    function from() {
      var s = normalize();
      if (target !== null) target += s * N;
      return target !== null ? target : vIndex();
    }
    function go(k) {
      var sw = stepW(), pageW = perPage * sw, lead = base() + k * sw - track.scrollLeft;
      // багато кліків поспіль: ціль утекла далеко вперед — перескакуємо ближче до неї, щоб не впертися в край стрічки
      if (Math.abs(lead) > pageW * 1.5) {
        setLeft(base() + k * sw - (lead > 0 ? 1 : -1) * pageW);
        k += normalize() * N;
      }
      target = k;
      track.scrollTo({ left: base() + k * sw, behavior: reduceMotion ? 'auto' : 'smooth' });
    }
    function step(dir) { if (loop) go(from() + dir * perPage); }
    function goPage(pg) {
      if (!loop) return;
      var f = from(), k = f - mod(f) + pg * perPage;
      if (k - f > N / 2) k -= N; else if (f - k > N / 2) k += N;
      go(k);
    }
    function page() { return loop ? Math.min(pages - 1, Math.floor(mod(vIndex()) / perPage)) : 0; }

    function buildDots() {
      if (!dotsWrap) return;
      dotsWrap.innerHTML = '';
      dots = [];
      if (pages < 2) return;
      for (var i = 0; i < pages; i++) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'dots__btn';
        b.setAttribute('aria-label', 'Сторінка ' + (i + 1));
        b.addEventListener('click', goPage.bind(null, i));
        dotsWrap.appendChild(b);
        dots.push(b);
      }
    }
    function update() {
      var i = page();
      dots.forEach(function (d, k) {
        d.classList.toggle('is-active', k === i);
        d.setAttribute('aria-current', k === i ? 'true' : 'false');
      });
      if (prev) prev.disabled = !loop;
      if (next) next.disabled = !loop;
      opts.onChange && opts.onChange(i);
    }
    function settle() {
      clearTimeout(idle);
      if (busy) return;
      normalize();
      target = null;
      update();
    }
    // scrollend приходить і тоді, коли анімацію перервав наступний клік, — чекаємо, поки доїдемо до цілі
    function onScrollEnd() {
      if (target !== null && Math.abs(track.scrollLeft - (base() + target * stepW())) > 1) return;
      settle();
    }
    function rebuild(real) {
      lastW = track.clientWidth;
      build();
      setLeft(loop ? base() + real * stepW() : 0);
      target = null;
      buildDots();
      update();
    }

    prev && prev.addEventListener('click', function () { step(-1); });
    next && next.addEventListener('click', function () { step(1); });

    track.addEventListener('scroll', function () {
      cancelAnimationFrame(raf);
      raf = requestAnimationFrame(update);
      clearTimeout(idle);
      idle = setTimeout(settle, 150);
    }, { passive: true });
    if ('onscrollend' in window) track.addEventListener('scrollend', onScrollEnd);
    // поки палець на стрічці — позицію не чіпаємо
    track.addEventListener('touchstart', function () { busy = true; clearTimeout(idle); }, { passive: true });
    ['touchend', 'touchcancel'].forEach(function (t) {
      track.addEventListener(t, function () { busy = false; clearTimeout(idle); idle = setTimeout(settle, 150); }, { passive: true });
    });
    initGrab(track, {
      start: function () { busy = true; clearTimeout(idle); normalize(); target = null; },
      end: function () { busy = false; clearTimeout(idle); idle = setTimeout(settle, 150); }
    });

    var rs = 0;
    function onResize() {
      clearTimeout(rs);
      rs = setTimeout(function () {
        if (track.clientWidth === lastW) return;
        rebuild(loop ? mod(vIndex()) : 0);
      }, 150);
    }
    window.addEventListener('resize', onResize);
    window.addEventListener('load', onResize);

    /* Автопрокрутка (data-slider-auto): стрічка повільно й безперервно їде справа наліво.
       Зупиняється, поки курсор над стрічкою, фокус усередині, і коли слайдер поза екраном або вкладка неактивна;
       після свайпу, перетягування, стрілок, точок чи горизонтальної прокрутки — пауза 4 с.
       У такого слайдера scroll-snap вимкнений постійно (клас is-auto): інакше при кожному ввімкненні snap
       браузер доводить стрічку до найближчої картки і вона смикається. Стрілки й точки й так ставлять картку рівно.
       При «зменшенні руху» в системі автопрокрутки немає — звичайний слайдер зі snap. */
    if (root.hasAttribute('data-slider-auto') && !reduceMotion) {
      var SPEED = 32;                      // px за секунду
      var hover = false, focus = false, seen = false, holdUntil = 0, last = 0, acc = 0;
      var hold = function () { holdUntil = Date.now() + 4000; };
      var canRun = function () { return loop && seen && !hover && !focus && !busy && !document.hidden && Date.now() > holdUntil && target === null; };
      track.classList.add('is-auto');
      var tick = function (t) {
        requestAnimationFrame(tick);
        var dt = last ? Math.min(50, t - last) : 0;
        last = t;
        if (!canRun()) { acc = 0; return; }
        acc += SPEED * dt / 1000;
        if (acc >= 1) {
          var px = Math.floor(acc);
          acc -= px;
          setLeft(track.scrollLeft + px);
          normalize();
        }
      };
      root.addEventListener('mouseenter', function () { hover = true; });
      root.addEventListener('mouseleave', function () { hover = false; });
      // пауза лише для фокуса з клавіатури (клік мишею теж ставить фокус на стрічку — тоді не зупиняємось назавжди)
      root.addEventListener('focusin', function () { focus = !!$(':focus-visible', root) || track.matches(':focus-visible'); });
      root.addEventListener('focusout', function () { focus = false; });
      track.addEventListener('touchstart', hold, { passive: true });
      track.addEventListener('pointerdown', hold);
      // вертикальне колесо над слайдером — це прокрутка сторінки, стрічку не чіпаємо
      track.addEventListener('wheel', function (e) { if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) hold(); }, { passive: true });
      [prev, next].forEach(function (b) { b && b.addEventListener('click', hold); });
      dotsWrap && dotsWrap.addEventListener('click', hold);
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (en) { seen = en[0].isIntersecting; }, { threshold: 0.25 }).observe(root);
      } else { seen = true; }
      requestAnimationFrame(tick);
    }

    rebuild(0);
    return {
      next: function () { step(1); },
      prev: function () { step(-1); },
      goTo: goPage,
      current: page,
      pages: function () { return pages; }
    };
  }

  $$('[data-slider]').forEach(function (s) { initSlider(s); });

  $$('.insta__grid, .reviews__list, .brands__list, .gallery__thumbs').forEach(function (t) { initGrab(t); });

  /* ---------- Hero ---------- */
  var hero = $('[data-hero]');
  if (hero) {
    var heroApi = initSlider(hero, {
      track: '[data-hero-track]', prev: '[data-hero-prev]', next: '[data-hero-next]', dots: '[data-hero-dots]',
      full: true, loop: true
    });
    // автопрокрутка (пауза при наведенні / фокусі / прихованій вкладці)
    var timer = null;
    var paused = false;
    function tick() {
      if (paused || document.hidden || !heroApi) return;
      heroApi.next();
    }
    if (!reduceMotion) timer = setInterval(tick, 6000);
    hero.addEventListener('mouseenter', function () { paused = true; });
    hero.addEventListener('mouseleave', function () { paused = false; });
    hero.addEventListener('focusin', function () { paused = true; });
    hero.addEventListener('focusout', function () { paused = false; });
    hero.addEventListener('touchstart', function () { paused = true; clearInterval(timer); }, { passive: true });
  }

  /* ---------- Обране й «купити» на картках (OpenCart) ---------- */
  function setFav(btn, on) {
    btn.setAttribute('aria-pressed', String(on));
    btn.setAttribute('aria-label', on ? 'Видалити з обраного' : 'Додати в обране');
  }
  function toggleWishlist(productId, btn) {
    if (!productId) return;
    btn && btn.classList.add('is-loading');
    ocPost('extension/tiarecolor/ajax/wishlist', { product_id: productId }).then(function (json) {
      btn && btn.classList.remove('is-loading');
      if (json.error) { toast(ocError(json)); return; }
      // усі сердечка цього товару на сторінці
      $$('[data-product-id="' + productId + '"] .product-card__fav, .fav-btn[data-product-id="' + productId + '"]').forEach(function (b) { setFav(b, json.active); });
      $$('[data-wishlist-count]').forEach(function (b) { b.hidden = !json.total; b.textContent = json.total; });
      // список каталогу, до якого повернуться кнопкою «Назад», покаже те саме сердечко
      try { var favs = JSON.parse(sessionStorage.getItem('tc_favs') || '{}'); favs[productId] = !!json.active; sessionStorage.setItem('tc_favs', JSON.stringify(favs)); } catch (err) { /* приватний режим */ }
      if (json.message) toast(json.message);
    });
  }
  document.addEventListener('click', function (e) {
    var fav = e.target.closest('.product-card__fav');
    if (fav) {
      var c = fav.closest('[data-product-id]');
      toggleWishlist(c && c.getAttribute('data-product-id'), fav);
      return;
    }
    var buy = e.target.closest('.btn-buy');
    if (buy && !buy.hasAttribute('data-ask-price')) {
      var card = buy.closest('.product-card');
      if (!card) return;
      // товар з опціями (відтінок тощо) — спершу обрати на сторінці товару
      if (card.hasAttribute('data-options')) { location.href = $('.product-card__title a', card).href; return; }
      buy.classList.add('is-loading');
      addToCart(cardItem(card)).then(function (ok) {
        buy.classList.remove('is-loading');
        if (!ok) return;
        buy.classList.add('is-added');
        var label = $('span', buy);
        var old = label.textContent;
        label.textContent = 'додано';
        setTimeout(function () { buy.classList.remove('is-added'); label.textContent = old; }, 1600);
      });
    }
  });

  /* ---------- Картка товару: інший об'єм — на місці (фото, ціна, кнопка «купити»), без переходу на сторінку ---------- */
  function volCard(a) {
    if (!a._card) {
      a._card = ocGet(ocUrl('extension/tiarecolor/ajax/card&product_id=' + a.getAttribute('data-vol'))).then(function (html) {
        var box = document.createElement('div');
        box.innerHTML = html;
        var next = $('.product-card', box), img = next && $('.product-card__img', next);
        if (!img) throw new Error('card');
        img.loading = 'eager';
        // спершу фото, потім заміна: картка не блимає порожнім місцем
        return Promise.race([img.decode ? img.decode().catch(function () {}) : null, new Promise(function (ok) { setTimeout(ok, 1500); })]).then(function () { return next; });
      });
      a._card.catch(function () { a._card = null; });
    }
    return a._card;
  }
  function volLink(e) {
    var a = e.target.closest && e.target.closest('.product-card a.vol[data-vol]');
    return a && !a.closest('[data-fav-grid]') && !(e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) ? a : null;
  }
  document.addEventListener('pointerdown', function (e) { var a = volLink(e); if (a) volCard(a); });
  document.addEventListener('click', function (e) {
    var a = volLink(e);
    if (!a) return;
    e.preventDefault();
    var card = a.closest('.product-card'), byKey = e.detail === 0;
    if (card.classList.contains('is-switching')) return;
    card.classList.add('is-switching');
    card.setAttribute('aria-busy', 'true');
    volCard(a).then(function (next) {
      card.classList.remove('is-switching');
      card.removeAttribute('aria-busy');
      card.replaceWith(next);
      // попередня картка лишається напоготові: повернення до її об'єму — без запиту
      var back = $('.vol[data-vol="' + card.getAttribute('data-product-id') + '"]', next);
      if (back) back._card = Promise.resolve(card);
      if (byKey) { var on = $('.vol.is-active', next); if (on) { on.tabIndex = -1; on.focus({ preventScroll: true }); } }
    }, function () { location.href = a.href; });
  });

  /* ---------- "Читати повністю" ---------- */
  $$('[data-readmore]').forEach(function (box) {
    var btn = document.querySelector('[data-readmore-toggle][aria-controls="' + box.id + '"]');
    if (!btn) return;
    var label = $('[data-readmore-label]', btn);
    box.classList.add('is-collapsed');
    btn.addEventListener('click', function () {
      var expanded = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', String(!expanded));
      box.classList.toggle('is-collapsed', expanded);
      if (label) label.textContent = expanded ? 'Читати повністю' : 'Згорнути';
    });
  });

  /* ---------- Підписка ---------- */
  var sub = $('[data-subscribe]');
  if (sub) {
    sub.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('button', sub), note = $('[data-subscribe-note]', sub), mail = $('input[type="email"]', sub);
      var say = function (text, bad) { note.textContent = text; note.hidden = !text; note.classList.toggle('is-error', !!bad); };
      say('');
      if (!mail.validity.valid) { say(fieldMessage(mail), true); mail.focus(); return; }
      btn.disabled = true;
      ocPost('extension/tiarecolor/ajax/subscribe', new FormData(sub)).then(function (json) {
        btn.disabled = false;
        if (json.error) { say(ocError(json), true); return; }
        sub.classList.add('is-sent');
        sub.reset();
        say(json.message || 'Дякуємо! Ви підписалися на розсилку.');
      });
    });
  }
  /* ==========================================================================
     КАРТКА ТОВАРУ
     ========================================================================== */

  /* ---------- Галерея ---------- */
  $$('[data-gallery]').forEach(function (g) {
    var main = $('[data-gallery-main]', g);
    var thumbs = $$('[data-gallery-thumb]', g);
    function show(btn) {
      if (!main || btn.classList.contains('is-active')) return;
      thumbs.forEach(function (t) { t.classList.remove('is-active'); t.removeAttribute('aria-current'); });
      btn.classList.add('is-active');
      btn.setAttribute('aria-current', 'true');
      main.classList.add('is-fading');
      setTimeout(function () {
        main.src = btn.getAttribute('data-full');
        main.classList.remove('is-fading');
      }, reduceMotion ? 0 : 180);
    }
    thumbs.forEach(function (t) { t.addEventListener('click', function () { show(t); }); });
    function swipe(dx) {
      var row = thumbs.filter(function (t) { return !t.hidden; });
      if (Math.abs(dx) < 40 || !row.length) return;
      var i = row.findIndex(function (t) { return t.classList.contains('is-active'); });
      show(row[(i + (dx < 0 ? 1 : -1) + row.length) % row.length]);
    }
    // перетягування головного фото мишею
    if (main) {
      var mx = null, mid = null;
      main.classList.add('is-swipe');
      main.addEventListener('dragstart', function (e) { e.preventDefault(); });
      main.addEventListener('pointerdown', function (e) {
        if (e.pointerType !== 'mouse' || e.button !== 0) return;
        mx = e.clientX; mid = e.pointerId;
      });
      window.addEventListener('pointerup', function (e) {
        if (mx === null || e.pointerId !== mid) return;
        var dx = e.clientX - mx; mx = null;
        swipe(dx);
      });
      window.addEventListener('pointercancel', function () { mx = null; });
    }
    // свайп по головному фото
    var x0 = null;
    main && main.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    main && main.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0; x0 = null;
      swipe(dx);
    });
  });

  /* ---------- Відтінок → його фото головним (мініатюра відтінку в галереї міняється разом із вибором) ---------- */
  function shadePhoto(o) {
    var full = o.getAttribute('data-full'), t = $('[data-gallery-shade]'), main = $('[data-gallery-main]'), first = $('[data-gallery-first]');
    if (!full) {
      // фото цього відтінку немає — показуємо сам товар, а не попередній відтінок
      if (t) t.hidden = true;
      if (first) first.click(); else if (main) main.src = main.getAttribute('data-base');
      document.dispatchEvent(new Event('gallery:update'));
      return;
    }
    (new Image()).src = full;
    if (t) {
      t.hidden = false;
      t.setAttribute('data-full', full);
      t.setAttribute('aria-label', 'Відтінок ' + o.getAttribute('data-name'));
      var im = $('img', t), small = o.getAttribute('data-photo') || o.getAttribute('data-img'); if (im && small) im.src = small;
      t.classList.remove('is-active');
      t.click();
      if (t.scrollIntoView && t.parentNode.scrollWidth > t.parentNode.clientWidth) t.parentNode.scrollTo({ left: t.offsetLeft - 16, behavior: reduceMotion ? 'auto' : 'smooth' });
    } else if (main) main.src = full;
    document.dispatchEvent(new Event('gallery:update'));
  }

  /* ціна й артикул обраного відтінку */
  function shadeInfo(o) {
    var now = $('.product__current'), old = $('.product__old s'), sku = $('[data-sku]');
    if (now && o.getAttribute('data-price-text')) now.textContent = o.getAttribute('data-price-text');
    var bar = $('[data-bar-price]'); if (bar && now) bar.textContent = now.textContent;
    if (old && o.getAttribute('data-old')) old.textContent = o.getAttribute('data-old');
    if (sku && o.getAttribute('data-ean')) sku.textContent = o.getAttribute('data-ean');
    var rrp = $('[data-rrp]'), full = o.getAttribute('data-old') || o.getAttribute('data-price-text');
    if (rrp && full) rrp.textContent = full;
  }

  /* ---------- Вибір відтінку (дропдаун + плашки); у довгому списку — пошук за номером ----------
     Кожен відтінок — окремий товар: пункти списку й плашки — посилання на його сторінку. Відтінки-опції одного товару міняються на місці */
  $$('[data-shade-select]').forEach(function (box) {
    var option = box.closest('.option') || document;
    var btn = $('[data-shade-toggle]', box);
    var drop = $('[data-shade-drop]', box);
    var list = $('[data-shade-list]', box);
    var find = $('[data-shade-find]', box);
    var options = $$('[role="option"]', list);
    var swatches = $$('.swatch[data-shade]', option);
    var more = $('[data-shade-more]', option);
    var focusIdx = 0;
    var norm = function (s) { return s.toLowerCase().replace(/[\/,\-]/g, '.').replace(/\s+/g, ' ').trim(); };

    function open(state) {
      drop.hidden = !state;
      btn.setAttribute('aria-expanded', String(state));
      if (!state) return;
      if (find) { find.value = ''; filter(); }
      focusIdx = Math.max(0, options.findIndex(function (o) { return o.classList.contains('is-selected'); }));
      markFocus();
      // на телефоні клавіатура не вискакує сама: поле пошуку відкриває її, коли його торкнуться
      (find && window.matchMedia('(hover: hover)').matches ? find : list).focus({ preventScroll: true });
    }
    function markFocus() {
      options.forEach(function (o, k) { o.classList.toggle('is-focused', k === focusIdx); });
      if (!options[focusIdx]) return;
      list.setAttribute('aria-activedescendant', options[focusIdx].id);
      options[focusIdx].scrollIntoView({ block: 'nearest' });
    }
    function step(dir) {
      var i = focusIdx + dir;
      while (options[i] && options[i].hidden) i += dir;
      if (options[i]) { focusIdx = i; markFocus(); }
    }
    // цифри шукаємо з початку номера («7.4» → 7/4, 7/44), слова — будь-де в назві
    function filter() {
      var q = norm(find.value);
      options.forEach(function (o) {
        var t = norm(o.getAttribute('data-name'));
        o.hidden = !!q && !(/^\d/.test(q) ? t.indexOf(q) === 0 : t.indexOf(q) > -1);
      });
    }
    function select(i) {
      var o = options[i]; if (!o) return;
      if (o.href) { if (!o.classList.contains('is-selected')) location.href = o.href; return; }
      options.forEach(function (x, k) {
        x.classList.toggle('is-selected', k === i);
        x.setAttribute('aria-selected', k === i ? 'true' : 'false');
      });
      swatches.forEach(function (s) {
        var on = +s.getAttribute('data-shade') === i;
        s.classList.toggle('is-active', on);
        s.setAttribute('aria-pressed', String(on));
      });
      $$('[data-shade-name]').forEach(function (el) { el.textContent = o.getAttribute('data-name'); });
      var price = $('[data-shade-price]', box); if (price && o.getAttribute('data-price-text')) price.textContent = o.getAttribute('data-price-text');
      var inp = $('[data-shade-input]', box); if (inp) inp.value = o.getAttribute('data-value');
      shadeInfo(o);
      shadePhoto(o);
      var img = $('[data-shade-img]', box); if (img) img.src = o.getAttribute('data-img');
    }

    btn.addEventListener('click', function () { open(drop.hidden); });
    options.forEach(function (o, k) {
      o.addEventListener('click', function (e) {
        open(false);
        if (o.href && !o.classList.contains('is-selected')) return;   // сторінка іншого відтінку
        if (o.href) e.preventDefault();
        select(k); btn.focus();
      });
    });
    find && find.addEventListener('input', function () {
      filter();
      focusIdx = Math.max(0, options.findIndex(function (o) { return !o.hidden; }));
      markFocus();
      list.scrollTop = 0;
    });
    drop.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); step(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); step(-1); }
      else if (e.key === 'Enter' || (e.key === ' ' && e.target !== find)) {
        e.preventDefault();
        if (options[focusIdx] && !options[focusIdx].hidden) { select(focusIdx); open(false); btn.focus(); }
      }
      else if (e.key === 'Escape' || e.key === 'Tab') { open(false); if (e.key === 'Escape') btn.focus(); }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target) && e.target !== more) open(false); });
    swatches.forEach(function (s) { s.addEventListener('click', function () { select(+s.getAttribute('data-shade')); }); });
    more && more.addEventListener('click', function () { open(true); });

    // перейшли на інший об'єм — лишається обраний відтінок: він передається в адресі (#shade=…)
    if (options[0] && options[0].href) return;
    var start = options.findIndex(function (o) { return o.classList.contains('is-selected'); });
    $$('a[data-volume]').forEach(function (a) {
      var url = a.getAttribute('href').split('#')[0];
      ['pointerdown', 'focus', 'click'].forEach(function (type) {
        a.addEventListener(type, function () {
          var i = options.findIndex(function (o) { return o.classList.contains('is-selected'); });
          a.setAttribute('href', i !== start && options[i] ? url + '#shade=' + options[i].getAttribute('data-ov') : url);
        });
      });
    });
    var id = (/^#shade=(\d+)$/.exec(location.hash) || [])[1];
    if (id) select(options.findIndex(function (o) { return o.getAttribute('data-ov') === id; }));
  });

  /* ---------- Кількість ---------- */
  function stockText(max) { return max >= 999 ? 'Не більше 999 шт. одного товару' : 'В наявності лише ' + max + ' шт.'; }
  $$('[data-qty]').forEach(function (q) {
    var input = $('input', q);
    if (!input || !$('[data-qty-minus]', q)) return;
    var min = +input.min || 1, max = Math.max(min, +input.max || 999);
    function set(v) {
      input.value = Math.max(min, Math.min(max, v || min));
      // більше, ніж є в наявності: ставимо, скільки є, і кажемо про це
      if (v > max) q.dispatchEvent(new CustomEvent('qty:limit', { bubbles: true, detail: { text: stockText(max) } }));
      q.dispatchEvent(new CustomEvent('qty:change', { bubbles: true, detail: { value: +input.value } }));
    }
    $('[data-qty-minus]', q).addEventListener('click', function () { set(+input.value - 1); });
    $('[data-qty-plus]', q).addEventListener('click', function () { set(+input.value + 1); });
    input.addEventListener('change', function () { set(parseInt(input.value, 10)); });
  });

  /* ---------- Купити / обране на сторінці товару (OpenCart) ---------- */
  var productForm = $('[data-product-form]');
  if (productForm) {
    var pErr = $('[data-product-error]', productForm);
    // «Кількість»: підказка про залишок під кнопкою; зменшили — зникає
    var limited = false;
    productForm.addEventListener('qty:limit', function (e) { limited = true; if (pErr) { pErr.textContent = e.detail.text; pErr.hidden = false; } else toast(e.detail.text); });
    productForm.addEventListener('qty:change', function () { if (limited) { limited = false; return; } if (pErr) pErr.hidden = true; });
    productForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var b = $('.btn-cart', productForm), bar = $('.bottom-bar__btn[form="product-form"]'), label = $('span', b), old = label.textContent;
      if (b.hasAttribute('data-ask-price')) { b.click(); return; }
      if (pErr) pErr.hidden = true;
      b.classList.add('is-loading');
      if (bar) bar.classList.add('is-loading');
      var fd = new FormData(productForm);
      fd.delete('tc_volume');
      addToCart({ form: fd, product_id: fd.get('product_id') }, false, function (msg) {
        if (pErr) { pErr.textContent = msg; pErr.hidden = false; }
        // купували зі смужки внизу екрана: блок покупки з поясненням може бути не в кадрі
        var r = pErr && pErr.getBoundingClientRect();
        if (!r || r.bottom < 70 || r.bottom > window.innerHeight - (document.body.classList.contains('has-bottom-bar') ? 70 : 0)) toast(msg);
      }).then(function (ok) {
        b.classList.remove('is-loading');
        if (bar) bar.classList.remove('is-loading');
        if (!ok) return;
        b.classList.add('is-added'); label.textContent = 'Додано';
        setTimeout(function () { b.classList.remove('is-added'); label.textContent = old; }, 1600);
      });
    });
  }
  $$('[data-fav]').forEach(function (b) {
    b.addEventListener('click', function () { toggleWishlist(b.getAttribute('data-product-id'), b); });
  });

  /* ---------- Поділитися ---------- */
  $$('[data-share]').forEach(function (b) {
    b.addEventListener('click', function () {
      var data = { title: document.title, url: location.href };
      if (navigator.share) { navigator.share(data).catch(function () {}); return; }
      var label = $('[data-share-label]', b);
      var done = function () {
        if (!label) return;
        var old = label.textContent; label.textContent = 'Посилання скопійовано';
        setTimeout(function () { label.textContent = old; }, 1800);
      };
      if (navigator.clipboard) navigator.clipboard.writeText(location.href).then(done, done); else done();
    });
  });

  /* ---------- Таби ---------- */
  $$('[data-tabs]').forEach(function (wrap) {
    var tabs = $$('[role="tab"]', wrap);
    var body = $('.product-tabs__body', wrap);
    var reviews = $('[data-reviews]');
    // Вкладка «Відгуки» не має власної панелі: блок відгуків під табами
    // «підтягується» під таби (клас is-tab), а решта панелей ховається.
    function activate(tab, focus) {
      var isReviews = tab.hasAttribute('data-tab-reviews');
      tabs.forEach(function (t) {
        var on = t === tab;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        if (t.hasAttribute('data-tab-reviews')) return;
        var panel = document.getElementById(t.getAttribute('aria-controls'));
        if (panel) panel.hidden = !on;
      });
      if (body) body.hidden = isReviews;
      if (reviews) reviews.classList.toggle('is-tab', isReviews);
      if (focus) tab.focus();
      // на мобільному підкрутити смугу табів до активного
      var bar = tab.parentNode;
      var bx = bar.getBoundingClientRect(), tx = tab.getBoundingClientRect();
      if (tx.left < bx.left || tx.right > bx.right) bar.scrollTo({ left: bar.scrollLeft + (tx.left < bx.left ? tx.left - bx.left - 24 : tx.right - bx.right + 24), behavior: reduceMotion ? 'auto' : 'smooth' });
    }
    $$('[data-open-reviews]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        var t = $('[data-tab-reviews]', wrap);
        if (!t) return;
        e.preventDefault();
        activate(t);
        wrap.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
      });
    });
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { activate(t); });
      t.addEventListener('keydown', function (e) {
        var n = null;
        if (e.key === 'ArrowRight') n = tabs[(i + 1) % tabs.length];
        if (e.key === 'ArrowLeft') n = tabs[(i - 1 + tabs.length) % tabs.length];
        if (e.key === 'Home') n = tabs[0];
        if (e.key === 'End') n = tabs[tabs.length - 1];
        if (n) { e.preventDefault(); activate(n, true); }
      });
    });
  });

  /* ---------- Відгуки: «Корисно» ---------- */
  $$('[data-helpful]').forEach(function (b) {
    b.addEventListener('click', function () {
      var on = b.getAttribute('aria-pressed') !== 'true';
      var c = $('[data-helpful-count]', b);
      b.setAttribute('aria-pressed', String(on));
      if (c) c.textContent = (+c.textContent) + (on ? 1 : -1);
    });
  });
  /* ==========================================================================
     КАТАЛОГ
     ========================================================================== */

  /* ---------- Простий дропдаун (сортування) ---------- */
  $$('[data-dropdown]').forEach(function (dd) {
    var btn = $('[data-dropdown-toggle]', dd);
    var list = $('[data-dropdown-list]', dd);
    var valueEl = $('[data-dropdown-value]', dd);
    var opts = $$('[role="option"]', list);
    var fi = 0;
    function open(state) {
      list.hidden = !state;
      btn.setAttribute('aria-expanded', String(state));
      if (state) { fi = Math.max(0, opts.findIndex(function (o) { return o.classList.contains('is-selected'); })); mark(); list.focus(); }
    }
    function mark() {
      opts.forEach(function (o, k) { o.classList.toggle('is-focused', k === fi); });
      list.setAttribute('aria-activedescendant', opts[fi].id);
    }
    function pick(i) {
      opts.forEach(function (o, k) { o.classList.toggle('is-selected', k === i); o.setAttribute('aria-selected', k === i ? 'true' : 'false'); });
      valueEl.textContent = opts[i].textContent;
      dd.dispatchEvent(new CustomEvent('dropdown:change', { detail: { value: opts[i].getAttribute('data-value') } }));
      var href = opts[i].getAttribute('data-href');
      if (href) location.href = href;
    }
    btn.addEventListener('click', function () { open(list.hidden); });
    opts.forEach(function (o, k) { o.addEventListener('click', function () { pick(k); open(false); btn.focus(); }); });
    list.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); fi = Math.min(opts.length - 1, fi + 1); mark(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); fi = Math.max(0, fi - 1); mark(); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(fi); open(false); btn.focus(); }
      else if (e.key === 'Escape' || e.key === 'Tab') { open(false); if (e.key === 'Escape') btn.focus(); }
    });
    document.addEventListener('click', function (e) { if (!dd.contains(e.target)) open(false); });
  });

  function plural(n, one, few, many) {
    var m10 = n % 10, m100 = n % 100;
    if (m10 === 1 && m100 !== 11) return one;
    if (m10 >= 2 && m10 <= 4 && (m100 < 12 || m100 > 14)) return few;
    return many;
  }

  /* ---------- Каталог: фільтри, сортування, пагінація ----------
     Стан — у параметрах URL: cat, type, brand, line, hair, effect, volume, flag (кілька значень через кому),
     price_from, price_to, q, sort, page. Товари на сторінці всі (data-атрибути в картках), JS лише показує потрібні.
     На CMS ту саму логіку виконує бекенд (GET-параметри ті самі) — TODO. */
  var catalog = $('[data-catalog]');
  var sidebar = $('[data-filters]');
  var filtersBtn = $('[data-filters-open]');
  var filtersForm = $('[data-filters-form]');

  if (catalog) (function () {
    var DATA = JSON.parse($('#catalog-data').textContent);
    var SEO = JSON.parse($('#catalog-seo').textContent);
    var PAGE = 8;
    var GROUPS = ['brand', 'line', 'hair', 'effect', 'volume', 'flag'];
    var grid = $('[data-catalog-grid]', catalog);
    var cards = $$('.product-card', grid);
    var chipsBox = $('[data-chips]', catalog);
    var countEl = $('[data-catalog-count]', catalog);
    var emptyBox = $('[data-catalog-empty]', catalog);
    var moreBox = $('[data-catalog-more]', catalog);
    var loadBtn = $('[data-catalog-load]', catalog);
    var pager = $('[data-catalog-pager]', catalog);
    var applyBtn = $('[data-filters-apply]', catalog);
    var sortBox = $('[data-sort]', catalog);
    var priceFrom = $('input[name="price_from"]', filtersForm), priceTo = $('input[name="price_to"]', filtersForm);
    var st = {};

    var items = cards.map(function (c) {
      var a = function (n) { return c.getAttribute('data-' + n) || ''; };
      return {
        el: c, brand: a('brand'), cat: a('cat'), type: a('type'), line: a('line'), volume: a('volume'),
        hair: a('hair').split(' '), effect: a('effect').split(' '), flag: a('flags').split(' '),
        price: +a('price'), rating: +a('rating'), reviews: +a('reviews'), pop: +a('pop'),
        text: ($('.product-card__title', c).textContent + ' ' + $('.product-card__brand', c).textContent).toLowerCase()
      };
    });

    function words(n) { return n + ' ' + plural(n, 'товар', 'товари', 'товарів'); }
    function list(v) { return v ? v.split(',').filter(Boolean) : []; }

    function readUrl() {
      var p = new URLSearchParams(location.search);
      st = { cat: p.get('cat') || '', type: p.get('type') || '', q: (p.get('q') || '').trim(),
        from: +p.get('price_from') || 0, to: +p.get('price_to') || 0, sort: p.get('sort') || 'pop',
        page: Math.max(1, +p.get('page') || 1), shown: 1 };
      if (st.type && DATA.types[st.type]) st.cat = DATA.types[st.type][0];
      GROUPS.forEach(function (g) { st[g] = list(p.get(g)); });
    }
    function writeUrl(push) {
      var p = new URLSearchParams();
      if (st.type) p.set('type', st.type); else if (st.cat) p.set('cat', st.cat);
      if (st.q) p.set('q', st.q);
      GROUPS.forEach(function (g) { if (st[g].length) p.set(g, st[g].join(',')); });
      if (st.from) p.set('price_from', st.from);
      if (st.to) p.set('price_to', st.to);
      if (st.sort !== 'pop') p.set('sort', st.sort);
      if (st.page > 1) p.set('page', st.page);
      var url = location.pathname + (p.toString() ? '?' + p.toString() : '');
      history[push ? 'pushState' : 'replaceState'](null, '', url);
    }
    // стан → форма (після читання URL)
    function syncForm() {
      $$('input[type="checkbox"]', filtersForm).forEach(function (i) { i.checked = (st[i.name] || []).indexOf(i.value) > -1; });
      priceFrom.value = st.from || ''; priceTo.value = st.to || '';
      var opts = $$('[role="option"]', sortBox);
      opts.forEach(function (o) {
        var on = o.getAttribute('data-value') === st.sort;
        o.classList.toggle('is-selected', on); o.setAttribute('aria-selected', String(on));
        if (on) $('[data-dropdown-value]', sortBox).textContent = o.textContent;
      });
      $$('.header__search .search__input, .drawer__search .search__input').forEach(function (i) { i.value = st.q; });
    }
    // форма → стан
    function readForm() {
      GROUPS.forEach(function (g) { st[g] = $$('input[name="' + g + '"]:checked', filtersForm).map(function (i) { return i.value; }); });
      st.from = +priceFrom.value || 0; st.to = +priceTo.value || 0;
    }

    // чи підходить товар; skip — група, яку не враховуємо (для лічильників у фільтрах)
    function match(it, skip) {
      if (st.type && it.type !== st.type) return false;
      if (!st.type && st.cat && it.cat !== st.cat) return false;
      if (st.q && st.q.toLowerCase().split(/\s+/).some(function (w) { return it.text.indexOf(w) === -1; })) return false;
      if (skip !== 'price') {
        if (st.from && it.price < st.from) return false;
        if (st.to && it.price > st.to) return false;
      }
      for (var k = 0; k < GROUPS.length; k++) {
        var g = GROUPS[k], sel = st[g];
        if (g === skip || !sel.length) continue;
        if (g === 'flag') { if (sel.some(function (f) { return it.flag.indexOf(f) === -1; })) return false; }
        else if (g === 'brand' || g === 'line' || g === 'volume') { if (sel.indexOf(it[g]) === -1) return false; }
        else if (!sel.some(function (v) { return it[g].indexOf(v) > -1; })) return false;
      }
      return true;
    }
    function has(it, g, v) { return g === 'brand' || g === 'line' || g === 'volume' ? it[g] === v : it[g].indexOf(v) > -1; }

    var SORTS = {
      pop: function (a, b) { return b.pop - a.pop; },
      cheap: function (a, b) { return a.price - b.price || b.pop - a.pop; },
      expensive: function (a, b) { return b.price - a.price || b.pop - a.pop; },
      'new': function (a, b) { return (b.flag.indexOf('new') > -1) - (a.flag.indexOf('new') > -1) || b.pop - a.pop; },
      rating: function (a, b) { return b.rating - a.rating || b.reviews - a.reviews; }
    };

    function heading() {
      var t = DATA.types[st.type], secName = DATA.sections[st.cat];
      var oneBrand = !st.q && !st.cat && st.brand.length === 1 && DATA.brands[st.brand[0]];
      var title = st.q ? 'Пошук: «' + st.q + '»' : t ? t[1] : secName || (oneBrand ? 'Бренд ' + oneBrand : st.cat ? 'Розділ наповнюється' : 'Каталог товарів');
      $('[data-catalog-title]').textContent = title;
      document.title = title + ' — купити в Україні | Tiarecolor';
      var crumbs = '<li><a href="index.html">Головна</a></li>';
      if (st.cat || st.q) crumbs += '<li><a href="catalog.html">Каталог товарів</a></li>';
      if (t) crumbs += '<li><a href="catalog.html?cat=' + st.cat + '">' + secName + '</a></li>';
      crumbs += '<li aria-current="page">' + title.replace(/[<>&]/g, '') + '</li>';
      $('[data-catalog-crumbs]').innerHTML = crumbs;
      // активний пункт у розділах
      $$('.cat-nav__link', catalog).forEach(function (l) {
        var on = l.hasAttribute('data-nav-type') ? l.getAttribute('data-nav-type') === st.type
          : l.getAttribute('data-nav-cat') === (st.type ? '\u0000' : st.cat);
        l.classList.toggle('is-active', on);
        if (on) l.setAttribute('aria-current', 'page'); else l.removeAttribute('aria-current');
        l.classList.toggle('is-open', !st.type && l.getAttribute('data-nav-cat') === st.cat && !!st.cat);
      });
      $$('.cat-nav__sub', catalog).forEach(function (u) {
        var head = u.previousElementSibling;
        u.hidden = !(st.cat && head.getAttribute('data-nav-cat') === st.cat);
      });
      // SEO-текст розділу
      var seo = SEO[st.cat] || SEO[''];
      $('[data-seo-title]').textContent = t ? t[1] + ' — купити в Україні' : seo.title;
      $('[data-seo-text]').innerHTML = seo.text.map(function (p) { return '<p>' + p + '</p>'; }).join('');
    }

    function chips() {
      $$('.chip', chipsBox).forEach(function (c) { c.remove(); });
      var clear = $('[data-chips-clear]', chipsBox), n = 0;
      function add(key, label) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'chip'; b.setAttribute('data-chip', key);
        b.innerHTML = label + '<svg class="icon icon--x-small" aria-hidden="true"><use href="#i-x-small"></use></svg><span class="visually-hidden">— прибрати фільтр</span>';
        chipsBox.insertBefore(b, clear); n++;
      }
      if (st.q) add('q:', '«' + st.q + '»');
      GROUPS.forEach(function (g) {
        st[g].forEach(function (v) {
          var label = g === 'brand' ? DATA.brands[v] : g === 'volume' ? v + ' мл' : (DATA.labels[g] || {})[v];
          if (g === 'flag' && v === 'stock') label = 'В наявності';
          add(g + ':' + v, label || v);
        });
      });
      if (st.from || st.to) add('price:', (st.from ? 'від ' + st.from + ' ' : '') + (st.to ? 'до ' + st.to + ' ' : '') + '₴');
      chipsBox.classList.toggle('is-empty', !n);
      var active = GROUPS.reduce(function (s, g) { return s + st[g].length; }, 0) + (st.from || st.to ? 1 : 0);
      var badge = filtersBtn && $('.catalog-head__badge', filtersBtn);
      if (badge) { badge.textContent = active; badge.hidden = !active; }
    }

    // лічильники біля пунктів фільтрів: скільки товарів буде, якщо відмітити цей пункт
    function facets() {
      GROUPS.forEach(function (g) {
        var pool = items.filter(function (it) { return match(it, g); });
        $$('input[name="' + g + '"]', filtersForm).forEach(function (inp) {
          var n = pool.filter(function (it) { return has(it, g, inp.value); }).length;
          var label = inp.closest('label'), cnt = $('[data-count]', label);
          if (cnt) cnt.textContent = n;
          label.classList.toggle('is-disabled', !n && !inp.checked);
          inp.disabled = !n && !inp.checked;
        });
      });
    }

    function pagerHtml(pages, cur, last) {
      if (pages < 2) return '';
      var h = '', nums = [];
      for (var i = 1; i <= pages; i++) if (i === 1 || i === pages || Math.abs(i - cur) <= 1 || (cur <= 3 && i <= 4) || (cur >= pages - 2 && i >= pages - 3)) nums.push(i);
      function link(p, inner, cls, label) {
        return '<a class="pager__btn' + (cls || '') + '" href="?page=' + p + '" data-page="' + p + '"' + (label ? ' aria-label="' + label + '"' : '') + '>' + inner + '</a>';
      }
      h += cur > 1 ? link(cur - 1, '<svg class="icon icon--arrow-thin-left" aria-hidden="true"><use href="#i-arrow-thin-left"></use></svg>', ' pager__btn--arrow', 'Попередня сторінка')
        : '<span class="pager__btn pager__btn--arrow is-disabled" aria-hidden="true"><svg class="icon icon--arrow-thin-left"><use href="#i-arrow-thin-left"></use></svg></span>';
      nums.forEach(function (p, k) {
        if (k && p - nums[k - 1] > 1) h += '<span class="pager__dots" aria-hidden="true">...</span>';
        var on = p >= cur && p <= last;
        h += on ? '<span class="pager__btn is-active" aria-current="page">' + p + '</span>' : link(p, p);
      });
      h += last < pages ? link(last + 1, '<svg class="icon icon--arrow-thin-right" aria-hidden="true"><use href="#i-arrow-thin-right"></use></svg>', ' pager__btn--arrow', 'Наступна сторінка')
        : '<span class="pager__btn pager__btn--arrow is-disabled" aria-hidden="true"><svg class="icon icon--arrow-thin-right"><use href="#i-arrow-thin-right"></use></svg></span>';
      return h;
    }

    function render() {
      var found = items.filter(function (it) { return match(it); }).sort(SORTS[st.sort] || SORTS.pop);
      var total = found.length, pages = Math.max(1, Math.ceil(total / PAGE));
      if (st.page > pages) st.page = pages;
      var a = (st.page - 1) * PAGE, b = Math.min(total, (st.page - 1 + st.shown) * PAGE);
      var visible = found.slice(a, b);
      // порядок у DOM = порядок сортування; решта карток ховається
      found.forEach(function (it) { grid.appendChild(it.el); });
      items.forEach(function (it) { it.el.hidden = visible.indexOf(it) === -1; it.el.classList.remove('rv'); });
      countEl.textContent = total ? 'Показано ' + visible.length + ' із ' + total + ' ' + plural(total, 'товару', 'товарів', 'товарів') : '';
      $('[data-catalog-sub]').textContent = st.q ? 'Знайдено ' + words(total) : words(total) + (st.type || st.cat ? '' : ' — фарбування, догляд і стайлінг Fanola та RR Line');
      emptyBox.hidden = total > 0;
      if (!total) {
        var emptySec = st.cat && DATA.filled.indexOf(st.cat) === -1;
        var emptyBrand = st.brand.filter(function (b) { return DATA.brandsFilled.indexOf(b) === -1; })[0];
        $('[data-catalog-empty-text]', emptyBox).textContent = st.q
          ? 'За запитом «' + st.q + '» нічого немає. Перевірте написання або пошукайте за брендом чи назвою лінійки.'
          : emptySec ? 'Товари цього розділу ще додаються до каталогу. Перегляньте інші розділи або напишіть консультанту — підкажемо, коли надійдуть.'
            : emptyBrand ? 'Товари бренду ' + DATA.brands[emptyBrand] + ' скоро з’являться в каталозі. Поки що перегляньте інші бренди.'
              : 'Спробуйте прибрати частину фільтрів — товарів з такими параметрами поки немає.';
        $('[data-chips-clear]', emptyBox).textContent = emptySec || emptyBrand ? 'Усі товари' : 'Скинути фільтри';
      }
      moreBox.hidden = pages < 2;
      loadBtn.hidden = b >= total;
      pager.innerHTML = pagerHtml(pages, st.page, st.page + st.shown - 1);
      if (applyBtn) applyBtn.textContent = total ? 'Показати ' + words(total) : 'Нічого не знайдено';
      heading(); chips(); facets();
    }

    function update(opts) {
      opts = opts || {};
      if (!opts.keepPage) { st.page = 1; st.shown = 1; }
      writeUrl(opts.push);
      render();
    }
    function toGrid() {
      var y = catalog.querySelector('.catalog').getBoundingClientRect().top + window.pageYOffset - 140;
      if (window.pageYOffset > y) scrollToY(y);
    }

    // ---- події ----
    filtersForm.addEventListener('change', function (e) {
      if (e.target.name === 'price_from' || e.target.name === 'price_to') return;
      readForm(); update();
    });
    var priceT = 0;
    [priceFrom, priceTo].forEach(function (i) {
      i.addEventListener('input', function () { clearTimeout(priceT); priceT = setTimeout(function () { readForm(); update(); }, 500); });
    });
    filtersForm.addEventListener('submit', function (e) { e.preventDefault(); readForm(); update(); closeFilters(); toGrid(); });
    function resetAll() {
      GROUPS.forEach(function (g) { st[g] = []; });
      st.from = st.to = 0; st.q = '';
      syncForm(); update();
    }
    $$('[data-filters-reset]', catalog).forEach(function (b) { b.addEventListener('click', resetAll); });
    catalog.addEventListener('click', function (e) {
      if (e.target.closest('[data-chips-clear]')) {
        if (e.target.closest('[data-catalog-empty]') && st.cat && DATA.filled.indexOf(st.cat) === -1) st.cat = st.type = '';
        resetAll(); return;
      }
      var chip = e.target.closest('.chip[data-chip]');
      if (chip) {
        var kv = chip.getAttribute('data-chip').split(':'), g = kv[0], v = kv[1];
        if (g === 'q') st.q = '';
        else if (g === 'price') st.from = st.to = 0;
        else st[g] = st[g].filter(function (x) { return x !== v; });
        syncForm(); update();
        return;
      }
      var nav = e.target.closest('.cat-nav__link');
      if (nav && !e.metaKey && !e.ctrlKey) {
        e.preventDefault();
        st.type = nav.getAttribute('data-nav-type') || '';
        st.cat = st.type ? DATA.types[st.type][0] : nav.getAttribute('data-nav-cat') || '';
        update({ push: true });
        if (window.innerWidth < 1024) closeFilters();
        toGrid();
        return;
      }
      var pg = e.target.closest('[data-page]');
      if (pg) {
        e.preventDefault();
        st.page = +pg.getAttribute('data-page'); st.shown = 1;
        update({ keepPage: true });
        toGrid();
      }
    });
    loadBtn.addEventListener('click', function () {
      loadBtn.classList.add('is-loading');
      // TODO: на CMS — AJAX-запит наступної сторінки
      setTimeout(function () {
        loadBtn.classList.remove('is-loading');
        var first = items.filter(function (it) { return !it.el.hidden; }).length;
        st.shown++;
        render();
        // фокус на першу нову картку — для клавіатури й скрінрідерів
        var shown = items.filter(function (it) { return !it.el.hidden; });
        var next = shown[first] && $('.product-card__title a', shown[first].el);
        next && next.focus({ preventScroll: true });
      }, reduceMotion ? 0 : 450);
    });
    sortBox && sortBox.addEventListener('dropdown:change', function (e) { st.sort = e.detail.value; update(); });
    window.addEventListener('popstate', function () { readUrl(); syncForm(); render(); });
    // пошук у шапці на сторінці каталогу — без перезавантаження
    $$('.header__search, .drawer__search').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        st.q = $('input', f).value.trim(); st.cat = st.type = '';
        update({ push: true });
        if (typeof closeDrawer === 'function') closeDrawer();
      });
    });

    readUrl(); syncForm(); render();
  })();

  // панель фільтрів на планшеті/мобільному
  function openFilters() {
    if (!sidebar) return;
    sidebar.classList.add('is-open');
    filtersBtn && filtersBtn.setAttribute('aria-expanded', 'true');
    showOverlay('drawer');
    var c = $('[data-filters-close]', sidebar); c && setTimeout(function () { c.focus(); }, 320);
  }
  function closeFilters() {
    if (!sidebar || !sidebar.classList.contains('is-open')) return;
    sidebar.classList.remove('is-open');
    filtersBtn && filtersBtn.setAttribute('aria-expanded', 'false');
    if (openLayer === 'drawer') hideOverlay();
    filtersBtn && filtersBtn.focus();
  }
  filtersBtn && filtersBtn.addEventListener('click', openFilters);
  if (sidebar) {
    var FKEY = 'tc_filters';
    var keepFilters = function () {
      if (!sidebar.classList.contains('is-open')) return;
      try { sessionStorage.setItem(FKEY, JSON.stringify({ t: Date.now(), y: sidebar.scrollTop })); } catch (err) { /* приватний режим */ }
    };
    sidebar.addEventListener('click', function (e) { if (!e.target.closest('[data-filters-close]') && !e.target.closest('.side-promo')) keepFilters(); }, true);
    sidebar.addEventListener('change', keepFilters, true);
    try {
      var kept = JSON.parse(sessionStorage.getItem(FKEY) || 'null');
      sessionStorage.removeItem(FKEY);
      if (kept && Date.now() - kept.t < 20000 && window.innerWidth < 1024) {
        sidebar.classList.add('is-instant');
        openFilters();
        sidebar.scrollTop = kept.y;
        setTimeout(function () { sidebar.classList.remove('is-instant'); }, 50);
      }
    } catch (err) { /* */ }
  }
  $$('[data-filters-close]').forEach(function (b) { b.addEventListener('click', closeFilters); });
  overlay && overlay.addEventListener('click', closeFilters);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeFilters(); });
  window.addEventListener('resize', function () { if (window.innerWidth >= 1024) closeFilters(); });

  /* ==========================================================================
     КОШИК
     ========================================================================== */
  function money(v) { return v + ' грн'; }

  /* ---------- «Використати tiare bonus»: у кошику — перезавантаження, під час оформлення — оновлюються лише суми й способи оплати ---------- */
  document.addEventListener('change', function (e) {
    var cb = e.target.closest('[data-bonus]');
    if (!cb) return;
    cb.disabled = true;
    ocPost('extension/tiarecolor/ajax/bonus', { on: cb.checked ? 1 : 0 }).then(function (json) {
      if (json.redirect) { location.href = json.redirect; return; }
      if (json.error) { cb.checked = !cb.checked; cb.disabled = false; toast(ocError(json)); return; }
      if ($('[data-checkout]')) refreshCheckout(); else location.reload();
    });
  });

  var cartPage = $('[data-cart]');
  if (cartPage) {
    var cartTimer = null;
    var cartReload = function () { location.reload(); };
    var cartFail = function (json) { cartPage.classList.remove('is-loading'); toast(ocError(json)); };
    cartPage.addEventListener('qty:limit', function (e) { toast(e.detail.text); });
    cartPage.addEventListener('qty:change', function (e) {
      var it = e.target.closest('[data-cart-item]');
      if (!it) return;
      clearTimeout(cartTimer);
      cartTimer = setTimeout(function () {
        var v = Math.max(1, Math.min(999, parseInt($('.qty__input', it).value, 10) || 1));
        if (v === +$('.qty__input', it).defaultValue) return;   // та сама кількість — перераховувати нічого
        cartPage.classList.add('is-loading');
        ocPost('extension/tiarecolor/ajax/cart_update', { key: it.getAttribute('data-key'), quantity: v }).then(function (json) {
          if (!json.error) { cartReload(); return; }
          var inp = $('.qty__input', it); inp.value = inp.defaultValue;
          cartFail(json);
        });
      }, 600);
    });
    cartPage.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-cart-remove]');
      if (!rm) return;
      var it = rm.closest('[data-cart-item]');
      it.classList.add('is-removing');
      ocPost('extension/tiarecolor/ajax/cart_remove', { key: it.getAttribute('data-key') }).then(function (json) {
        if (!json.error) { cartReload(); return; }
        it.classList.remove('is-removing');
        cartFail(json);
      });
    });
    var promo = $('[data-promo]', cartPage);
    promo && promo.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = $('input', promo).value.trim();
      var pErr = $('[data-promo-error]', promo.parentNode);
      var promoError = function (text) { promo.classList.toggle('is-error', !!text); if (pErr) { pErr.textContent = text; pErr.hidden = !text; } else if (text) toast(text); };
      promoError('');
      // порожнє поле при застосованому купоні — скасувати купон
      if (!v && !promo.classList.contains('is-applied')) { promoError('Введіть код'); $('input', promo).focus(); return; }
      ocPost('extension/tiarecolor/ajax/promo', { code: v }).then(function (json) {
        if (json.error) { promo.classList.remove('is-applied'); promoError(ocError(json)); return; }
        cartReload();
      });
    });
  }

  /* ---------- Липка кнопка «Оформити замовлення» / «Підтвердити» на телефоні ----------
     Видно одразу; ховається, щойно в кадрі з’являється основна кнопка блоку «Разом» (або її вже прокрутили). */
  var bottomBar = $('[data-bottom-bar]'), barTarget = $('[data-bottom-bar-target]');
  if (bottomBar && barTarget && 'IntersectionObserver' in window) {
    bottomBar.hidden = false;
    var both = bottomBar.getAttribute('data-bottom-bar') === 'both';   // сторінка товару: смужка є і до кнопки «Купити», і після неї
    var barSync = function (away) {
      bottomBar.classList.toggle('is-away', away);
      document.body.classList.toggle('has-bottom-bar', !away && !bottomBar.classList.contains('is-off') && window.innerWidth < 768);
    };
    new IntersectionObserver(function (en) {
      var r = en[0].boundingClientRect;
      barSync(en[0].isIntersecting || (!both && r.bottom < 0));
    }, { rootMargin: both ? '-60px 0px -72px 0px' : '0px 0px -40px 0px' }).observe(barTarget);
    window.addEventListener('resize', function () { barSync(bottomBar.classList.contains('is-away')); });
  }

  /* ==========================================================================
     КАСТОМНИЙ SELECT
     Нативний <select> лишається у формі (значення, required, disabled), поверх нього — кнопка і список.
     Розмітка: <div class="field field--select" data-select><select aria-label="…">…</select>…</div>
     Пошук у списку з'являється, якщо пунктів більше 7 (або є атрибут data-select-search).
     Зміни select ззовні (value + подія change, disabled, нові <option>) підхоплюються автоматично.
     ========================================================================== */
  var selectUid = 0;
  function initSelect(box) {
    var native = $('select', box);
    if (!native || native.customSelect) return;
    var uid = 'cs-' + (++selectUid);
    var label = native.getAttribute('aria-label') || '';
    var opts = [], active = -1, typed = '', typedTimer = 0;

    box.classList.add('select');
    native.classList.add('select__native');
    native.tabIndex = -1;
    native.setAttribute('aria-hidden', 'true');

    var btn = document.createElement('div');
    btn.className = 'select__btn';
    btn.setAttribute('role', 'combobox');
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', uid + '-list');
    btn.setAttribute('aria-label', label);
    btn.innerHTML = '<span class="select__value"></span>';
    var valueEl = btn.firstChild;

    var panel = document.createElement('div');
    panel.className = 'select__panel';
    panel.hidden = true;
    var search = null;
    var list = document.createElement('ul');
    list.className = 'select__list';
    list.id = uid + '-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', label);
    var empty = document.createElement('p');
    empty.className = 'select__empty';
    empty.textContent = 'Нічого не знайдено';
    empty.hidden = true;

    native.insertAdjacentElement('afterend', btn);
    box.appendChild(panel);

    function realOptions() {
      return Array.prototype.filter.call(native.options, function (o) { return !(o.hidden || (o.disabled && o.value === '')); });
    }
    function placeholder() {
      var o = native.options[0];
      return o && o.value === '' ? o.textContent : '';
    }
    function buildList() {
      var real = realOptions();
      var needSearch = native.hasAttribute('data-select-search') || real.length > 7;
      if (needSearch && !search) {
        var wrap = document.createElement('div');
        wrap.className = 'select__search';
        wrap.innerHTML = '<svg class="icon icon--search" aria-hidden="true"><use href="#i-search"></use></svg>';
        search = document.createElement('input');
        search.type = 'text';
        search.autocomplete = 'off';
        search.placeholder = 'Пошук';
        search.setAttribute('aria-label', 'Пошук: ' + label);
        search.setAttribute('aria-controls', list.id);
        wrap.appendChild(search);
        panel.insertBefore(wrap, panel.firstChild);
        search.addEventListener('input', function () { filter(search.value); });
        search.addEventListener('keydown', onListKey);
      } else if (!needSearch && search) {
        panel.removeChild(search.parentNode);
        search = null;
      }
      list.innerHTML = '';
      opts = real.map(function (o, i) {
        var li = document.createElement('li');
        li.className = 'select__option';
        li.id = uid + '-o' + i;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        if (o.disabled) li.setAttribute('aria-disabled', 'true');
        li.innerHTML = '<span></span><svg class="icon icon--checkmark select__check" aria-hidden="true"><use href="#i-checkmark"></use></svg>';
        li.firstChild.textContent = o.textContent;
        li.addEventListener('click', function () { if (!o.disabled) { choose(o); close(true); } });
        li.addEventListener('mousemove', function () { if (!li.hidden) setActive(opts.indexOf(item)); });
        list.appendChild(li);
        var item = { opt: o, el: li, text: o.textContent.toLowerCase() };
        return item;
      });
      if (!list.parentNode) { panel.appendChild(list); panel.appendChild(empty); }
      refresh();
    }
    function refresh() {
      var sel = native.selectedOptions[0];
      var has = sel && sel.value !== '' && !sel.hidden;
      valueEl.textContent = has ? sel.textContent : placeholder();
      btn.classList.toggle('is-placeholder', !has);
      opts.forEach(function (it) { it.el.setAttribute('aria-selected', String(it.opt === sel)); });
      var off = native.disabled;
      btn.tabIndex = off ? -1 : 0;
      btn.setAttribute('aria-disabled', String(off));
      box.classList.toggle('is-disabled', off);
      if (off) close();
    }
    function visible() { return opts.filter(function (it) { return !it.el.hidden && !it.opt.disabled; }); }
    function setActive(i, scroll) {
      opts.forEach(function (it) { it.el.classList.remove('is-active'); });
      active = i;
      var it = opts[i];
      var owner = search || btn;
      if (!it) { owner.removeAttribute('aria-activedescendant'); return; }
      it.el.classList.add('is-active');
      owner.setAttribute('aria-activedescendant', it.el.id);
      if (scroll) {
        var top = it.el.offsetTop, bottom = top + it.el.offsetHeight;
        if (top < list.scrollTop) list.scrollTop = top - 6;
        else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight + 6;
      }
    }
    function move(delta) {
      var vis = visible();
      if (!vis.length) return;
      var pos = vis.indexOf(opts[active]);
      pos = pos === -1 ? (delta > 0 ? 0 : vis.length - 1) : Math.max(0, Math.min(vis.length - 1, pos + delta));
      setActive(opts.indexOf(vis[pos]), true);
    }
    function filter(q) {
      q = q.trim().toLowerCase();
      var any = false;
      opts.forEach(function (it) { it.el.hidden = !!q && it.text.indexOf(q) === -1; if (!it.el.hidden) any = true; });
      empty.hidden = any;
      var vis = visible();
      setActive(vis.length ? opts.indexOf(vis[0]) : -1, true);
    }
    function choose(o) {
      if (native.value === o.value && native.selectedOptions[0] === o) return;
      o.selected = true;
      native.dispatchEvent(new Event('input', { bubbles: true }));
      native.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function isOpen() { return !panel.hidden; }
    function open() {
      if (isOpen() || native.disabled) return;
      $$('.select.is-open').forEach(function (b) { b.customSelect && b.customSelect.close(); });
      panel.hidden = false;
      box.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      // знизу не вміщається: підкручуємо сторінку; якщо крутити нікуди — відкриваємо вгору
      box.classList.remove('is-up');
      var r = btn.getBoundingClientRect(), h = panel.offsetHeight + 16;
      var lack = r.bottom + h - window.innerHeight;
      if (lack > 0) {
        var room = document.documentElement.scrollHeight - window.innerHeight - window.pageYOffset;
        if (room >= lack && r.top - lack > 0) window.scrollBy({ top: lack, behavior: reduceMotion ? 'auto' : 'smooth' });
        else if (r.top > h) box.classList.add('is-up');
      }
      if (search) { search.value = ''; filter(''); }
      var cur = opts.findIndex(function (it) { return it.opt === native.selectedOptions[0]; });
      if (cur === -1) cur = opts.indexOf(visible()[0]);
      setActive(cur, false);
      list.scrollTop = 0;
      if (opts[cur]) setActive(cur, true);
      if (search) search.focus({ preventScroll: true });
    }
    function close(focusBtn) {
      if (!isOpen()) return;
      panel.hidden = true;
      box.classList.remove('is-open', 'is-up');
      btn.setAttribute('aria-expanded', 'false');
      btn.removeAttribute('aria-activedescendant');
      if (focusBtn) btn.focus({ preventScroll: true });
    }

    function onListKey(e) {
      switch (e.key) {
        case 'ArrowDown': e.preventDefault(); move(1); break;
        case 'ArrowUp': e.preventDefault(); move(-1); break;
        case 'Home': if (!search) { e.preventDefault(); move(-1e6); } break;
        case 'End': if (!search) { e.preventDefault(); move(1e6); } break;
        case 'PageDown': e.preventDefault(); move(5); break;
        case 'PageUp': e.preventDefault(); move(-5); break;
        case 'Enter':
          e.preventDefault();
          if (opts[active] && !opts[active].el.hidden) choose(opts[active].opt);
          close(true);
          break;
        case 'Escape': e.preventDefault(); e.stopPropagation(); close(true); break;
        case 'Tab': close(false); break;
      }
    }
    btn.addEventListener('click', function () { isOpen() ? close(true) : open(); });
    btn.addEventListener('keydown', function (e) {
      if (native.disabled) return;
      if (isOpen()) {
        if (e.key === ' ') { e.preventDefault(); if (opts[active]) choose(opts[active].opt); close(true); return; }
        onListKey(e);
        if (e.key.length !== 1) return;
      } else if (['ArrowDown', 'ArrowUp', 'Enter', ' '].indexOf(e.key) !== -1) {
        e.preventDefault(); open(); return;
      }
      // набір з клавіатури: з пошуком — відкриваємо і друкуємо туди, без — переходимо до пункту на ці літери
      if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (search) {
          e.preventDefault(); open(); search.value = e.key; filter(e.key);
          return;
        }
        clearTimeout(typedTimer);
        typed += e.key.toLowerCase();
        typedTimer = setTimeout(function () { typed = ''; }, 600);
        var hit = opts.filter(function (it) { return !it.opt.disabled && it.text.indexOf(typed) === 0; })[0];
        if (hit) {
          if (isOpen()) setActive(opts.indexOf(hit), true);
          else choose(hit.opt);
        }
      }
    });
    document.addEventListener('pointerdown', function (e) { if (isOpen() && !box.contains(e.target)) close(false); });
    box.addEventListener('focusout', function (e) { if (isOpen() && !box.contains(e.relatedTarget)) close(false); });
    native.addEventListener('change', refresh);
    if (window.MutationObserver) {
      new MutationObserver(function (m) {
        m.some(function (r) { return r.type === 'childList'; }) ? buildList() : refresh();
      }).observe(native, { attributes: true, attributeFilter: ['disabled'], childList: true, subtree: true });
    }
    // reset форми
    if (native.form) native.form.addEventListener('reset', function () { setTimeout(refresh, 0); });

    buildList();
    var api = { open: open, close: close, refresh: refresh, button: btn };
    native.customSelect = api;
    box.customSelect = api;
    return api;
  }
  $$('[data-select]').forEach(initSelect);

  /* ==========================================================================
     СПИСКИ «НОВОЇ ПОШТИ»: місто, відділення, поштомат, вулиця
     Поле лишається звичайним: можна обрати зі списку, а можна дописати самому — тоді перевірить сервер.
     Довідник не відповідає ({off: true}) — списків немає, адресу просто вписують.
     ========================================================================== */
  var npPause = 0, npCache = {}, npUid = 0;
  // рядки списку або null, якщо довідник недоступний
  function npAsk(what, params) {
    if (npPause > Date.now()) return Promise.resolve(null);
    var url = ocUrl('extension/tiarecolor/np/' + what) + Object.keys(params).map(function (k) { return '&' + k + '=' + encodeURIComponent(params[k]); }).join('');
    if (!npCache[url]) {
      npCache[url] = ocGet(url).then(function (t) {
        var json = JSON.parse(t);
        if (json.off) throw json;
        if (what === 'price') return json.text;
        json.rows.note = json.note || '';
        return json.rows;
      }).catch(function () { delete npCache[url]; npPause = Date.now() + 60000; return null; });
    }
    return npCache[url];
  }
  // довга адреса не вміщається в поле — повний текст під ним
  function npFull(input, off) {
    var line = $('.np-full', input.closest('.field'));
    if (off || !input.value || input.scrollWidth <= input.clientWidth + 2) { if (line) line.remove(); return; }
    if (!line) { line = document.createElement('span'); line.className = 'np-full'; input.insertAdjacentElement('afterend', line); }
    line.textContent = input.value;
  }
  /* Поле зі списком підказок. o.find(текст) → Promise: рядки, null — довідник недоступний, false — список не потрібен, рядок тексту — пояснення замість списку;
     o.pick(рядок) — обрали; o.typed() — друкують; o.left() — вийшли з поля; o.last — після вибору поле більше не потрібне */
  function npCombo(input, o) {
    var box = input.closest('.field'), uid = 'np' + (++npUid), rows = [], active = -1, timer = null, turn = 0;
    var panel = document.createElement('div'), list = document.createElement('ul'), note = document.createElement('p');
    panel.className = 'select__panel np-panel'; panel.hidden = true;
    list.className = 'select__list'; list.id = uid; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', o.label);
    note.className = 'select__empty'; note.setAttribute('role', 'status');
    panel.appendChild(list); panel.appendChild(note); box.appendChild(panel); box.classList.add('np-box');
    [['role', 'combobox'], ['aria-autocomplete', 'list'], ['aria-expanded', 'false'], ['aria-controls', uid], ['autocomplete', 'off'], ['spellcheck', 'false']].forEach(function (a) { input.setAttribute(a[0], a[1]); });

    function hide() {
      clearTimeout(timer); turn++;
      panel.hidden = true; active = -1;
      box.classList.remove('is-open');
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
    }
    // список має вміститися над клавіатурою телефона
    function place() {
      if (panel.hidden) return;
      var view = window.visualViewport, end = view ? view.offsetTop + view.height : window.innerHeight, bar = $('[data-bottom-bar]:not([hidden])');
      if (bar && bar.offsetHeight) end = Math.min(end, bar.getBoundingClientRect().top);   // смуга «До сплати» внизу екрана
      var lack = panel.getBoundingClientRect().bottom + 12 - end;
      var room = box.getBoundingClientRect().top - 12;
      if (lack > 0 && room > 0) window.scrollBy({ top: Math.min(lack, room), behavior: reduceMotion ? 'auto' : 'smooth' });
    }
    function show(found, text) {
      rows = found; active = -1;
      list.innerHTML = rows.map(function (r, i) {
        return '<li class="select__option" role="option" aria-selected="false"' + (r.off ? ' aria-disabled="true"' : '') + ' id="' + uid + '-' + i + '"><span>' + escHtml(r.title) + (r.note ? '<small>' + escHtml(r.note) + '</small>' : '') + '</span></li>';
      }).join('');
      list.hidden = !rows.length; list.scrollTop = 0;
      note.textContent = text || ''; note.hidden = !text;
      input.removeAttribute('aria-activedescendant');
      if (document.activeElement !== input) { hide(); return; }
      panel.hidden = false;
      box.classList.add('is-open');
      input.setAttribute('aria-expanded', 'true');
      place();
    }
    function ask() {
      var my = ++turn, slow = setTimeout(function () { if (my === turn) show([], 'Шукаємо…'); }, 350);
      o.find(input.value.trim()).then(function (found) {
        clearTimeout(slow);
        if (my !== turn) return;
        if (typeof found === 'string') show([], found);
        else if (!found) hide();
        else show(found, found.note || (found.length ? o.more(found.length) : o.none()));
      });
    }
    function setActive(i) {
      var items = $$('li', list);
      if (items[active]) { items[active].classList.remove('is-active'); items[active].setAttribute('aria-selected', 'false'); }
      active = i;
      if (!items[i]) { input.removeAttribute('aria-activedescendant'); return; }
      items[i].classList.add('is-active'); items[i].setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', items[i].id);
      var top = items[i].offsetTop - list.offsetTop, bottom = top + items[i].offsetHeight;
      if (top < list.scrollTop) list.scrollTop = top; else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
    }
    function choose(row) {
      if (!row || row.off) return;
      hide(); clearFieldError(input); o.pick(row); npFull(input);
      if (o.last && window.matchMedia('(pointer: coarse)').matches) input.blur();   // на телефоні ховаємо клавіатуру
    }

    input.addEventListener('focus', function () { clearTimeout(timer); timer = setTimeout(ask, 0); });
    input.addEventListener('click', function () { if (panel.hidden && document.activeElement === input) ask(); });
    input.addEventListener('input', function () {
      npFull(input, true); o.typed();
      clearTimeout(timer); turn++;
      if (document.activeElement === input) timer = setTimeout(ask, 180);
    });
    input.addEventListener('blur', function () { hide(); npFull(input); o.left(); });
    input.addEventListener('keydown', function (e) {
      var open = !panel.hidden && rows.length;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!open) { ask(); return; }
        setActive(e.key === 'ArrowDown' ? Math.min(rows.length - 1, active + 1) : Math.max(0, active - 1));
      } else if (e.key === 'Enter' && open) {
        e.preventDefault(); choose(rows[Math.max(0, active)]);
      } else if (e.key === 'Escape' && !panel.hidden) {
        e.preventDefault(); e.stopPropagation(); hide();
      } else if (e.key === 'Tab' && open && active > -1) choose(rows[active]);
    });
    panel.addEventListener('mousedown', function (e) { e.preventDefault(); });   // фокус лишається в полі
    list.addEventListener('mousemove', function (e) { var li = e.target.closest('li'); if (li) { var i = $$('li', list).indexOf(li); if (i !== active) setActive(i); } });
    list.addEventListener('click', function (e) { var li = e.target.closest('li'); if (li) choose(rows[$$('li', list).indexOf(li)]); });
    if (window.visualViewport) window.visualViewport.addEventListener('resize', place);
  }
  $$('form[data-np]').forEach(function (form) {
    var cities = $$('[data-np-field="city"]', form), city = null;
    // код обраного — у прихованому полі поруч (у кабінеті їх немає: там зберігається лише текст)
    var setRef = function (input, value) { var h = $('input[name="' + input.name + '_ref"]', input.closest('.fields-2') || form); if (h) h.value = value; };
    var fill = function (input, value, ref) { input.value = value; setRef(input, ref); clearFieldError(input); npFull(input); };
    var known = function (input) { return city && city.value === input.value.trim() ? city : null; };
    var pair = function (input) { return $('[data-np-field="city"]', input.closest('[data-opt]') || form); };
    var points = function () { return $$('[data-np-field="branch"], [data-np-field="locker"], [data-np-field="any"], [data-np-field="street"]', form); };

    // keep — місто те саме, що й було (збережена адреса): відділення не очищаємо.
    // was — що стояло в полях адреси, коли місто змінили: поки сервер відповідав, покупець міг уже вписати нову адресу, її теж не чіпаємо
    function setCity(row, keep, was) {
      var other = !keep && (!city || city.settlement !== row.settlement);
      city = row;
      cities.forEach(function (i) { fill(i, row.value, row.settlement); });
      if (other) points().forEach(function (i, n) { if (!was || i.value === was[n]) fill(i, '', ''); });
      price();
    }
    // вписане без вибору зі списку: якщо назва однозначна — підставляємо самі
    function settle(input, keep) {
      var text = input.value.trim();
      if (known(input)) { cities.forEach(function (i) { if (known(i)) setRef(i, city.settlement); }); return Promise.resolve(city); }
      if (text.length < 2) return Promise.resolve(null);
      var was = points().map(function (i) { return i.value; });
      return npAsk('city', { q: text, exact: 1 }).then(function (rows) {
        if (!rows || !rows.length || input.value.trim() !== text) return known(input);
        setCity(rows[0], keep, was);
        return city;
      });
    }
    // орієнтовна вартість доставки під полями обраного способу
    function price() {
      $$('[data-np-price]', form).forEach(function (p) {
        var input = pair(p), row = input && known(input);
        if (!row || !p.closest('.is-active')) { p.hidden = true; return; }
        npAsk('price', { city: row.ref, kind: p.getAttribute('data-np-price') }).then(function (text) {
          if (known(input) !== row) return;
          p.textContent = text || ''; p.hidden = !text;
        });
      });
    }

    cities.forEach(function (input) {
      var before = input.value;
      npCombo(input, {
        label: 'Міста',
        find: function (q) { return known(input) || q.length < 2 ? Promise.resolve(false) : npAsk('city', { q: q }); },
        more: function (n) { return n >= 20 ? 'Допишіть район або область, щоб знайти потрібне' : ''; },
        none: function () { return 'Не знайшли такого міста. Перевірте назву українською.'; },
        pick: function (row) { setCity(row, false); },
        typed: function () {
          setRef(input, '');
          if (document.activeElement !== input) { before = input.value; settle(input, true); }   // збережена адреса або автозаповнення
        },
        left: function () { if (!known(input)) settle(input, input.value === before); before = input.value; }
      });
    });
    points().forEach(function (input) {
      var kind = input.getAttribute('data-np-field'), picked = input.value, typed = false;
      var names = { branch: 'Відділення', locker: 'Поштомати', any: 'Відділення й поштомати', street: 'Вулиці' };
      var find = function (row, q) {
        if (kind !== 'street') return npAsk('point', { settlement: row.settlement, city: row.ref, kind: kind, q: q === picked ? '' : q }).then(function (rows) {
          // у полі давня адреса, якої в довіднику немає, — показуємо весь список, а не «нічого не знайшли»
          return rows && !rows.length && q && !typed ? npAsk('point', { settlement: row.settlement, city: row.ref, kind: kind, q: '' }) : rows;
        });
        // вулицю вже обрано й дописують будинок — список не потрібен
        return !row.streets || /,|\p{L}\s+\d+\S*$/u.test(q) || q.length < 2 ? Promise.resolve(false) : npAsk('street', { settlement: row.settlement, q: q });
      };
      npCombo(input, {
        label: names[kind], last: kind !== 'street',
        find: function (q) {
          var town = pair(input);
          if (kind === 'street' && q.length < 2) return Promise.resolve(false);
          return settle(town, true).then(function (row) { return row ? find(row, q) : (npPause > Date.now() ? false : (town.value.trim() ? 'Оберіть місто зі списку, тоді тут з’являться адреси' : 'Спершу вкажіть місто')); });
        },
        more: function (n) { return kind !== 'street' && n >= 40 ? 'Введіть номер або вулицю, щоб знайти потрібне' : ''; },
        none: function () {
          if (kind === 'street') return 'Не знайшли такої вулиці. Можна вписати адресу самостійно.';
          return typed && input.value.trim() ? 'Нічого не знайшли. Спробуйте номер або назву вулиці.' : (kind === 'locker' ? 'Тут немає поштоматів. Оберіть відділення або кур’єра.' : 'Тут немає відділень. Оберіть інший спосіб доставки.');
        },
        pick: function (row) {
          picked = kind === 'street' ? row.value + ', ' : row.value; typed = false;
          fill(input, picked, kind === 'street' ? '' : row.ref);
          if (kind === 'street' && document.activeElement === input) input.setSelectionRange(picked.length, picked.length);
        },
        typed: function () { setRef(input, ''); typed = document.activeElement === input; picked = ''; },
        left: function () {
          var text = input.value.trim(), row = known(pair(input));
          if (!text || !row || text === picked || (kind !== 'branch' && kind !== 'locker')) return;
          npAsk('point', { settlement: row.settlement, city: row.ref, kind: kind, q: text, exact: 1 }).then(function (rows) {
            if (!rows || !rows.length || input.value.trim() !== text || document.activeElement === input) return;
            picked = rows[0].value; typed = false; fill(input, picked, rows[0].ref);
          });
        }
      });
    });
    var allFull = function () { $$('[data-np-field]', form).forEach(function (i) { npFull(i); }); };
    form.addEventListener('change', function (e) { if (e.target.name === 'shipping') { price(); allFull(); } });
    allFull();
    // швидкий вибір міста кнопкою
    form.addEventListener('np:city', function (e) { settle(e.target, false); });
    if (cities[0] && cities[0].value && form.hasAttribute('data-checkout')) settle(cities[0], true);
  });

  /* ==========================================================================
     ОФОРМЛЕННЯ ЗАМОВЛЕННЯ
     ========================================================================== */
  // після галочки бонусів: нові суми, підказки й способи оплати з тієї самої сторінки, заповнені поля не чіпаємо
  function refreshCheckout(attempt) {
    var pay = $('[data-co-pay]'), was = pay && $('input:checked', pay) ? $('input:checked', pay).value : '';
    ocGet(location.href, true).then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      if (!$('[data-checkout]', doc)) { location.reload(); return; }   // кошик уже порожній або сеанс закінчився
      ['[data-co-pay]', '[data-co-items]', '[data-co-sums]', '[data-co-total]', '.bottom-bar__sum'].forEach(function (sel) {
        var a = $(sel), b = $(sel, doc);
        if (a && b) a.innerHTML = b.innerHTML;
      });
      if (pay) {
        var keep = was && $('input[value="' + was + '"]', pay);
        if (keep) keep.checked = true;
        pay.dispatchEvent(new Event('options:sync'));
      }
      var c = $('[data-bonus]'); c && attempt !== 'keep' && c.focus({ preventScroll: true });
    }, function () {
      // немає зв'язку: сторінку не перезавантажуємо, бо введене в полях зникло б; стару суму все одно не пропустить перевірка при підтвердженні
      var n = +attempt || 0;
      if (n < 2) { setTimeout(function () { refreshCheckout(n + 1); }, 1500); return; }
      var c = $('[data-bonus]');
      if (c) c.disabled = false;
      if (navigator.onLine === false) window.addEventListener('online', function () { refreshCheckout('keep'); }, { once: true });
      toast('Не вдалося оновити суму: немає зв’язку із сервером. ' + (navigator.onLine === false ? 'Вона оновиться, щойно з’явиться інтернет.' : 'Перевіримо її ще раз, коли ви підтвердите замовлення.'));
    });
  }
  var checkout = $('[data-checkout]');
  if (checkout) {
    // «Назад» зі сторінки оплати: браузер показує застиглу копію форми — питаємо сайт, що із замовленням
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
    // перемикання варіантів доставки / оплати; поля неактивних варіантів вимикаються
    $$('[data-options]', checkout).forEach(function (group) {
      function sync() {
        $$('[data-opt]', group).forEach(function (o) {
          var on = $('.radio', o).checked;
          o.classList.toggle('is-active', on);
          $$('.ship-opt__body input, .ship-opt__body select', o).forEach(function (f) { f.disabled = !on; });
        });
      }
      group.addEventListener('change', function (e) { if (e.target.classList.contains('radio')) sync(); });
      group.addEventListener('options:sync', sync);
      sync();
    });
    // збережені адреси: заповнюють отримувача, спосіб доставки, місто й відділення
    checkout.addEventListener('click', function (e) {
      var b = e.target.closest('[data-co-address]');
      if (!b) return;
      var d = {};
      try { d = JSON.parse(b.getAttribute('data-co-address')); } catch (err) { return; }
      $$('[data-co-address]', checkout).forEach(function (x) { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', String(x === b)); });
      var radio = d.shipping && $('input[name="shipping"][value="' + d.shipping + '"]', checkout);
      if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
      Object.keys(d).forEach(function (k) {
        if (k === 'shipping') return;
        $$('[name="' + k + '"]', checkout).forEach(function (f) { f.value = d[k]; clearFieldError(f); f.dispatchEvent(new Event('input', { bubbles: true })); });
      });
    });
    // кнопка внизу екрана веде до підсумку й умов — підтвердження лише там
    $$('[data-to-summary]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!checkForm(checkout)) return;
        var s = $('[data-co-summary]');
        s && s.scrollIntoView({ block: 'start', behavior: reduceMotion ? 'auto' : 'smooth' });
      });
    });
    // швидкий вибір міста
    checkout.addEventListener('click', function (e) {
      var b = e.target.closest('[data-city]');
      if (!b) return;
      var sel = (b.closest('[data-opt]') || checkout).querySelector('[name="' + b.getAttribute('data-city-target') + '"]');
      if (sel) { sel.value = b.getAttribute('data-city'); sel.dispatchEvent(new Event('change', { bubbles: true })); sel.dispatchEvent(new Event('np:city', { bubbles: true })); }
    });
    // помилка — щойно з поля вийшли, а не лише після «Підтвердити замовлення»
    checkout.addEventListener('focusout', function (e) {
      var f = e.target;
      if (!f.willValidate || /^(radio|checkbox|hidden)$/.test(f.type)) return;
      setTimeout(function () {
        // повернулися в поле, перейшли в інше вікно або вже вибрали місто кнопкою чи зі списку — нічого не показуємо
        if (document.activeElement === f || !document.hasFocus() || f.disabled || f.validity.valid || f.getAttribute('aria-invalid')) return;
        setFieldError(f, fieldMessage(f));
      }, 250);
    });
    checkout.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!checkForm(checkout)) return;
      var btns = $$('[data-checkout-submit], .bottom-bar__btn[form="checkout-form"]');
      var cErr = $('[data-checkout-error]');
      var setBusy = function (on) { btns.forEach(function (b) { b.disabled = on; b.classList.toggle('is-loading', on); }); };
      if (cErr) cErr.hidden = true;
      setBusy(true);
      ocPost(checkout.getAttribute('action'), new FormData(checkout)).then(function (json) {
        if (json.redirect) { location.href = json.redirect; return; }
        if (json.error) {
          setBusy(false);
          var common = serverErrors(checkout, typeof json.error === 'string' ? json : { errors: json.error });
          if (common && cErr) { cErr.textContent = common; cErr.hidden = false; if (!$('[aria-invalid]', checkout)) cErr.scrollIntoView({ block: 'center' }); }
          if (json.refresh) refreshCheckout('keep');
          return;
        }
        if (json.payment !== undefined) {
          // форма модуля оплати: jQuery виконує її скрипти; кнопку підтвердження натискаємо самі
          var box = $('[data-checkout-payment]');
          if (window.jQuery) jQuery(box).html(json.payment); else box.innerHTML = json.payment;
          var cb = box.querySelector('#button-confirm') || box.querySelector('[type="submit"]');
          var labels = btns.map(function (b) { return b.innerHTML; });
          btns.forEach(function (b) { if (b.hasAttribute('data-checkout-submit')) b.textContent = 'Переходимо до оплати…'; });
          if (!cb) { box.hidden = false; setBusy(false); return; }
          // модуль оплати не відповів: кнопка знову працює. Якщо замовлення все-таки прийнято, друге не створиться — сайт відкриє «Дякуємо»
          var payFail = function () {
            jQuery(document).off('.tcpay');
            setBusy(false);
            btns.forEach(function (b, i) { b.innerHTML = labels[i]; });
            if (cErr) { cErr.textContent = 'Сервер не відповів. Натисніть кнопку ще раз: друге замовлення не створиться.'; cErr.hidden = false; cErr.scrollIntoView({ block: 'center' }); }
          };
          if (window.jQuery) {
            jQuery(document).off('.tcpay').on('ajaxError.tcpay', payFail).on('ajaxSuccess.tcpay', function (ev, xhr, opts, answer) { if (!answer || !answer.redirect) payFail(); });
          }
          if (window.jQuery && cb.id === 'button-confirm') jQuery(cb).trigger('click'); else cb.click();
        }
      });
    });
  }
  // «Дякуємо»: сервіс оплати міг ще не підтвердити платіж — питаємо кілька разів і оновлюємо сторінку, щойно є відповідь
  $$('[data-pay-sync]').forEach(function (box) {
    var wait = box.hasAttribute('data-pay-wait'), was = wait ? 'wait' : 'new', count = 0;
    // хвилину — кожні 3 секунди, далі до 12 хвилин — кожні 15; потім сторінка пропонує заплатити ще раз
    (function next() {
      if (count >= (wait ? 65 : 6)) { if (wait && !$('.success .btn[href*="tiarecolor_card"]')) location.reload(); return; }
      setTimeout(function () {
        ocGet(box.getAttribute('data-pay-sync')).then(function (t) {
          var status = '';
          try { status = JSON.parse(t).status; } catch (err) { /* */ }
          if (status && status !== was) location.reload(); else next();
        }, next);
      }, ++count > 20 ? 15000 : 3000);
    })();
  });
  /* ==========================================================================
     КАБІНЕТ
     ========================================================================== */
  // фільтр замовлень за статусом: усі на одній сторінці — тут, більше — посилання з ?status= (сервер)
  $$('[data-orders]').forEach(function (box) {
    var rows = $$('tbody tr[data-status]', box);
    var empty = $('[data-orders-empty]', box);
    box.addEventListener('click', function (e) {
      var b = e.target.closest('[data-filter]');
      if (!b) return;
      var f = b.getAttribute('data-filter');
      $$('[data-filter]', box).forEach(function (x) {
        x.classList.toggle('is-active', x === b);
        x.setAttribute('aria-pressed', String(x === b));
      });
      var shown = 0;
      rows.forEach(function (r) {
        var on = f === 'all' || r.getAttribute('data-status') === f;
        r.hidden = !on;
        if (on) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    });
  });

  // копіювання реферального посилання
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var input = $('[data-copy-src]', btn.parentNode);
    if (!input) return;
    function done() {
      var old = btn.getAttribute('data-label') || btn.textContent;
      btn.setAttribute('data-label', old);
      btn.textContent = 'Скопійовано';
      btn.classList.add('is-done');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('is-done'); }, 1600);
    }
    function byHand() {
      var ok = false;
      input.focus({ preventScroll: true });
      input.select();
      try { ok = document.execCommand('copy'); } catch (err) { /* */ }
      if (ok) { btn.focus({ preventScroll: true }); done(); } else toast('Не вдалося скопіювати автоматично. Посилання виділено — скопіюйте його вручну.');
    }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(input.value).then(done, byHand); else byHand();
  });

  // форми кабінету: перевірка і відгук кнопки
  $$('[data-acc-form]').forEach(function (form) {
    var pw = $('[name="password"]', form), pw2 = $('[name="password2"]', form);
    function samePw() {
      if (pw && pw2) pw2.setCustomValidity(pw2.value && pw.value !== pw2.value ? 'Паролі не збігаються' : '');
    }
    if (pw && pw2) { pw.addEventListener('input', samePw); pw2.addEventListener('input', samePw); }
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      samePw();
      if (!checkForm(form)) return;
      var btn = $('button[type="submit"]', form);
      if (!btn) return;
      var formDone = function () {
        var old = btn.textContent;
        btn.classList.add('is-done');
        btn.textContent = form.getAttribute('data-done') || 'Збережено';
        setTimeout(function () { btn.classList.remove('is-done'); btn.textContent = old; }, 1600);
        if (form.hasAttribute('data-password-form') || form.hasAttribute('data-done')) form.reset();
      };
      var route = form.getAttribute('data-ajax');
      if (!route) { formDone(); return; }
      var fErr = $('[data-form-error]', form);
      if (fErr) fErr.hidden = true;
      btn.disabled = true;
      ocPost(route, new FormData(form)).then(function (json) {
        btn.disabled = false;
        if (json.error || json.errors) {
          var m = serverErrors(form, json);
          if (!m) return;
          if (fErr) { fErr.textContent = m; fErr.hidden = false; fErr.scrollIntoView({ block: 'nearest' }); } else toast(m);
          return;
        }
        if (json.redirect) { location.href = json.redirect; return; }
        formDone();
        if (json.message) toast(json.message);
        // особисті дані: нове ім’я — одразу і в меню кабінету
        if (json.name) {
          $$('.account-nav__name').forEach(function (n) { n.textContent = json.name; });
          $$('.account-nav .avatar').forEach(function (n) { n.textContent = json.initials; });
        }
      });
    });
  });

  // адреси доставки: основна, редагування, видалення
  var addrBox = $('[data-addresses]');
  if (addrBox) {
    var addrForm = $('[data-addr-form]');
    var syncMain = function () {
      $$('[data-addr]', addrBox).forEach(function (card, i) {
        var on = $('.radio', card).checked;
        card.classList.toggle('is-main', on);
        $('.addr-card__label', card).textContent = on ? 'Основна адреса' : 'Адреса №' + (i + 1);
        try {
          var d = JSON.parse(card.getAttribute('data-address') || '{}');
          d.is_main = on;
          card.setAttribute('data-address', JSON.stringify(d));
        } catch (err) { /* */ }
      });
    };
    var fillForm = function (d) {
      if (!addrForm) return;
      d = d || {};
      var defs = {};
      clearErrors(addrForm);
      var fErr = $('[data-form-error]', addrForm);
      if (fErr) fErr.hidden = true;
      try { defs = JSON.parse(addrForm.getAttribute('data-defaults') || '{}'); } catch (err) { /* */ }
      addrForm.elements.address_id.value = d.address_id || '';
      addrForm.elements.recipient.value = d.recipient || defs.recipient || '';
      addrForm.elements.phone.value = d.phone || defs.phone || '';
      addrForm.elements.phone.dispatchEvent(new Event('input'));   // перевірка номера — для нового значення, а не для попередньої адреси
      addrForm.elements.city.value = d.city || '';
      addrForm.elements.branch.value = d.branch || '';
      addrForm.elements.is_main.checked = d.address_id ? !!d.is_main : !$('[data-addr]', addrBox);
      var t = $('[data-addr-title]', addrForm);
      if (t) t.textContent = d.address_id ? 'Редагування адреси' : 'Нова адреса';
      addrForm.hidden = false;
      addrForm.scrollIntoView({ block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
      addrForm.elements.recipient.focus({ preventScroll: true });
    };
    addrBox.addEventListener('change', function (e) {
      if (!e.target.classList.contains('radio')) return;
      var was = $('[data-addr].is-main .radio', addrBox);
      syncMain();
      ocPost('extension/tiarecolor/ajax/address_default', { address_id: e.target.value }).then(function (json) {
        if (json.redirect) { location.href = json.redirect; return; }
        if (!json.error) return;
        // не збережено — основною лишається попередня
        if (was) { was.checked = true; syncMain(); }
        toast(ocError(json));
      });
    });
    addrBox.addEventListener('click', function (e) {
      var card = e.target.closest('[data-addr]');
      if (!card) return;
      var d = {};
      try { d = JSON.parse(card.getAttribute('data-address') || '{}'); } catch (err) { /* */ }
      if (e.target.closest('[data-addr-edit]')) fillForm(d);
      var del = e.target.closest('[data-addr-delete]');
      if (del) {
        // перше натискання перепитує, друге видаляє
        var delText = $('[data-addr-delete-text]', del);
        if (delText && !del.hasAttribute('data-sure')) {
          del.setAttribute('data-sure', '');
          delText.textContent = 'Точно видалити?';
          setTimeout(function () { del.removeAttribute('data-sure'); delText.textContent = 'Видалити'; }, 4000);
          return;
        }
        card.classList.add('is-removing');
        ocPost('extension/tiarecolor/ajax/address_delete', { address_id: d.address_id }).then(function (json) {
          if (json.error) { card.classList.remove('is-removing'); toast(ocError(json)); return; }
          location.reload();
        });
      }
    });
    $$('[data-addr-add]').forEach(function (b) { b.addEventListener('click', function () { fillForm(null); }); });
    if (addrForm) {
      $$('[data-addr-cancel]', addrForm).forEach(function (b) {
        b.addEventListener('click', function () { addrForm.hidden = true; });
      });
    }
  }
  /* ==========================================================================
     ВХІД / РЕЄСТРАЦІЯ
     Відкривається з будь-якого [data-auth-open] (значення "register" — одразу вкладка реєстрації).
     У кабінеті (користувач уже увійшов) посилання працюють як звичайні.
     ========================================================================== */
  var auth = $('[data-auth]');
  if (auth && typeof auth.showModal === 'function' && !document.body.classList.contains('page-account')) {
    var tabs = $$('[data-auth-tab]', auth);
    var setTab = function (name, focus) {
      var fp = $('[data-auth-forgot]', auth);
      if (fp) fp.hidden = true;
      tabs.forEach(function (t) {
        var on = t.getAttribute('data-auth-tab') === name;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        $('#' + t.getAttribute('aria-controls')).hidden = !on;
        if (on && focus) t.focus();
      });
    };
    var authFrom = null;
    var openAuth = function (tab) {
      if ($('[data-drawer]') && !$('[data-drawer]').hidden) closeDrawer();
      setMega(false);
      setTab(tab === 'register' || tab === 'register-master' ? 'register' : 'login');
      if (tab === 'register-master') { var asMaster = $('input[name="role"][value="master"]', auth); if (asMaster && !asMaster.checked) asMaster.click(); }
      document.documentElement.classList.add('has-modal');
      auth.showModal();
      var first = $('.auth__panel:not([hidden]) input[name="' + (tab === 'register' || tab === 'register-master' ? 'firstname' : 'email') + '"]', auth);
      if (first) first.focus();
    };
    var closeAuth = function () { auth.close(); };

    document.addEventListener('click', function (e) {
      var a = e.target.closest('[data-auth-open]');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      authFrom = a;
      openAuth(a.getAttribute('data-auth-open'));
    });
    auth.addEventListener('close', function () {
      document.documentElement.classList.remove('has-modal');
      // фокус — на посилання, яким відкрили вікно; якщо воно в меню, що вже закрилось, — на кнопку цього меню
      var from = authFrom, menu = from && from.closest('[data-mega]');
      authFrom = null;
      var back = [from, menu && $('[data-mega-toggle][aria-controls="' + menu.id + '"]'), drawerOpenBtn, $('.header-action[data-auth-open]')].filter(function (x) { return x && x.getClientRects().length; })[0];
      if (back) back.focus({ preventScroll: true });
    });
    $$('[data-auth-close]', auth).forEach(function (b) { b.addEventListener('click', closeAuth); });
    // клік по затемненню поза вікном
    auth.addEventListener('click', function (e) {
      if (e.target !== auth) return;
      var r = auth.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) closeAuth();
    });
    // вкладки: клік і стрілки
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { setTab(t.getAttribute('data-auth-tab')); });
      t.addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        e.preventDefault();
        var n = tabs[(i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
        setTab(n.getAttribute('data-auth-tab'), true);
      });
    });
    // вхід / реєстрація: extension/tiarecolor/ajax/login|register (JSON), після успіху — перезавантаження або кабінет
    var authValid = checkForm;
    var authError = function (form, msg) {
      var box = $('[data-auth-error]', form);
      if (!box) { toast(msg); return; }
      box.textContent = msg; box.hidden = !msg;
      if (msg) box.scrollIntoView({ block: 'nearest' });
    };
    $$('[data-auth-form]', auth).forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        authError(form, '');
        if (!authValid(form)) return;
        var btn = $('button[type="submit"]', form);
        btn.disabled = true;
        var afd = new FormData(form);
        var back = $('[data-auth-redirect]');
        if (back) afd.append('redirect', back.getAttribute('data-auth-redirect'));
        ocPost('extension/tiarecolor/ajax/' + form.getAttribute('data-auth-form'), afd).then(function (json) {
          btn.disabled = false;
          if (json.error || json.errors) { authError(form, serverErrors(form, json)); return; }
          if (json.message) {
            // реєстрація майстра: акаунт чекає підтвердження — показуємо повідомлення, не входимо
            var done = $('[data-auth-register-done]', form);
            if (done) { done.textContent = json.message; done.hidden = false; }
            form.reset(); form.classList.remove('was-validated');
            return;
          }
          if (json.redirect) location.href = json.redirect; else location.reload();
        });
      });
    });
    // «Я покупець / Я майстер» — підказка під перемикачем
    $$('input[name="role"]', auth).forEach(function (r) {
      r.addEventListener('change', function () {
        $$('[data-role-note]', auth).forEach(function (n) { n.hidden = n.getAttribute('data-role-note') !== r.value; });
      });
    });
    // відновлення пароля (TODO: відправка посилання на бекенді)
    var forgot = $('[data-auth-forgot]', auth), loginPanel = $('#auth-login', auth);
    if (forgot) {
      $('[data-auth-forgot-open]', auth).addEventListener('click', function () {
        loginPanel.hidden = true; forgot.hidden = false;
        var l = $('input[name="email"]', loginPanel).value, fm = $('input[name="email"]', forgot);
        fm.value = l; fm.focus();
      });
      $('[data-auth-forgot-close]', forgot).addEventListener('click', function () {
        forgot.hidden = true; loginPanel.hidden = false; $('[data-auth-forgot-done]', forgot).hidden = true;
        $('input[name="email"]', loginPanel).focus();
      });
      forgot.addEventListener('submit', function (e) {
        e.preventDefault();
        authError(forgot, '');
        if (!authValid(forgot)) return;
        var btn = $('button[type="submit"]', forgot);
        btn.disabled = true;
        ocPost('extension/tiarecolor/ajax/forgotten', new FormData(forgot)).then(function (json) {
          btn.disabled = false;
          if (json.error || json.errors) { authError(forgot, serverErrors(forgot, json)); return; }
          $('[data-auth-forgot-done]', forgot).hidden = false;
        });
      });
    }
    // сторінки входу, реєстрації й відновлення пароля відкривають це саме вікно — уже після того, як усі кнопки в ньому ожили
    var autoAuth = $('[data-auth-autoopen]');
    if (autoAuth) {
      var autoMode = autoAuth.getAttribute('data-auth-autoopen');
      openAuth(autoMode);
      if (autoMode === 'forgot' && forgot) $('[data-auth-forgot-open]', auth).click();
    }
  }
  /* ---------- FAQ: фільтр за темою ---------- */
  $$('[data-faq]').forEach(function (box) {
    var items = $$('.faq-item', box);
    var empty = $('[data-faq-empty]', box);
    box.addEventListener('click', function (e) {
      var b = e.target.closest('[data-filter]');
      if (!b) return;
      var f = b.getAttribute('data-filter'), shown = 0;
      $$('[data-filter]', box).forEach(function (x) {
        x.classList.toggle('is-active', x === b);
        x.setAttribute('aria-pressed', String(x === b));
      });
      items.forEach(function (it) {
        var on = f === 'all' || (' ' + it.getAttribute('data-cat') + ' ').indexOf(' ' + f + ' ') !== -1;
        it.hidden = !on;
        if (!on) it.open = false;
        if (on) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    });
  });
  /* ---------- Верифікація майстра ---------- */
  var vForm = $('[data-verify]');
  if (vForm) {
    var dz = $('[data-dropzone]', vForm);
    var fileInput = $('.dropzone__input', dz);
    var zone = $('.dropzone', dz);
    var list = $('.dropzone__files', dz);
    var errBox = $('.dropzone__error', dz);
    var MAX_SIZE = 10 * 1024 * 1024, MAX_FILES = 5;
    var OK_TYPE = /\.(jpe?g|png|pdf)$/i;
    var store = [];
    var canSet = typeof DataTransfer === 'function';

    var fmtSize = function (b) {
      return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' МБ' : Math.max(1, Math.round(b / 1024)) + ' КБ';
    };
    var esc = function (t) {
      return t.replace(/[&<>"]/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]; });
    };
    var syncFiles = function () {
      if (canSet) {
        try {
          var dt = new DataTransfer();
          store.forEach(function (f) { dt.items.add(f); });
          fileInput.files = dt.files;
        } catch (err) { canSet = false; }
      }
      list.hidden = !store.length;
      list.innerHTML = store.map(function (f, i) {
        return '<li class="dropzone__file"><span class="dropzone__file-name">' + esc(f.name) + '</span><span class="dropzone__file-size">' + fmtSize(f.size) + '</span>' +
          (canSet ? '<button class="dropzone__remove" type="button" data-remove="' + i + '" aria-label="Видалити ' + esc(f.name) + '"><svg class="icon" aria-hidden="true"><use href="#i-x-small"></use></svg></button>' : '') + '</li>';
      }).join('');
      zone.classList.remove('is-invalid');
    };
    var showError = function (msg) {
      errBox.textContent = msg || '';
      errBox.hidden = !msg;
    };

    fileInput.addEventListener('change', function () {
      var picked = Array.prototype.slice.call(fileInput.files);
      if (!canSet) store = [];
      var errors = [];
      picked.forEach(function (f) {
        if (!OK_TYPE.test(f.name)) { errors.push('«' + f.name + '» — непідтримуваний формат'); return; }
        if (f.size > MAX_SIZE) { errors.push('«' + f.name + '» — більше 10 МБ'); return; }
        if (store.some(function (s) { return s.name === f.name && s.size === f.size; })) return;
        if (store.length >= MAX_FILES) { errors.push('Не більше ' + MAX_FILES + ' файлів'); return; }
        store.push(f);
      });
      showError(errors.filter(function (e, i, a) { return a.indexOf(e) === i; }).join('. '));
      syncFiles();
    });
    list.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-remove]');
      if (!btn) return;
      store.splice(+btn.getAttribute('data-remove'), 1);
      syncFiles();
      showError('');
      fileInput.focus();
    });
    ['dragenter', 'dragover'].forEach(function (ev) {
      zone.addEventListener(ev, function () { zone.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      zone.addEventListener(ev, function () { zone.classList.remove('is-over'); });
    });

    vForm.addEventListener('submit', function (e) {
      e.preventDefault();
      // файл — окремо: його помилка стоїть під полем завантаження, решта — як у всіх формах
      var noFile = !fileInput.files.length;
      fileInput.required = false;
      var filled = checkForm(vForm);
      fileInput.required = true;
      zone.classList.toggle('is-invalid', noFile);
      if (noFile) {
        showError('Додайте документ: диплом, сертифікат або інше підтвердження.');
        if (filled) showFirst(fileInput);
      }
      if (!filled || noFile) return;
      var btn = $('.vf-form__submit', vForm), vErr = $('[data-form-error]', vForm), btnText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Надсилаємо…';
      if (vErr) vErr.hidden = true;
      ocPost(vForm.getAttribute('action'), new FormData(vForm)).then(function (json) {
        if (json.redirect) { location.href = json.redirect; return; }
        btn.disabled = false; btn.textContent = btnText;
        if (json.error && json.error.documents) { errBox.textContent = json.error.documents; errBox.hidden = false; zone.classList.add('is-invalid'); }
        var m = json.error && typeof json.error === 'object' ? serverErrors(vForm, { errors: json.error }) : ocError(json) || 'Не вдалося надіслати заявку. Спробуйте ще раз.';
        if (!m) return;
        if (vErr) { vErr.textContent = m; vErr.hidden = false; vErr.scrollIntoView({ block: 'center' }); } else toast(m);
      });
    });
  }
  /* ---------- Мінікошик (OpenCart) ----------
     Вміст рендерить сервер (common/cart — той самий шаблон, що й при завантаженні сторінки), JS лише оновлює його:
     додавання — checkout/cart/add, кількість і видалення — extension/tiarecolor/ajax/cart_*. */
  var mini = $('[data-minicart]');
  var cartCountNow = mini ? (+mini.getAttribute('data-count') || 0) : 0;

  function cardItem(card) { return { product_id: card.getAttribute('data-product-id'), qty: 1 }; }
  function renderBadge(bump) {
    var n = cartCountNow;
    $$('[data-cart-count]').forEach(function (b) {
      b.hidden = !n;
      b.textContent = n > 99 ? '99+' : n;
      if (bump && !reduceMotion) { b.classList.remove('is-bump'); void b.offsetWidth; b.classList.add('is-bump'); }
    });
  }
  function renderMini(newId) {
    if (!mini) return Promise.resolve();
    return ocGet(ocUrl('common/cart/info')).then(function (html) {
      var tmp = document.createElement('div');
      tmp.innerHTML = html;
      var fresh = $('[data-minicart]', tmp);
      if (!fresh) return;
      mini.innerHTML = fresh.innerHTML;
      cartCountNow = +fresh.getAttribute('data-count') || 0;
      mini.setAttribute('data-count', cartCountNow);
      if (newId) { var li = $('.minicart__item[data-product-id="' + newId + '"]', mini); li && li.classList.add('is-new'); }
      renderBadge(!!newId);
    }).catch(function () { toast(NO_NET); return false; });
  }
  var miniOpener = null;
  function openMini() {
    if (!mini) return;
    if (!mini.hidden) return;
    setMega(false); closeDrawer();
    miniOpener = document.activeElement;
    mini.hidden = false;
    showOverlay('cart');
    $$('[data-minicart-open]').forEach(function (a) { a.setAttribute('aria-expanded', 'true'); });
    var c = $('[data-minicart-close]', mini); c && c.focus({ preventScroll: true });
  }
  function closeMini() {
    if (!mini || mini.hidden) return;
    mini.hidden = true;
    $$('[data-minicart-open]').forEach(function (a) { a.setAttribute('aria-expanded', 'false'); });
    if (openLayer === 'cart') hideOverlay();
    miniOpener && miniOpener.focus && miniOpener.focus({ preventScroll: true });
  }
  // item: {product_id, qty} або {form: FormData}; onError(текст) — куди показати помилку (інакше — спливаюче повідомлення)
  function addToCart(item, quiet, onError) {
    var data = item.form || { product_id: item.product_id, quantity: item.qty || 1 };
    return ocPost('checkout/cart/add', data).then(function (json) {
      if (json.error || !json.success) {
        // товар з обов'язковими опціями: OpenCart повертає redirect на сторінку товару
        if (json.redirect && !item.form) { location.href = json.redirect; return false; }
        var msg = ocError(json) || 'Не вдалося додати товар у кошик.';
        (onError || toast)(msg);
        return false;
      }
      if (quiet) return true;
      return renderMini(item.product_id).then(function (shown) { if (shown !== false) openMini(); return true; });
    });
  }
  renderBadge(false);
  if (mini) {
    var onCartPage = /page-(cart|checkout)/.test(document.body.className);
    $$('[data-minicart-open]').forEach(function (a) {
      a.setAttribute('aria-expanded', 'false');
      if (onCartPage) return;
      a.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        openMini();
      });
    });
    var miniBusy = false;
    var miniAction = function (route, data, focusSel) {
      if (miniBusy) return;
      miniBusy = true;
      ocPost(route, data).then(function (json) {
        if (!json.error) return renderMini();
        $$('[data-mini="qty"]', mini).forEach(function (i) { i.value = i.defaultValue; });
        toast(ocError(json));
      }).then(function () {
        miniBusy = false;
        var f = (focusSel && $(focusSel, mini)) || $('[data-mini="remove"]', mini) || $('[data-minicart-close]', mini);
        f && f.focus({ preventScroll: true });
      });
    };
    mini.addEventListener('click', function (e) {
      if (e.target.closest('[data-minicart-close]')) { closeMini(); return; }
      var b = e.target.closest('[data-mini]');
      if (!b || b.tagName === 'INPUT') return;
      var key = b.getAttribute('data-key'), act = b.getAttribute('data-mini');
      if (act === 'remove') { miniAction('extension/tiarecolor/ajax/cart_remove', { key: key }); return; }
      var inp = $('[data-mini="qty"][data-key="' + key + '"]', mini);
      var top = Math.max(1, +inp.max || 999), want = (parseInt(inp.value, 10) || 1) + (act === 'plus' ? 1 : -1), v = Math.max(1, Math.min(top, want));
      if (want > top) toast(stockText(top));
      if (v === +inp.value) return;
      miniAction('extension/tiarecolor/ajax/cart_update', { key: key, quantity: v }, '[data-mini="' + act + '"][data-key="' + key + '"]');
    });
    mini.addEventListener('change', function (e) {
      var inp = e.target.closest('[data-mini="qty"]');
      if (!inp) return;
      var key = inp.getAttribute('data-key'), top = Math.max(1, +inp.max || 999), want = parseInt(inp.value, 10) || 1, v = Math.max(1, Math.min(top, want));
      if (want > top) toast(stockText(top));
      inp.value = v;
      if (v === +inp.defaultValue) return;
      miniAction('extension/tiarecolor/ajax/cart_update', { key: key, quantity: v }, '[data-mini="qty"][data-key="' + key + '"]');
    });
  }

  /* ---------- Збільшення фото товару (лайтбокс) ---------- */
  $$('[data-gallery]').forEach(function (g) {
    var main = $('[data-gallery-main]', g);
    var thumbs = $$('[data-gallery-thumb]', g);
    if (!main || typeof HTMLDialogElement !== 'function') return;
    var shown = function () { return thumbs.filter(function (t) { return !t.hidden; }); };
    var photos = function () { return thumbs.length ? shown().map(function (t) { return t.getAttribute('data-full'); }) : [main.getAttribute('src')]; };
    var srcs = photos();
    document.addEventListener('gallery:update', function () { srcs = photos(); if (lb && !lb.open) { lb.remove(); lb = null; } });
    var alt = main.getAttribute('alt') || '';
    var lb, img, count, idx = 0, zoomed = false, base = null, ox = 0.5, oy = 0.5, SCALE = 2.2;
    var activeIndex = function () { var i = shown().findIndex(function (t) { return t.classList.contains('is-active'); }); return i < 0 ? 0 : i; };

    function setOrigin(x, y) {
      ox = Math.max(0, Math.min(1, x)); oy = Math.max(0, Math.min(1, y));
      img.style.transformOrigin = (ox * 100) + '% ' + (oy * 100) + '%';
    }
    function setZoom(on, cx, cy) {
      zoomed = on;
      if (on) {
        base = img.getBoundingClientRect();
        setOrigin((cx - base.left) / base.width, (cy - base.top) / base.height);
        img.style.transform = 'scale(' + SCALE + ')';
      } else {
        img.style.transform = '';
      }
      img.classList.toggle('is-zoomed', on);
      lb.classList.toggle('is-zoomed', on);
      img.setAttribute('aria-label', on ? 'Зменшити фото' : 'Збільшити фото');
    }
    function show(i) {
      idx = (i + srcs.length) % srcs.length;
      if (zoomed) setZoom(false);
      img.classList.add('is-fading');
      var next = srcs[idx];
      var pre = new Image();
      pre.onload = pre.onerror = function () { img.src = next; img.classList.remove('is-fading'); };
      pre.src = next;
      count.textContent = (idx + 1) + ' / ' + srcs.length;
      $$('.lightbox__thumb', lb).forEach(function (t, k) { t.setAttribute('aria-current', String(k === idx)); });
      [idx + 1, idx - 1].forEach(function (k) { (new Image()).src = srcs[(k + srcs.length) % srcs.length]; });
    }
    function build() {
      lb = document.createElement('dialog');
      lb.className = 'lightbox';
      lb.setAttribute('aria-label', 'Фото товару');
      var many = srcs.length > 1;
      lb.innerHTML =
        '<div class="lightbox__bar"><span class="lightbox__count" aria-live="polite"></span>' +
        '<button class="lightbox__close" type="button" aria-label="Закрити"><svg class="icon icon--close" aria-hidden="true"><use href="#i-close"></use></svg></button></div>' +
        '<div class="lightbox__stage">' +
          (many ? '<button class="lightbox__arrow lightbox__arrow--prev" type="button" aria-label="Попереднє фото"><svg class="icon" aria-hidden="true"><use href="#i-arrow-thin-left"></use></svg></button>' : '') +
          '<img class="lightbox__img" src="" alt="' + escHtml(alt) + '" draggable="false">' +
          (many ? '<button class="lightbox__arrow lightbox__arrow--next" type="button" aria-label="Наступне фото"><svg class="icon" aria-hidden="true"><use href="#i-arrow-thin-right"></use></svg></button>' : '') +
        '</div>' +
        (many ? '<div class="lightbox__thumbs">' + srcs.map(function (s, k) {
          return '<button class="lightbox__thumb" type="button" data-k="' + k + '" aria-label="Фото ' + (k + 1) + '"><img src="' + escHtml(s) + '" alt="" loading="lazy"></button>';
        }).join('') + '</div>' : '');
      document.body.appendChild(lb);
      img = $('.lightbox__img', lb); count = $('.lightbox__count', lb);
      var stage = $('.lightbox__stage', lb);
      $('.lightbox__close', lb).addEventListener('click', function () { lb.close(); });
      var prev = $('.lightbox__arrow--prev', lb), next = $('.lightbox__arrow--next', lb);
      prev && prev.addEventListener('click', function () { show(idx - 1); });
      next && next.addEventListener('click', function () { show(idx + 1); });
      $$('.lightbox__thumb', lb).forEach(function (t) { t.addEventListener('click', function () { show(+t.getAttribute('data-k')); }); });
      lb.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight') { e.preventDefault(); show(idx + 1); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); show(idx - 1); }
      });
      lb.addEventListener('close', function () {
        if (zoomed) setZoom(false);
        document.documentElement.classList.remove('has-modal');
        if (thumbs[idx] && !thumbs[idx].classList.contains('is-active')) thumbs[idx].click();
      });
      // миша: клік — збільшити/зменшити, рух — оглядати збільшене фото
      // дотик: подвійний тап — збільшити/зменшити, свайп — гортати, перетягування — оглядати збільшене
      var down = null, lastTap = 0;
      stage.addEventListener('pointerdown', function (e) {
        if (e.target.closest('button')) return;
        down = { x: e.clientX, y: e.clientY, ox: ox, oy: oy, id: e.pointerId, type: e.pointerType, moved: false };
        if (zoomed && e.pointerType !== 'mouse') { img.classList.add('is-panning'); stage.setPointerCapture(e.pointerId); }
      });
      stage.addEventListener('pointermove', function (e) {
        if (zoomed && e.pointerType === 'mouse' && base) {
          setOrigin((e.clientX - base.left) / base.width, (e.clientY - base.top) / base.height);
          return;
        }
        if (!down || e.pointerId !== down.id) return;
        var dx = e.clientX - down.x, dy = e.clientY - down.y;
        if (Math.abs(dx) > 6 || Math.abs(dy) > 6) down.moved = true;
        if (zoomed && base) setOrigin(down.ox - dx / (base.width * (SCALE - 1)), down.oy - dy / (base.height * (SCALE - 1)));
      });
      var up = function (e) {
        if (!down || e.pointerId !== down.id) return;
        var d = down; down = null;
        img.classList.remove('is-panning');
        var dx = e.clientX - d.x;
        if (!d.moved) {
          if (!e.target.closest('.lightbox__img')) { if (!zoomed && d.type === 'mouse') lb.close(); return; }
          if (d.type === 'mouse') { setZoom(!zoomed, e.clientX, e.clientY); return; }
          var now = Date.now();
          if (now - lastTap < 320) { setZoom(!zoomed, e.clientX, e.clientY); lastTap = 0; } else lastTap = now;
          return;
        }
        if (!zoomed && Math.abs(dx) > 50 && srcs.length > 1) show(idx + (dx < 0 ? 1 : -1));
      };
      stage.addEventListener('pointerup', up);
      stage.addEventListener('pointercancel', function () { down = null; img.classList.remove('is-panning'); });
      window.addEventListener('resize', function () { if (zoomed) setZoom(false); });
    }
    function open(i) {
      if (!lb) build();
      show(i);
      document.documentElement.classList.add('has-modal');
      lb.showModal();
    }
    var zoomBtn = $('[data-gallery-zoom]', g);
    zoomBtn && zoomBtn.addEventListener('click', function () { open(activeIndex()); });
    // клік (не перетягування) по головному фото теж відкриває перегляд
    var p0 = null;
    main.addEventListener('pointerdown', function (e) { p0 = { x: e.clientX, y: e.clientY }; });
    main.addEventListener('click', function (e) {
      if (p0 && (Math.abs(e.clientX - p0.x) > 6 || Math.abs(e.clientY - p0.y) > 6)) return;
      open(activeIndex());
    });
  });

  /* ---------- Відгуки: форма «Залишити відгук» і відповідь ---------- */
  var reviewDlg = $('[data-review-dialog]');
  if (reviewDlg && typeof reviewDlg.showModal === 'function' && !$('[data-review-form]', reviewDlg)) {
    // писати ще не можна: пояснення з кнопкою «Увійти» або «Зрозуміло»
    $$('[data-review-open]').forEach(function (b) { b.addEventListener('click', function () { document.documentElement.classList.add('has-modal'); reviewDlg.showModal(); }); });
    reviewDlg.addEventListener('close', function () { document.documentElement.classList.remove('has-modal'); });
    reviewDlg.addEventListener('click', function (e) {
      var r = reviewDlg.getBoundingClientRect();
      var out = e.target === reviewDlg && (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom);
      if (e.target.closest('[data-auth-open]')) history.replaceState(null, '', '#review');   // після входу форма відкриється сама
      if (out || e.target.closest('[data-modal-close]')) reviewDlg.close();
    }, true);
  }
  if (reviewDlg && location.hash === '#review') setTimeout(function () {
    var o = $('[data-review-open]'), t = $('[data-tab-reviews]');
    t && t.click();
    o && o.click();
  }, 300);
  if (reviewDlg && typeof reviewDlg.showModal === 'function' && $('[data-review-form]', reviewDlg)) {
    var rForm = $('[data-review-form]', reviewDlg), rDone = $('[data-review-done]', reviewDlg);
    var rStars = $('.rate__stars', reviewDlg), rHint = $('[data-rate-hint]', reviewDlg), rBox = $('[data-rate]', reviewDlg);
    var HINTS = ['Погано', 'Так собі', 'Нормально', 'Добре', 'Відмінно'];
    var rValue = function () { var c = $('input:checked', rStars); return c ? +c.value : 0; };
    var rShow = function (v) { if (v) rStars.setAttribute('data-show', v); else rStars.removeAttribute('data-show'); rHint.textContent = v ? HINTS[v - 1] : 'Оберіть оцінку'; };
    $$('label', rStars).forEach(function (l, i) { l.addEventListener('mouseenter', function () { rShow(i + 1); }); });
    rStars.addEventListener('mouseleave', function () { rShow(rValue()); });
    rStars.addEventListener('change', function () { rShow(rValue()); rBox.classList.remove('is-invalid'); });
    var openReview = function () {
      rForm.hidden = false; rDone.hidden = true;
      document.documentElement.classList.add('has-modal');
      reviewDlg.showModal();
    };
    $$('[data-review-open]').forEach(function (b) { b.addEventListener('click', openReview); });
    reviewDlg.addEventListener('close', function () { document.documentElement.classList.remove('has-modal'); });
    $$('[data-modal-close]', reviewDlg).forEach(function (b) { b.addEventListener('click', function () { reviewDlg.close(); }); });
    reviewDlg.addEventListener('click', function (e) {
      if (e.target !== reviewDlg) return;
      var r = reviewDlg.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) reviewDlg.close();
    });
    function reviewErrors() {
      $$('.field__error', rForm).forEach(function (n) { n.remove(); });
      var n = 0;
      $$('input[name="name"], textarea[name="text"]', rForm).forEach(function (f) {
        if (f.validity.valid) return;
        var len = f.value.trim().length, min = f.minLength, msg;
        if (f.name === 'name') msg = !len ? 'Вкажіть ім’я' : 'Ім’я — від ' + min + ' символів';
        else msg = !len ? 'Напишіть текст відгуку' : 'Відгук — від ' + min + ' символів, зараз ' + len;
        var s = document.createElement('span');
        s.className = 'field__error'; s.textContent = msg;
        f.closest('.field').appendChild(s); n++;
      });
      var box = $('[data-review-error]', rForm);
      if (box) {
        var miss = [];
        if (!rValue()) miss.push('оцінку');
        if (n) miss.push(n > 1 ? 'поля нижче' : 'поле нижче');
        box.textContent = miss.length ? 'Перевірте ' + miss.join(' і ') + '.' : '';
        box.hidden = !miss.length;
      }
    }
    rForm.addEventListener('input', function (e) {
      var f = e.target, err = f.closest('.field') && $('.field__error', f.closest('.field'));
      if (err && f.validity.valid) err.remove();
    });
    rForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!rForm.checkValidity()) {
        rForm.classList.add('was-validated');
        rBox.classList.toggle('is-invalid', !rValue());
        if (!rValue()) rHint.textContent = 'Оберіть оцінку від 1 до 5';
        reviewErrors();
        var bad = $('input:invalid, textarea:invalid', rForm);
        if (bad) bad.focus();
        return;
      }
      var rErr = $('[data-review-error]', rForm), rBtn = $('button[type="submit"]', rForm);
      if (rErr) rErr.hidden = true;
      rBtn.disabled = true;
      ocPost(rForm.getAttribute('action'), new FormData(rForm)).then(function (json) {
        rBtn.disabled = false;
        if (json.error) { var m = ocError(json); if (rErr) { rErr.textContent = m; rErr.hidden = false; } else toast(m); return; }
        rForm.hidden = true; rDone.hidden = false;
        rForm.reset(); rForm.classList.remove('was-validated'); rShow(0);
        $('button', rDone).focus();
      });
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-review-reply]');
    if (!b) return;
    var rv = b.closest('.p-review');
    var form = $('.reply-form', rv);
    if (form) { form.remove(); b.setAttribute('aria-expanded', 'false'); return; }
    var done = $('.reply-done', rv);
    done && done.remove();
    form = document.createElement('form');
    form.className = 'reply-form';
    form.noValidate = true;
    form.innerHTML =
      '<label class="field"><span class="visually-hidden">Ваша відповідь</span><textarea name="reply" rows="3" minlength="2" placeholder="Ваша відповідь…" required></textarea></label>' +
      '<div class="reply-form__row"><label class="field reply-form__name"><span class="visually-hidden">Ваше ім’я</span><input type="text" name="name" autocomplete="given-name" placeholder="Ваше ім’я" required></label>' +
      '<button class="btn btn--dark btn--sm" type="submit">Надіслати</button><button class="reply-form__cancel" type="button">Скасувати</button></div>';
    rv.appendChild(form);
    b.setAttribute('aria-expanded', 'true');
    $('textarea', form).focus();
    $('.reply-form__cancel', form).addEventListener('click', function () { form.remove(); b.setAttribute('aria-expanded', 'false'); b.focus(); });
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (!form.checkValidity()) { form.classList.add('was-validated'); $(':invalid', form).focus(); return; }
      // TODO: відправка відповіді на бекенд
      var note = document.createElement('p');
      note.className = 'reply-done';
      note.setAttribute('role', 'status');
      note.textContent = 'Дякуємо! Відповідь з’явиться після перевірки модератором.';
      form.replaceWith(note);
      b.setAttribute('aria-expanded', 'false');
    });
  });

  /* ---------- Кнопка «Нагору» ---------- */
  var toTop = $('[data-to-top]');
  if (toTop) {
    toTop.hidden = false;
    var topTick = false;
    var updTop = function () {
      topTick = false;
      var on = window.scrollY > window.innerHeight * 1.2;
      toTop.classList.toggle('is-visible', on);
      toTop.tabIndex = on ? 0 : -1;
      toTop.setAttribute('aria-hidden', String(!on));
    };
    window.addEventListener('scroll', function () { if (!topTick) { topTick = true; requestAnimationFrame(updTop); } }, { passive: true });
    updTop();
    toTop.addEventListener('click', function () {
      scrollToY(0);
      var logo = $('.header__logo');
      logo && logo.focus({ preventScroll: true });
    });
  }

  /* ---------- Якірні посилання при плавній прокрутці ---------- */
  if (lenis) {
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
      var a = e.target.closest('a[href^="#"]');
      if (!a) return;
      var id = a.getAttribute('href').slice(1);
      var target = id && document.getElementById(id);
      if (!target) return;
      e.preventDefault();
      lenis.scrollTo(target, { offset: -16 });
      if (a.classList.contains('skip-link')) { target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true }); }
    });
  }
  /* ---------- Обране (кабінет) ----------
     Сердечко на картці прибирає товар зі списку; «Усе в кошик» кладе всі товари в мінікошик.
     TODO: на CMS — список і видалення через API обраного. */
  var favPage = $('[data-fav-page]');
  if (favPage) {
    var favGrid = $('[data-fav-grid]', favPage), favEmpty = $('[data-fav-empty]', favPage);
    var favCount = $('[data-fav-count]', favPage), favAll = $('[data-fav-all]', favPage);
    var favSync = function () {
      var n = $$('.product-card', favGrid).length;
      favCount.textContent = '(' + n + ')';
      favGrid.hidden = !n; favAll.hidden = !n; favEmpty.hidden = n > 0;
    };
    favGrid.addEventListener('click', function (e) {
      var heart = e.target.closest('.product-card__fav');
      if (!heart) return;
      e.stopPropagation();   // не перемикати сердечко глобальним обробником — картку прибираємо
      var card = heart.closest('.product-card');
      if (card.classList.contains('is-removing')) return;
      var cards = $$('.product-card', favGrid), i = cards.indexOf(card);
      card.classList.add('is-removing');
      var since = Date.now();
      ocPost('extension/tiarecolor/ajax/wishlist', { product_id: card.getAttribute('data-product-id'), remove: 1 }).then(function (json) {
        if (json.error) { card.classList.remove('is-removing'); toast(ocError(json)); return; }
        $$('[data-wishlist-count]').forEach(function (b) { b.hidden = !json.total; b.textContent = json.total; });
        setTimeout(removed, reduceMotion ? 0 : Math.max(0, 320 - (Date.now() - since)));   // анімація картки — 320 мс
      });
      function removed() {
        card.remove();
        favSync();
        var rest = $$('.product-card__fav', favGrid);
        var next = rest[Math.min(i, rest.length - 1)] || $('.btn', favEmpty);
        next && next.focus({ preventScroll: true });
      }
    });
    favAll.addEventListener('click', function () {
      // товари з опціями (відтінок) додаються лише зі сторінки товару, товари без ціни — не додаються
      var cards = $$('.product-card:not([data-options]):not(.is-out)', favGrid).filter(function (c) { return !$('[data-ask-price]', c); });
      var outs = $$('.product-card.is-out', favGrid).length, asks = $$('.product-card:not(.is-out) [data-ask-price]', favGrid).length, opts = $$('.product-card', favGrid).length - cards.length - outs - asks;
      var note = (outs ? 'Товари, яких немає в наявності, у кошик не додано. ' : '') + (asks ? 'Товари без ціни не додано: ціну підкаже менеджер. ' : '') + (opts ? 'Товари з вибором відтінку чи об’єму додайте зі сторінки товару.' : '');
      if (!cards.length) { toast(note); return; }
      favAll.disabled = true;
      cards.reduce(function (p, c) { return p.then(function () { return addToCart(cardItem(c), true); }); }, Promise.resolve())
        .then(function () { return renderMini(cards[0].getAttribute('data-product-id')); })
        .then(function () {
          favAll.disabled = false;
          openMini();
          if (note) toast(note);
        });
    });
  }

  /* ---------- Анімації: поява блоків при прокрутці, лічильники ----------
     Те, що видно одразу, не чіпаємо (там CSS-анімація входу) — без мерехтіння.
     Групи (сітки карток, кроки, переваги) з’являються по черзі. */
  if (!reduceMotion && 'IntersectionObserver' in window) {
    var RV_BLOCK = ['.section-head', '.products-section .slider', '.categories', '.promo__inner', '.verify__inner', '.seo .container',
      '.brands', '.subscribe .container', '.product-tabs', '.p-reviews .section-title', '.rating-summary', '.about-intro', '.about-story',
      '.about-mission', '.contacts-band', '.contact-form', '.contacts-aside', '.info-section', '.vf-form', '.mp-cta', '.loy-title', '.loy-lead',
      '.acc-card', '.discount-banner', '.otable-wrap', '.fav__empty', '.catalog-head', '.filter-pills'].join(',');
    var RV_GROUP = ['.catalog__grid', '.advantages__list', '.reviews__list', '.insta__grid', '.about-stats', '.info-steps', '.loy-levels',
      '.loy-terms', '.mp-perks', '.faq-list', '.p-reviews__list', '.acc-stats', '.addr-grid', '.fav__grid', '.post-grid', '.pages-map'].join(',');
    var fold = window.innerHeight * 0.92;
    var below = function (el) { var r = el.getBoundingClientRect(); return r.height > 0 && r.top > fold; };
    var marked = [];
    $$(RV_BLOCK + ',' + RV_GROUP).forEach(function (el) {
      if (el.closest('[data-rv-done]') || el.closest('.rv')) return;
      el.setAttribute('data-rv-done', '');
      var items = el.matches(RV_GROUP) ? Array.prototype.slice.call(el.children).filter(function (c) {
        return !c.hasAttribute('data-clone') && !c.classList.contains('info-steps__arrow');
      }) : [el];
      items.forEach(function (it) { if (below(it)) { it.classList.add('rv'); marked.push(it); } });
    });
    var rvIO = new IntersectionObserver(function (entries) {
      var hits = entries.filter(function (en) { return en.isIntersecting; }).map(function (en) { return en.target; });
      hits.sort(function (a, b) {
        var ra = a.getBoundingClientRect(), rb = b.getBoundingClientRect();
        return (ra.top - rb.top) || (ra.left - rb.left);
      });
      hits.forEach(function (el, k) {
        rvIO.unobserve(el);
        el.style.setProperty('--rv-d', Math.min(k, 6) * 0.08 + 's');
        el.classList.add('is-in');
        // після появи прибираємо службові класи — повертаються «рідні» transition елемента
        setTimeout(function () { el.classList.remove('rv', 'is-in'); el.style.removeProperty('--rv-d'); }, 1000 + Math.min(k, 6) * 80);
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    marked.forEach(function (el) { rvIO.observe(el); });

    // лічильники: «500+», «1200+», «100%» набігають від нуля, коли видно
    var counters = $$('.about-stat__value');
    if (counters.length) {
      var cIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) return;
          cIO.unobserve(en.target);
          var el = en.target, txt = el.textContent, m = txt.match(/\d[\d\s]*/);
          if (!m) return;
          var target = parseInt(m[0].replace(/\s/g, ''), 10), pre = txt.slice(0, m.index), post = txt.slice(m.index + m[0].length);
          var t0 = null, dur = 1400;
          el.style.minWidth = el.offsetWidth + 'px';
          var step = function (t) {
            if (t0 === null) t0 = t;
            var p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3);
            el.textContent = pre + Math.round(target * e) + post;
            if (p < 1) requestAnimationFrame(step); else { el.textContent = txt; el.style.minWidth = ''; }
          };
          requestAnimationFrame(step);
        });
      }, { threshold: 0.6 });
      counters.forEach(function (el) { cIO.observe(el); });
    }
  }
  /* ---------- Блог: рубрики ---------- */
  $$('[data-blog]').forEach(function (box) {
    var posts = $$('.post-featured, .post-card', box);
    var empty = $('[data-blog-empty]', box);
    box.addEventListener('click', function (e) {
      var b = e.target.closest('[data-filter]');
      if (!b) return;
      var f = b.getAttribute('data-filter'), shown = 0;
      $$('[data-filter]', box).forEach(function (x) {
        x.classList.toggle('is-active', x === b);
        x.setAttribute('aria-pressed', String(x === b));
      });
      // TODO: на CMS рубрика — окрема сторінка/параметр (?cat=...) з пагінацією
      posts.forEach(function (p) {
        var on = f === 'all' || p.getAttribute('data-cat') === f;
        p.hidden = !on;
        if (on) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    });
  });

  /* ---------- Стаття: зміст (підсвічування розділу, згортання на мобільних) ---------- */
  var toc = $('[data-toc]');
  if (toc) {
    var tocBox = $('[data-toc-box]', toc);
    var tocMq = window.matchMedia('(max-width: 1023px)');
    var tocSync = function () { tocBox.open = !tocMq.matches; };
    tocSync();
    tocMq.addEventListener ? tocMq.addEventListener('change', tocSync) : tocMq.addListener(tocSync);
    // на десктопі зміст не згортається
    $('summary', tocBox).addEventListener('click', function (e) { if (!tocMq.matches) e.preventDefault(); });
    var tocLinks = $$('a[href^="#"]', toc);
    var heads = tocLinks.map(function (a) { return document.getElementById(a.getAttribute('href').slice(1)); }).filter(Boolean);
    var setActive = function () {
      var y = window.innerHeight * 0.3, cur = null;
      heads.forEach(function (h) { if (h.getBoundingClientRect().top <= y) cur = h; });
      tocLinks.forEach(function (a) {
        var on = !!cur && a.getAttribute('href') === '#' + cur.id;
        a.classList.toggle('is-active', on);
        if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      });
    };
    var tocTick = false;
    window.addEventListener('scroll', function () { if (!tocTick) { tocTick = true; requestAnimationFrame(function () { tocTick = false; setActive(); }); } }, { passive: true });
    setActive();
    // на мобільних після переходу за пунктом змісту згортаємо його
    tocLinks.forEach(function (a) { a.addEventListener('click', function () { if (tocMq.matches) tocBox.open = false; }); });
  }

  /* ---------- Каталог OpenCart: «Завантажити ще» (наступна сторінка без перезавантаження) ---------- */
  var ocCatalog = $('[data-oc-catalog]');
  if (ocCatalog) {
    // «Назад» із товару: список, доповнений кнопкою «Завантажити ще», — ті самі картки й те саме місце.
    // Картки лежать у sessionStorage, а їхній номер — у записі історії: новий перехід на цю сторінку починається згори
    var ocGrid = $('[data-catalog-grid]', ocCatalog), ocFirst = ocGrid ? ocGrid.children.length : 0;
    var ocMark = ocGrid ? [OC.logged ? 1 : 0, $('.price--master', ocGrid) ? 1 : 0].concat([].map.call(ocGrid.children, function (c) { return c.getAttribute('data-product-id'); })).join('.') : '';
    var listId = function () { return history.state && history.state.tcList; };
    var pageTop = function (el) { var y = 0; while (el) { y += el.offsetTop; el = el.offsetParent; } return y; };   // без урахування анімацій появи
    var listSave = function () {
      if (!ocGrid || !listId() || ocGrid.children.length <= ocFirst) return;
      var cards = [].slice.call(ocGrid.children), more = $('[data-catalog-more]', ocCatalog), count = $('[data-catalog-count]', ocCatalog);
      var at = Math.max(0, cards.findIndex(function (c) { return c.getBoundingClientRect().bottom > 90; }));
      var data = JSON.stringify({ t: Date.now(), m: ocMark, h: cards.slice(ocFirst).map(function (c) { return c.outerHTML; }).join(''), n: more ? more.innerHTML : '', c: count ? count.textContent : '', i: at, y: pageTop(cards[at]) - window.pageYOffset });
      try { sessionStorage.setItem('tc_list_' + listId(), data); } catch (err) {
        // пам'ять вкладки заповнена: старі списки вже не потрібні
        try {
          Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf('tc_list_') === 0) sessionStorage.removeItem(k); });
          sessionStorage.setItem('tc_list_' + listId(), data);
        } catch (err2) { /* приватний режим або список завеликий — сторінка відкриється з початку */ }
      }
    };
    var listRestore = function () {
      var data = null;
      try { data = JSON.parse(sessionStorage.getItem('tc_list_' + listId()) || 'null'); } catch (err) { /* */ }
      if (!data || data.m !== ocMark || Date.now() - data.t > 36e5) return;
      var favs = {}, doc = new DOMParser().parseFromString('<div>' + data.h + '</div>', 'text/html'), more = $('[data-catalog-more]', ocCatalog), count = $('[data-catalog-count]', ocCatalog);
      try { favs = JSON.parse(sessionStorage.getItem('tc_favs') || '{}'); } catch (err) { /* */ }
      [].slice.call(doc.body.firstChild.children).forEach(function (c) {
        var card = document.importNode(c, true), fav = $('.product-card__fav', card), id = card.getAttribute('data-product-id');
        $$('.is-loading, .is-added', card).forEach(function (x) { x.classList.remove('is-loading', 'is-added'); });
        if (fav && id in favs) setFav(fav, favs[id]);
        ocGrid.appendChild(card);
      });
      if (more && data.n) more.innerHTML = data.n; else if (more) more.remove();
      if (count) count.textContent = data.c;
      var moved = false, place = function () {
        var card = ocGrid.children[data.i];
        if (!card || moved) return;
        var y = Math.max(0, pageTop(card) - data.y);
        if (lenis) lenis.resize();   // сторінка щойно стала вищою
        if (lenis) lenis.scrollTo(y, { immediate: true, force: true }); else window.scrollTo({ top: y, behavior: 'instant' });
      };
      ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (ev) { window.addEventListener(ev, function () { moved = true; }, { once: true, passive: true }); });
      if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
      place();
      // повертати «auto» відразу не можна: Chrome після load ще раз прокрутить сторінку сам, на кілька пікселів повз
      window.addEventListener('load', function () { place(); setTimeout(function () { if ('scrollRestoration' in history) history.scrollRestoration = 'auto'; }, 1000); }, { once: true });
    };
    // лише «Назад» / «Вперед» і оновлення сторінки; посилання на цю саму сторінку відкриває список з початку
    var navEntry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (ocGrid && listId()) {
      if (navEntry && navEntry.type === 'navigate') history.replaceState(Object.assign({}, history.state, { tcList: '' }), ''); else listRestore();
    }
    window.addEventListener('pagehide', listSave);
    document.addEventListener('visibilitychange', function () { if (document.hidden) listSave(); });
    ocCatalog.addEventListener('click', function (e) {
      var load = e.target.closest('[data-catalog-load]');
      if (!load) return;
      var grid = $('[data-catalog-grid]', ocCatalog);
      var url = load.getAttribute('data-next');
      if (!grid || !url) return;
      load.classList.add('is-loading'); load.disabled = true;
      ocGet(url).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var cards = $$('[data-catalog-grid] .product-card', doc);
        var first = null;
        cards.forEach(function (c) { var n = document.importNode(c, true); grid.appendChild(n); first = first || n; });
        // пагінація й лічильник — з нової сторінки
        var more = $('[data-catalog-more]', ocCatalog), moreNew = $('[data-catalog-more]', doc);
        if (more && moreNew) more.innerHTML = moreNew.innerHTML; else if (more) more.remove();
        var cnt = $('[data-catalog-count]', ocCatalog), total = $('[data-catalog-count]', doc);
        if (cnt && total) cnt.textContent = total.textContent.replace(/Показано \d+/, 'Показано ' + $$('.product-card', grid).length);
        var t = first && $('.product-card__title a', first);
        t && t.focus({ preventScroll: true });
        if (!listId()) history.replaceState(Object.assign({}, history.state, { tcList: String(Date.now()) }), '');
      }, function () {
        load.classList.remove('is-loading'); load.disabled = false;
        toast('Не вдалося завантажити товари. Спробуйте ще раз.');
      });
    });
  }

  /* ---------- Повторити замовлення (кабінет) ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-reorder]');
    if (!b) return;
    b.disabled = true;
    ocPost('extension/tiarecolor/ajax/reorder', { order_id: b.getAttribute('data-reorder') }).then(function (json) {
      b.disabled = false;
      if (json.redirect) { location.href = json.redirect; return; }
      toast(ocError(json) || 'Не вдалося повторити замовлення.');
    });
  });

  /* ---------- Кнопка зв’язку: часті питання (відповіді з адмінки) і перехід у месенджер ---------- */
  var helper = $('[data-helper]');
  if (helper) {
    var hBtn = $('[data-helper-toggle]', helper), hPanel = $('[data-helper-panel]', helper), hLog = $('[data-helper-log]', helper);
    var hForm = $('[data-helper-form]', helper), hStatus = $('[data-helper-status]', helper), hData = null, hNoAnswer = 0;
    var hScroll = function (el) { hLog.scrollTo({ top: el ? el.offsetTop - 12 : hLog.scrollHeight, behavior: reduceMotion ? 'auto' : 'smooth' }); };
    var hMsg = function (html, me) {
      var m = document.createElement('div');
      m.className = 'helper__msg' + (me ? ' helper__msg--me' : '');
      if (me) m.textContent = html; else m.innerHTML = html;
      hLog.appendChild(m);
      return m;
    };
    var hChips = function (list) {
      $$('.helper__chips', hLog).forEach(function (x) { x.remove(); });
      if (!list.length) return;
      var box = document.createElement('div');
      box.className = 'helper__chips';
      list.forEach(function (c) {
        var b = document.createElement(c.href ? 'a' : 'button');
        b.className = 'helper__chip' + (c.main ? ' helper__chip--main' : '');
        b.textContent = c.text;
        if (c.href) { b.href = c.href; if (/^https?:/.test(c.href)) { b.target = '_blank'; b.rel = 'noopener'; } } else { b.type = 'button'; b.addEventListener('click', c.go); }
        box.appendChild(b);
      });
      hLog.appendChild(box);
    };
    var hManager = function (main) { var m = $('.helper__manager', helper) || $('.helper__link', helper); return m ? [{ text: 'Написати менеджеру', href: m.href, main: main }] : []; };
    var hTopics = function (first) {
      var list = hData.topics.map(function (t) { return { text: t.name, go: function () { hMsg(t.name, true); hQuestions(t); } }; });
      hChips(list.length ? list : hData.items.slice(0, 6).map(hQuestion));
      if (!first) hScroll();
    };
    var hQuestion = function (it) { return { text: it.q, go: function () { hAnswer(it); } }; };
    var hQuestions = function (t) {
      hMsg('Оберіть питання:');
      hChips(hData.items.filter(function (it) { return it.t.indexOf(t.slug) > -1; }).map(hQuestion).concat([{ text: '← Інші теми', go: function () { hTopics(); } }]));
      hScroll();
    };
    var hAnswer = function (it) {
      var me = hMsg(it.q, true);
      hMsg(it.a);
      hChips((hData.topics.length ? [{ text: 'Інше питання', go: function () { hTopics(); } }] : hData.items.filter(function (x) { return x !== it; }).slice(0, 4).map(hQuestion)).concat(hManager()));
      hScroll(me);
    };
    // пошук відповіді: спільні корені слів, без «як», «чи», «для» тощо
    var hWords = function (s) {
      return s.toLowerCase().replace(/<[^>]+>/g, ' ').replace(/['’ʼ`]/g, '').replace(/[^a-zа-яёіїєґ0-9]+/g, ' ').trim().split(' ')
        .filter(function (w) { return w.length > 2 && ['для', 'чи', 'або', 'мені', 'мене', 'ваш', 'ваша', 'ваші', 'вас', 'можна', 'можно', 'який', 'яка', 'які', 'яке', 'какой', 'какая', 'какие', 'как', 'что', 'щоб', 'чтобы', 'при', 'під', 'про', 'это', 'цей'].indexOf(w) < 0; })
        .map(function (w) { return w.length > 6 ? w.slice(0, Math.max(5, w.length - 3)) : w.length > 4 ? w.slice(0, 4) : w; });
    };
    var hFind = function (text) {
      var q = hWords(text);
      if (!q.length) return [];
      return hData.items.map(function (it) {
        var a = hWords(it.q), b = hWords(it.a), s = 0;
        q.forEach(function (w) {
          if (a.some(function (x) { return x.indexOf(w) === 0 || w.indexOf(x) === 0; })) s += 3;
          else if (b.some(function (x) { return x.indexOf(w) === 0; })) s += 1;
        });
        return { it: it, s: s / q.length };
      }).filter(function (x) { return x.s >= 1; }).sort(function (x, y) { return y.s - x.s; }).slice(0, 4);
    };
    hForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var inp = $('input', hForm), v = inp.value.trim();
      if (!v || !hData) { inp.focus(); return; }
      inp.value = '';
      var found = hFind(v);
      if (found.length && (found.length === 1 || found[0].s > found[1].s + 0.9) && found[0].s >= 2) {
        var me = hMsg(v, true);
        hMsg('<b>' + found[0].it.q + '</b>' + found[0].it.a);
        hChips([{ text: 'Інше питання', go: function () { hTopics(); } }].concat(hManager()));
        hScroll(me);
        return;
      }
      hMsg(v, true);
      if (found.length) {
        hMsg('Можливо, ви про це:');
        hChips(found.map(function (x) { return hQuestion(x.it); }).concat(hManager()));
      } else {
        hNoAnswer++;
        hMsg(hNoAnswer > 1 ? 'Тут краще підкаже менеджер — напишіть йому, будь ласка.' : 'Готової відповіді на це немає. Напишіть менеджеру — він допоможе. ' + (hData.note || ''));
        hChips(hManager(true).concat([{ text: 'Часті питання', go: function () { hTopics(); } }]));
      }
      hScroll();
    });
    var hOpen = function (on) {
      hPanel.hidden = !on;
      helper.classList.toggle('is-open', on);
      hBtn.setAttribute('aria-expanded', String(on));
      if (!on) { if (hMain) hMain.href = hMainHref; return; }
      if (!hData) {
        hLog.innerHTML = '<div class="helper__typing" aria-label="Завантаження"><i></i><i></i><i></i></div>';
        ocGet(ocUrl('extension/tiarecolor/ajax/chat')).then(function (t) {
          hLog.innerHTML = '';
          try { hData = JSON.parse(t); } catch (err) { hData = null; }
          if (!hData || hData.error) { hData = null; hMsg('Не вдалося завантажити питання. Напишіть менеджеру — він відповість.'); return; }
          hStatus.textContent = hData.open ? 'На зв’язку зараз' : hData.schedule;
          hStatus.classList.toggle('is-online', !!hData.open);
          hMsg(hData.greeting);
          if (hData.note) hMsg(hData.note);
          hTopics(true);
        }, function () { hLog.innerHTML = ''; hMsg('Не вдалося завантажити питання. Напишіть менеджеру — він відповість.'); });
      }
      if (window.innerWidth >= 768) setTimeout(function () { $('input', hForm).focus({ preventScroll: true }); }, 60);
    };
    hBtn.addEventListener('click', function () { hOpen(hPanel.hidden); });
    // кнопка допомоги (і «нагору») не закриває згоду, підтвердження замовлення та «Купити»: поки вони під нею, вона ховається
    if ($('[data-helper-avoid]')) {
      var hTick = false, hCheck = function () {
        var hAvoid = $$('[data-helper-avoid]');   // щоразу заново: суми на оформленні перемальовуються
        hTick = false;
        [[hBtn, helper], [$('[data-to-top]'), $('[data-to-top]')]].forEach(function (x) {
          if (!x[0]) return;
          var r = x[0].getBoundingClientRect();
          x[1].classList.toggle('is-aside', hAvoid.some(function (el) {
            var q = el.getBoundingClientRect();
            return q.width && q.left < r.right + 6 && q.right > r.left - 6 && q.top < r.bottom + 6 && q.bottom > r.top - 6;
          }));
        });
      };
      var hPlan = function () { if (!hTick) { hTick = true; requestAnimationFrame(hCheck); } };
      ['scroll', 'resize'].forEach(function (ev) { window.addEventListener(ev, hPlan, { passive: true }); });
      helper.addEventListener('transitionend', hPlan);
      hPlan();
    }
    var hFrom = null;   // кнопка «Уточнити ціну», якою відкрили вікно: після закриття фокус повертається на неї
    var hMain = $('.helper__manager', helper), hMainHref = hMain && hMain.href;   // велика кнопка внизу вікна: поки питають про ціну, теж із готовим текстом
    var hClose = function () { hOpen(false); (hFrom && hFrom.getClientRects().length ? hFrom : hBtn).focus({ preventScroll: true }); hFrom = null; };
    $('[data-helper-close]', helper).addEventListener('click', hClose);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !hPanel.hidden) hClose(); });
    document.addEventListener('click', function (e) { if (!hPanel.hidden && window.innerWidth >= 768 && !helper.contains(e.target) && document.contains(e.target)) hOpen(false); });
    // «Уточнити ціну» (товар ще без ціни): вікно допомоги з готовим питанням про цей товар, відповідає менеджер
    var hDraft = function (href, text) {
      var t = encodeURIComponent(text), add = function (name) { return href + (href.indexOf('?') < 0 ? '?' : '&') + name + '=' + t; };
      return /^https?:\/\/(t\.me|telegram\.me|wa\.me|api\.whatsapp\.com)\//i.test(href) ? add('text') : /^viber:/i.test(href) ? add('draft') : '';
    };
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ask-price]');
      if (!b || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      var sku = b.getAttribute('data-ask-sku'), what = b.getAttribute('data-ask-price') + (sku ? ' (артикул ' + sku + ')' : '');
      hFrom = b;
      hOpen(true);
      var tries = 0, wait = setInterval(function () {
        if (!hData && ++tries < 60 && $('.helper__typing', hLog)) return;
        clearInterval(wait);
        if (hPanel.hidden || hFrom !== b) return;
        var me = hMsg('Яка ціна: ' + what + '?', true), m = hManager(true)[0], link = m && hDraft(hMainHref || m.href, 'Добрий день! Яка ціна: ' + what + '?');
        hMsg(link ? 'Ціну підкаже менеджер. Натисніть кнопку — питання про цей товар уже буде в повідомленні.' : 'Ціну підкаже менеджер — напишіть йому назву товару.');
        if (m) hChips([{ text: m.text, href: link || m.href, main: true }]);
        if (hMain && link) hMain.href = link;
        hScroll(me);
      }, 100);
    });
  }

  /* ---------- Відео: вікно з плеєром (файл сайту або YouTube / Vimeo / Instagram / TikTok) ---------- */
  var videoDlg = null;
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-video]');
    if (!a || e.ctrlKey || e.metaKey || typeof HTMLDialogElement !== 'function') return;
    e.preventDefault();
    if (!videoDlg) {
      videoDlg = document.createElement('dialog');
      videoDlg.className = 'video-box';
      videoDlg.innerHTML = '<button class="video-box__close" type="button" aria-label="Закрити"><svg class="icon" aria-hidden="true"><use href="#i-close"></use></svg></button><div class="video-box__stage"></div>';
      document.body.appendChild(videoDlg);
      videoDlg.addEventListener('click', function (ev) { if (ev.target === videoDlg || ev.target.closest('.video-box__close')) videoDlg.close(); });
      videoDlg.addEventListener('close', function () { $('.video-box__stage', videoDlg).innerHTML = ''; document.documentElement.classList.remove('has-modal'); });
    }
    var stage = $('.video-box__stage', videoDlg), file = a.getAttribute('data-file'), title = a.getAttribute('aria-label') || 'Відео', el;
    if (file) {
      el = document.createElement('video');
      el.controls = true; el.autoplay = true; el.playsInline = true; el.src = file;
    } else {
      el = document.createElement('iframe');
      el.src = a.getAttribute('data-embed');
      el.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
      el.allowFullscreen = true;
      el.referrerPolicy = 'strict-origin-when-cross-origin';
    }
    el.title = title;
    stage.innerHTML = '';
    stage.appendChild(el);
    videoDlg.setAttribute('aria-label', title);
    videoDlg.classList.toggle('is-tall', a.hasAttribute('data-tall'));
    videoDlg.classList.toggle('is-file', !!file);
    document.documentElement.classList.add('has-modal');
    videoDlg.showModal();
  });

  /* ---------- Ширина смуги прокрутки: коли меню, кошик чи вікно її ховає, сторінка не зсувається вбік (Windows) ---------- */
  var barWidth = function () {
    var root = document.documentElement;
    if (root.classList.contains('has-modal') || document.body.classList.contains('is-locked')) return;
    root.style.setProperty('--sbw', Math.max(0, window.innerWidth - root.clientWidth) + 'px');
  };
  ['load', 'resize', 'pointerdown', 'keydown'].forEach(function (name) { window.addEventListener(name, barWidth, { capture: true, passive: true }); });
  barWidth();

  /* ---------- Повернення: товар зі списку заповнює номер замовлення, назву й артикул ---------- */
  var retForm = $('[data-return-form]');
  if (retForm) {
    var retSel = $('[data-return-product]', retForm);
    var retSet = function (n, v) { var f = retForm.elements[n]; if (f) { f.value = v; clearFieldError(f); } };
    var retLoose = function () { retSet('product_id', ''); retSet('date_ordered', ''); retForm.elements.quantity.removeAttribute('max'); };
    var retFill = function () {
      var o = retSel.options[retSel.selectedIndex];
      // «Оберіть товар» — поля попереднього товару звільняються
      if (!o || !o.value) { retLoose(); ['order_id', 'product', 'model'].forEach(function (n) { retSet(n, ''); }); retSet('quantity', 1); return; }
      retSet('product_id', o.value); retSet('order_id', o.getAttribute('data-order')); retSet('date_ordered', o.getAttribute('data-date'));
      retSet('product', o.getAttribute('data-name')); retSet('model', o.getAttribute('data-model'));
      retForm.elements.quantity.max = o.getAttribute('data-qty');
      retSet('quantity', Math.min(+retForm.elements.quantity.value || 1, +o.getAttribute('data-qty') || 1));
    };
    if (retSel) {
      retSel.addEventListener('change', retFill);
      if (retSel.value && !retForm.elements.product.value) retFill();
      else if (retSel.value) retForm.elements.quantity.max = retSel.options[retSel.selectedIndex].getAttribute('data-qty');
      // номер замовлення, назву чи артикул виправили вручну — це вже інший товар, ніж обрано у списку
      retForm.addEventListener('input', function (e) {
        if (['order_id', 'product', 'model'].indexOf(e.target.name) < 0 || !retSel.value) return;
        retSel.value = '';
        retLoose();
      });
    }
    // «…(вкажіть у коментарі)» — тоді коментар обов'язковий
    var retNote = function () {
      var r = $('[name="return_reason_id"]:checked', retForm), c = retForm.elements.comment;
      if (c) c.setCustomValidity(r && /коментар/i.test(r.closest('label').textContent) && !c.value.trim() ? 'Опишіть, будь ласка, що сталося.' : '');
    };
    retForm.addEventListener('submit', function (e) { retNote(); if (!checkForm(retForm)) e.preventDefault(); });
  }
  $$('.reset-form').forEach(function (form) {
    form.noValidate = true;
    form.addEventListener('submit', function (e) {
      var a = form.elements.password, b = form.elements.confirm;
      b.setCustomValidity(b.value && a.value !== b.value ? 'Паролі не збігаються' : '');
      if (!checkForm(form)) e.preventDefault();
    });
  });

  /* ---------- Відгуки: сторінки без перезавантаження ---------- */
  var reviewsList = $('[data-reviews-list]');
  if (reviewsList) {
    reviewsList.addEventListener('click', function (e) {
      var a = e.target.closest('[data-reviews-pager] a');
      if (!a) return;
      e.preventDefault();
      reviewsList.classList.add('is-loading');
      ocGet(a.href).then(function (html) {
        reviewsList.innerHTML = html;
        reviewsList.classList.remove('is-loading');
        reviewsList.scrollIntoView({ block: 'start', behavior: reduceMotion ? 'auto' : 'smooth' });
      }, function () { reviewsList.classList.remove('is-loading'); toast(NO_NET); });
    });
  }
})();
