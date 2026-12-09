/* Leave form: live credit and approval preview (docs/system-flow.md 6.2 to 6.4).
   Reads the leave fields, asks employee/leave-preview.php, and draws the answer with textContent only.
   The server checks everything again when the form is sent. Without JavaScript the form still works. */
(function () {
  'use strict';

  var form = document.querySelector('form[data-leave-form]');
  var panel = document.getElementById('leave-preview');
  if (!form || !panel || !window.fetch) {
    return;
  }

  var endpoint = panel.getAttribute('data-url');
  var texts = {
    empty: panel.getAttribute('data-empty') || '',
    checking: panel.getAttribute('data-checking') || '',
    error: panel.getAttribute('data-error') || ''
  };
  var timer = null;
  var run = 0;

  function field(name) {
    var el = form.elements.namedItem(name);
    return el ? String(el.value || '') : '';
  }

  function line(text, tone) {
    var p = document.createElement('p');
    p.className = 'preview-line preview-' + (tone || 'info');
    p.textContent = text;
    return p;
  }

  function chips(labels) {
    var wrap = document.createElement('div');
    wrap.className = 'chips';
    labels.forEach(function (label) {
      var chip = document.createElement('span');
      chip.className = 'chip';
      chip.textContent = label;
      wrap.appendChild(chip);
    });
    return wrap;
  }

  function show(nodes) {
    while (panel.firstChild) {
      panel.removeChild(panel.firstChild);
    }
    nodes.forEach(function (node) {
      panel.appendChild(node);
    });
  }

  function render(data) {
    var nodes = [];
    if (!data.ok) {
      var errors = data.errors || {};
      Object.keys(errors).forEach(function (key) {
        nodes.push(line(String(errors[key]), 'danger'));
      });
      if (!nodes.length) {
        nodes.push(line(texts.error, 'danger'));
      }
    } else {
      (data.lines || []).forEach(function (item, index) {
        nodes.push(line(item.text, item.tone));
        if (index === 0 && data.dates && data.dates.length) {
          nodes.push(chips(data.dates));
        }
      });
    }
    show(nodes);
  }

  function refresh() {
    var start = field('start_date');
    if (start === '') {
      show([line(texts.empty, 'info')]);
      return;
    }
    var params = new URLSearchParams({
      leave_type_id: field('leave_type_id'),
      start_date: start,
      end_date: field('end_date'),
      half_day: field('half_day') || 'none'
    });
    var current = ++run;
    show([line(texts.checking, 'info')]);
    fetch(endpoint + '?' + params.toString(), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    }).then(function (response) {
      return response.json();
    }).then(function (data) {
      if (current === run) {
        render(data);
      }
    }).catch(function () {
      if (current === run) {
        show([line(texts.error, 'danger')]);
      }
    });
  }

  function schedule() {
    window.clearTimeout(timer);
    timer = window.setTimeout(refresh, 250);
  }

  form.addEventListener('change', function (event) {
    // A start date without an end date means a single day: copy it over.
    if (event.target && event.target.name === 'start_date' && field('end_date') === '') {
      form.elements.namedItem('end_date').value = event.target.value;
    }
    schedule();
  });
  form.addEventListener('input', schedule);

  refresh();
})();
