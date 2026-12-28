/* Tiarecolor: місто, відділення й вулиця «Нової Пошти» зі списку — налаштування доставки та накладна в замовленні.
   [data-np="city|point|street"] — поле, [data-np-ref="settlement|city|point"] — приховані коди; спосіб — [data-np-kind] (branch, locker, courier). */
window.tcNp = function (box, url) {
  var $box = $(box);
  var esc = function (t) { return $('<i>').text(t).html(); };
  var ref = function (name, value) { var h = $box.find('[data-np-ref="' + name + '"]'); if (value !== undefined) h.val(value); return h.val() || ''; };
  var kind = function () { return $box.find('[data-np-kind]').val() || 'branch'; };

  $box.find('[data-np]').each(function () {
    var input = $(this), what = input.attr('data-np'), items = {}, shown = null;
    input.autocomplete({
      source: function (q, response) {
        // обраного не шукаємо: показуємо весь список
        var params = what === 'city' ? { what: 'city', q: q } : (what === 'street' ? { what: 'street', settlement: ref('settlement'), q: q } : { what: kind(), settlement: ref('settlement'), city: ref('city'), q: q === shown ? '' : q });
        if ((what !== 'point' && q.length < 2) || (what === 'city' && q === shown) || (what !== 'city' && !params.settlement)) { response([]); return; }
        $.ajax({ url: url, data: params, dataType: 'json' }).done(function (json) {
          items = {};
          response($.map(json.rows || [], function (r) { items[r.value] = r; return { value: r.value, label: esc(r.label) }; }));
          input.next('.dropdown-menu').css({ maxHeight: 320, overflow: 'auto', maxWidth: '100%' });
        });
      },
      select: function (item) {
        var r = items[item.value];
        if (!r) return;
        input.val(r.name); shown = r.name;
        if (what === 'city') {
          if (ref('settlement') !== r.value) { ref('point', ''); $box.find('[data-np="point"], [data-np="street"]').val(''); }
          ref('settlement', r.value); ref('city', r.city);
        } else if (what === 'point') ref('point', r.value);
        this.hide();
      }
    });
    shown = what === 'street' || ref(what === 'city' ? 'settlement' : 'point') ? input.val() : null;
    input.on('input', function () {
      if (what === 'city') { ref('settlement', ''); ref('city', ''); ref('point', ''); }
      if (what === 'point') ref('point', '');
    });
  });
  $box.find('[data-np-kind]').on('change', function () {
    $box.find('[data-np-for]').each(function () { $(this).toggle($(this).attr('data-np-for').split(' ').indexOf(kind()) !== -1); });
    if (this.tcReady) { ref('point', ''); $box.find('[data-np="point"]').val(''); }
    this.tcReady = true;
  }).trigger('change');
};
