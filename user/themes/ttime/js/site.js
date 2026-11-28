/* OS-aware download: mark the visitor's platform, put it first, pick the
   right CPU build. Without JavaScript all three platforms are listed. */
document.addEventListener('DOMContentLoaded', function () {
  var list = document.querySelector('.platforms');
  if (list) {
    var ua = navigator.userAgent || '';
    var plat = navigator.platform || '';
    var os = null;
    if (/Android|iPhone|iPad|iPod/i.test(ua)) os = null;
    else if (/Mac/i.test(plat) || /Mac OS X/i.test(ua)) os = 'mac';
    else if (/Win/i.test(plat) || /Windows/i.test(ua)) os = 'windows';
    else if (/Linux|X11/i.test(plat + ua)) os = 'linux';

    var card = os && list.querySelector('[data-os="' + os + '"]');
    if (card) {
      card.classList.add('is-suggested');
      list.insertBefore(card, list.firstChild);
    }

    // On Windows and Linux, swap the primary and alternative builds for ARM.
    var uad = navigator.userAgentData;
    if (card && (os === 'windows' || os === 'linux') && uad && uad.getHighEntropyValues) {
      uad.getHighEntropyValues(['architecture']).then(function (h) {
        if (!/arm/i.test(h.architecture || '')) return;
        var primary = card.querySelector('.btn[data-arch="x64"]');
        var other = card.querySelector('.alt a[data-arch="arm64"]');
        if (primary && other) {
          var pHref = primary.href, pText = primary.textContent;
          primary.href = other.href; primary.textContent = other.textContent.replace(/^Also: /, '');
          primary.setAttribute('data-arch', 'arm64');
          other.href = pHref; other.textContent = pText; other.setAttribute('data-arch', 'x64');
        }
      }).catch(function () {});
    }
  }

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var block = document.querySelector(btn.getAttribute('data-copy'));
      if (!block || !navigator.clipboard) return;
      navigator.clipboard.writeText(block.innerText.replace(/\n+$/, '') + '\n').then(function () {
        var old = btn.textContent;
        btn.textContent = 'Copied';
        setTimeout(function () { btn.textContent = old; }, 1500);
      });
    });
  });
});
