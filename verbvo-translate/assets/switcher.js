(function () {
  function close(box) {
    var toggle = box.querySelector('.verbvo-toggle');
    var menu = box.querySelector('.verbvo-menu');
    if (!toggle || !menu) return;
    menu.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
  }

  document.addEventListener('click', function (e) {
    var toggle = e.target.closest && e.target.closest('.verbvo-toggle');
    document.querySelectorAll('.verbvo-switcher').forEach(function (box) {
      if (toggle && box.contains(toggle)) {
        var menu = box.querySelector('.verbvo-menu');
        var open = menu.hidden;
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) {
          var first = menu.querySelector('a[aria-current]') || menu.querySelector('a');
          if (first) first.focus();
        }
      } else if (!box.contains(e.target)) {
        close(box);
      }
    });

    // Remember the choice, so visitors aren't sent to their browser's language again.
    var link = e.target.closest && e.target.closest('a[data-verbvo-lang]');
    if (link) document.cookie = 'verbvo_lang=' + link.getAttribute('data-verbvo-lang') + ';path=/;max-age=31536000;samesite=lax';
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.verbvo-switcher').forEach(function (box) {
      var menu = box.querySelector('.verbvo-menu');
      if (menu && !menu.hidden) {
        close(box);
        var toggle = box.querySelector('.verbvo-toggle');
        if (toggle) toggle.focus();
      }
    });
  });
})();
