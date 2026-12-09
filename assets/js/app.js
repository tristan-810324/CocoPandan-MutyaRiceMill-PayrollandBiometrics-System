/*
 * Mutya Rice Mill portal - small progressive enhancements.
 * Every page works without this file; it only makes things smoother.
 * No inline scripts are used anywhere (Content-Security-Policy: script-src 'self').
 */
(function () {
  'use strict';

  var doc = document;

  function ready(fn) {
    if (doc.readyState !== 'loading') { fn(); } else { doc.addEventListener('DOMContentLoaded', fn); }
  }

  function closest(el, selector) {
    while (el && el.nodeType === 1) {
      if (el.matches(selector)) { return el; }
      el = el.parentElement;
    }
    return null;
  }

  function submitForm(form, submitter) {
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit(submitter || undefined);
      return;
    }
    if (submitter && submitter.name) {
      var hidden = doc.createElement('input');
      hidden.type = 'hidden';
      hidden.name = submitter.name;
      hidden.value = submitter.value;
      form.appendChild(hidden);
    }
    form.submit();
  }

  ready(function () {
    var body = doc.body;

    // ------------------------------------------------------------------
    // Sidebar drawer (phones and tablets)
    // ------------------------------------------------------------------
    var drawerToggle = doc.querySelector('[data-drawer-toggle]');
    var backdrop = doc.querySelector('[data-drawer-close]');
    function setDrawer(open) {
      body.classList.toggle('drawer-open', open);
      if (drawerToggle) { drawerToggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
      if (backdrop) { backdrop.hidden = !open; }
    }
    if (drawerToggle) {
      drawerToggle.addEventListener('click', function () { setDrawer(!body.classList.contains('drawer-open')); });
    }
    if (backdrop) { backdrop.addEventListener('click', function () { setDrawer(false); }); }

    // ------------------------------------------------------------------
    // Dropdowns and popovers built with <details>: close on outside click / Esc
    // ------------------------------------------------------------------
    function closeDropdowns(except) {
      var open = doc.querySelectorAll('details.dropdown[open], details.popover-form[open]');
      for (var i = 0; i < open.length; i++) {
        if (open[i] !== except && !open[i].contains(except)) { open[i].removeAttribute('open'); }
      }
    }
    doc.addEventListener('click', function (e) {
      closeDropdowns(closest(e.target, 'details.dropdown, details.popover-form'));
    });
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        setDrawer(false);
        closeDropdowns(null);
      }
    });

    // ------------------------------------------------------------------
    // Toast messages
    // ------------------------------------------------------------------
    var toasts = doc.querySelectorAll('.toast');
    Array.prototype.forEach.call(toasts, function (toast, index) {
      var remove = function () {
        toast.classList.add('leaving');
        setTimeout(function () { if (toast.parentNode) { toast.parentNode.removeChild(toast); } }, 260);
      };
      var btn = toast.querySelector('[data-dismiss]');
      if (btn) { btn.addEventListener('click', remove); }
      if (!toast.classList.contains('toast-error') && !toast.classList.contains('toast-warning')) {
        setTimeout(remove, 6000 + index * 600);
      }
    });

    // ------------------------------------------------------------------
    // Confirm dialog for important actions + no double submit
    // ------------------------------------------------------------------
    var dialog = doc.getElementById('confirm-dialog');
    function askConfirm(message, okLabel, tone, onOk) {
      if (!dialog || typeof dialog.showModal !== 'function') {
        if (window.confirm(message)) { onOk(); }
        return;
      }
      var text = dialog.querySelector('[data-confirm-text]');
      var ok = dialog.querySelector('[data-confirm-ok]');
      if (text) { text.textContent = message; }
      if (ok) {
        if (!ok.dataset.defaultLabel) { ok.dataset.defaultLabel = ok.textContent; }
        ok.textContent = okLabel || ok.dataset.defaultLabel;
        ok.className = 'btn ' + (tone === 'danger' ? 'btn-danger' : 'btn-primary');
      }
      dialog.returnValue = '';
      var handler = function () {
        dialog.removeEventListener('close', handler);
        if (dialog.returnValue === 'ok') { onOk(); }
      };
      dialog.addEventListener('close', handler);
      dialog.showModal();
      if (ok) { ok.focus(); }
    }

    doc.addEventListener('submit', function (e) {
      var form = e.target;
      if (!(form instanceof HTMLFormElement) || (form.getAttribute('method') || '').toLowerCase() === 'dialog') { return; }
      var submitter = e.submitter || null;
      var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
      if (message && form.dataset.confirmed !== '1') {
        e.preventDefault();
        var okLabel = (submitter && submitter.getAttribute('data-confirm-ok')) || form.getAttribute('data-confirm-ok');
        var tone = (submitter && submitter.getAttribute('data-confirm-tone')) || form.getAttribute('data-confirm-tone');
        askConfirm(message, okLabel, tone, function () {
          form.dataset.confirmed = '1';
          submitForm(form, submitter);
          setTimeout(function () { form.dataset.confirmed = ''; }, 500);
        });
        return;
      }
      if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }
      if (form.dataset.submitting === '1') {
        e.preventDefault();
        return;
      }
      form.dataset.submitting = '1';
      var btn = submitter || form.querySelector('[type="submit"]');
      if (btn && !form.hasAttribute('data-no-loading')) { btn.classList.add('is-loading'); }
      // Downloads do not leave the page: allow submitting again after a while
      setTimeout(function () {
        form.dataset.submitting = '';
        if (btn) { btn.classList.remove('is-loading'); }
      }, form.hasAttribute('data-download') ? 1500 : 10000);
    });

    // Back/forward cache: reset loading buttons
    window.addEventListener('pageshow', function () {
      var loading = doc.querySelectorAll('.is-loading');
      for (var i = 0; i < loading.length; i++) { loading[i].classList.remove('is-loading'); }
      var forms = doc.querySelectorAll('form[data-submitting="1"]');
      for (var j = 0; j < forms.length; j++) { forms[j].dataset.submitting = ''; }
    });

    // ------------------------------------------------------------------
    // Filters that apply as soon as they change
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-autosubmit]'), function (el) {
      el.addEventListener('change', function () { if (el.form) { submitForm(el.form, null); } });
    });

    // ------------------------------------------------------------------
    // Clickable table rows (the row also contains a real link)
    // ------------------------------------------------------------------
    doc.addEventListener('click', function (e) {
      var row = closest(e.target, 'tr[data-href]');
      if (!row || closest(e.target, 'a, button, input, select, textarea, label, summary, details, form')) { return; }
      window.location.href = row.getAttribute('data-href');
    });

    // ------------------------------------------------------------------
    // Show / hide password
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-toggle-password]'), function (btn) {
      var input = doc.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) { return; }
      btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        var icon = btn.querySelector('i');
        if (icon) { icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'; }
      });
    });

    // Live password rules checklist
    Array.prototype.forEach.call(doc.querySelectorAll('[data-pw-checklist]'), function (input) {
      var list = doc.getElementById(input.getAttribute('data-pw-checklist'));
      if (!list) { return; }
      var update = function () {
        var v = input.value;
        var rules = { length: v.length >= 8, letter: /[A-Za-z]/.test(v), digit: /\d/.test(v) };
        Array.prototype.forEach.call(list.querySelectorAll('[data-rule]'), function (li) {
          var ok = !!rules[li.getAttribute('data-rule')];
          li.classList.toggle('ok', ok);
          var i = li.querySelector('i');
          if (i) { i.className = ok ? 'fa-solid fa-circle-check' : 'fa-regular fa-circle'; }
        });
      };
      input.addEventListener('input', update);
      update();
    });

    // One-time code field: digits only
    Array.prototype.forEach.call(doc.querySelectorAll('[data-otp]'), function (input) {
      input.addEventListener('input', function () {
        var digits = input.value.replace(/\D+/g, '').slice(0, 6);
        if (digits !== input.value) { input.value = digits; }
      });
    });

    // ------------------------------------------------------------------
    // Countdown (resend code buttons)
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-countdown]'), function (el) {
      var seconds = parseInt(el.getAttribute('data-countdown'), 10) || 0;
      var target = el.getAttribute('data-countdown-target') ? doc.getElementById(el.getAttribute('data-countdown-target')) : null;
      var label = el.querySelector('[data-countdown-text]');
      var tick = function () {
        if (seconds <= 0) {
          el.hidden = true;
          if (target) { target.disabled = false; target.removeAttribute('aria-disabled'); }
          return;
        }
        if (label) { label.textContent = String(seconds); }
        seconds -= 1;
        setTimeout(tick, 1000);
      };
      if (target && seconds > 0) { target.disabled = true; target.setAttribute('aria-disabled', 'true'); }
      tick();
    });

    // ------------------------------------------------------------------
    // Select all checkboxes
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-check-all]'), function (master) {
      var name = master.getAttribute('data-check-all');
      var scope = master.form || doc;
      master.addEventListener('change', function () {
        Array.prototype.forEach.call(scope.querySelectorAll('input[type="checkbox"][name="' + name + '"]'), function (box) {
          if (!box.disabled) { box.checked = master.checked; }
        });
      });
    });

    // ------------------------------------------------------------------
    // Show a block only when a field has one of the given values
    // data-show-when="field_name:value1,value2"
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-show-when]'), function (block) {
      var spec = block.getAttribute('data-show-when').split(':');
      var form = closest(block, 'form') || doc;
      var fields = form.querySelectorAll('[name="' + spec[0] + '"]');
      var values = (spec[1] || '').split(',');
      var update = function () {
        var current = '';
        Array.prototype.forEach.call(fields, function (f) {
          if ((f.type === 'radio' || f.type === 'checkbox')) { if (f.checked) { current = f.value; } } else { current = f.value; }
        });
        var show = values.indexOf(current) !== -1;
        block.hidden = !show;
        Array.prototype.forEach.call(block.querySelectorAll('input, select, textarea'), function (input) {
          if (input.hasAttribute('data-required-when-shown')) { input.required = show; }
        });
      };
      Array.prototype.forEach.call(fields, function (f) { f.addEventListener('change', update); f.addEventListener('input', update); });
      update();
    });

    // Half-day choice only makes sense for one date
    Array.prototype.forEach.call(doc.querySelectorAll('[data-same-day]'), function (block) {
      var ids = block.getAttribute('data-same-day').split(',');
      var a = doc.getElementById(ids[0]);
      var b = doc.getElementById(ids[1]);
      if (!a || !b) { return; }
      var update = function () {
        var same = a.value !== '' && (b.value === '' || a.value === b.value);
        block.hidden = !same;
        if (!same) {
          var none = block.querySelector('input[value="none"]');
          if (none) { none.checked = true; }
        }
      };
      a.addEventListener('change', update);
      b.addEventListener('change', update);
      update();
    });

    // Keep "end date" on or after "start date"
    Array.prototype.forEach.call(doc.querySelectorAll('[data-min-from]'), function (end) {
      var start = doc.getElementById(end.getAttribute('data-min-from'));
      if (!start) { return; }
      var update = function () {
        if (start.value) {
          end.min = start.value;
          if (!end.value || end.value < start.value) { end.value = start.value; end.dispatchEvent(new Event('change')); }
        }
      };
      start.addEventListener('change', update);
    });

    // ------------------------------------------------------------------
    // Live preview (leave request): server returns an HTML snippet
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('form[data-preview-url]'), function (form) {
      var box = form.querySelector('[data-preview]') || doc.querySelector('[data-preview]');
      if (!box || typeof window.fetch !== 'function') { return; }
      var timer = null;
      var last = '';
      var run = function () {
        var params = new URLSearchParams();
        Array.prototype.forEach.call(form.querySelectorAll('[data-preview-field]'), function (f) {
          if ((f.type === 'radio' || f.type === 'checkbox') && !f.checked) { return; }
          params.append(f.name, f.value);
        });
        var query = params.toString();
        if (query === last) { return; }
        last = query;
        var url = form.getAttribute('data-preview-url');
        url += (url.indexOf('?') === -1 ? '?' : '&') + query;
        box.setAttribute('aria-busy', 'true');
        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            box.removeAttribute('aria-busy');
            if (data && typeof data.html === 'string') { box.innerHTML = data.html; }
          })
          .catch(function () { box.removeAttribute('aria-busy'); });
      };
      Array.prototype.forEach.call(form.querySelectorAll('[data-preview-field]'), function (f) {
        f.addEventListener('change', function () { clearTimeout(timer); timer = setTimeout(run, 150); });
      });
      run();
    });

    // ------------------------------------------------------------------
    // Copy to clipboard
    // ------------------------------------------------------------------
    Array.prototype.forEach.call(doc.querySelectorAll('[data-copy]'), function (btn) {
      btn.addEventListener('click', function () {
        var source = doc.querySelector(btn.getAttribute('data-copy'));
        if (!source) { return; }
        var text = source.value !== undefined ? source.value : source.textContent;
        var done = function () {
          var original = btn.getAttribute('data-label') || btn.textContent;
          btn.setAttribute('data-label', original);
          btn.textContent = btn.getAttribute('data-copied') || 'Copied';
          setTimeout(function () { btn.textContent = original; }, 1800);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done);
        } else if (source.select) {
          source.select();
          try { doc.execCommand('copy'); done(); } catch (err) { /* ignore */ }
        }
      });
    });

    // Print buttons
    Array.prototype.forEach.call(doc.querySelectorAll('[data-print]'), function (btn) {
      btn.addEventListener('click', function () { window.print(); });
    });

    // File size check before upload
    Array.prototype.forEach.call(doc.querySelectorAll('input[type="file"][data-max-mb]'), function (input) {
      input.addEventListener('change', function () {
        var max = parseFloat(input.getAttribute('data-max-mb')) * 1024 * 1024;
        var msg = input.getAttribute('data-too-big') || 'File is too big.';
        if (input.files && input.files[0] && input.files[0].size > max) {
          input.setCustomValidity(msg);
          input.reportValidity();
          input.value = '';
          input.setCustomValidity('');
        }
      });
    });

    // Move focus to an error summary so screen readers announce it
    var focusTarget = doc.querySelector('[data-focus]');
    if (focusTarget) { focusTarget.focus(); }
  });
})();
