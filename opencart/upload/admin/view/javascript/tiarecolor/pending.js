/* Tiarecolor: після завантаження сторінки просить сайт перевірити незавершені онлайн-оплати; адреса — у параметрі u */
(function () {
  var s = document.currentScript, url = s && new URL(s.src).searchParams.get('u');
  if (url) window.addEventListener('load', function () { fetch(url, { credentials: 'omit' }).catch(function () { /* наступного разу */ }); });
})();
