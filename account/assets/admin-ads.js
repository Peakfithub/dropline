/* Owner dashboard, ad form: show the fields for the chosen ad type and only the types the chosen spot allows. */
(function () {
  var place = document.getElementById('adPlace'), kind = document.getElementById('adKind');
  if (!place || !kind) return;
  var size = document.getElementById('adSize'), hint = document.getElementById('adKindHint');
  var HINTS = { image: 'Upload a banner and choose where it links.', text: 'A headline, short text and a button, styled to match the page.', code: 'Paste code from an ad network or affiliate program.' };
  function update() {
    var opt = place.options[place.selectedIndex], allowed = (opt.getAttribute('data-kinds') || '').split(',');
    size.textContent = 'Best size: ' + (opt.getAttribute('data-size') || '');
    [].forEach.call(kind.options, function (o) { o.disabled = allowed.indexOf(o.value) < 0; });
    if (allowed.indexOf(kind.value) < 0) kind.value = allowed[0];
    hint.textContent = HINTS[kind.value] || '';
    [].forEach.call(document.querySelectorAll('.kindbox'), function (b) {
      b.hidden = (' ' + b.getAttribute('data-kind') + ' ').indexOf(' ' + kind.value + ' ') < 0;
    });
  }
  place.addEventListener('change', update);
  kind.addEventListener('change', update);
  update();
})();
