/**
 * Tiarecolor — великі форми адмінки без втрати даних.
 * PHP приймає за один раз не більше max_input_vars полів (на хостингах зазвичай 1000) і мовчки відкидає решту. У товарі зі 125 відтінками полів
 * понад 1300: після «Зберегти» зникали б останні відтінки, ціна майстра й адреса сторінки; в опції «Відтінок» — назви відтінків.
 * Тому велика форма перед відправкою складається в одне поле tc_packed (JSON), а extension/module/tiarecolor/unpack розкладає його назад у POST.
 */
(function ($) {
  if (!$) return;
  var LIMIT = 700;

  $(document).on('submit', 'form', function (e) {
    var form = this;
    if (e.isDefaultPrevented() || form.tcPacked || (form.method || '').toLowerCase() !== 'post') return;

    var fields = $(form).serializeArray();
    if (fields.length < LIMIT) return;

    var packed = document.createElement('input');
    packed.type = 'hidden';
    packed.name = 'tc_packed';
    packed.value = JSON.stringify(fields.map(function (f) { return [f.name, f.value]; }));

    // решта полів не надсилається (файли — як завжди); після відправки все вмикається назад: сторінка могла лишитись відкритою
    var off = [].filter.call(form.elements, function (el) { return el.name && el.type !== 'file' && !el.disabled; });
    off.forEach(function (el) { el.disabled = true; });
    form.appendChild(packed);
    form.tcPacked = true;

    setTimeout(function () {
      off.forEach(function (el) { el.disabled = false; });
      form.removeChild(packed);
      form.tcPacked = false;
    }, 0);
  });
})(window.jQuery);
