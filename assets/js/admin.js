(function () {
  'use strict';
  const form = document.getElementById('scb-wizard');
  if (!form || typeof SCB_ADMIN === 'undefined') return;
  const steps = Array.from(form.querySelectorAll('.scb-wizard-step'));
  const tabs = Array.from(form.querySelectorAll('.scb-wizard-tabs span'));
  const next = document.getElementById('scb-next');
  const prev = document.getElementById('scb-prev');
  const finish = document.getElementById('scb-finish');
  const label = document.getElementById('scb-step-label');
  const serviceList = document.getElementById('scb-wizard-services');
  let current = 0;
  let renderedIndustry = "";

  function industry() {
    const checked = form.querySelector('input[name="industry"]:checked');
    return checked ? checked.value : '';
  }
  function renderServices() {
    const preset = SCB_ADMIN.presets[industry()];
    if (!preset || renderedIndustry === industry()) return;
    renderedIndustry = industry();
    serviceList.replaceChildren();
    preset.services.forEach((service) => {
      const label = document.createElement('label');
      label.className = 'scb-service-check';
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.name = 'selected_services[]';
      checkbox.value = service.key;
      checkbox.checked = true;
      const content = document.createElement('span');
      const title = document.createElement('strong');
      const caption = document.createElement('small');
      title.textContent = service.name;
      caption.textContent = `${service.duration} minutes${service.buffer ? ` + ${service.buffer} min buffer` : ""} · Price to be set`;
      content.append(title, caption);
      label.append(checkbox, content);
      serviceList.append(label);
    });
    const info = document.getElementById('scb-wizard-pack-details');
    info.replaceChildren();
    const head = document.createElement('h3'); head.textContent = 'Booking questions included'; info.append(head);
    const list = document.createElement('ul');
    (preset.fields || []).forEach(f => { const li = document.createElement('li'); li.textContent = f.label + (f.required ? ' *' : '') + (f.options ? ': ' + f.options.join(' / ') : ''); list.append(li); });
    info.append(list);

  }
  function show(n) {
    current = n;
    steps.forEach((el, i) => {
      const active = i === n;
      el.hidden = !active;
      el.classList.toggle('is-active', active);
    });
    tabs.forEach((el,i) => el.classList.toggle('is-active', i === n));
    prev.disabled = n === 0;
    next.hidden = n === steps.length - 1;
    finish.hidden = n !== steps.length - 1;
    label.textContent = `Step ${n + 1} of ${steps.length}`;
    if (n === 3) renderServices();
  }
  function validCurrent() {
    if (current === 0 && !industry()) { window.alert('Please select a business type.'); return false; }
    if (current === 1) {
      const fields = steps[1].querySelectorAll('[required]');
      for (const field of fields) { if (!field.reportValidity()) return false; }
    }
    if (current === 2) {
      if (!steps[2].querySelector('input[name="weekdays[]"]:checked')) {
        window.alert('Select at least one working day.'); return false;
      }
      const open = form.querySelector('input[name="open"]').value;
      const close = form.querySelector('input[name="close"]').value;
      if (!open || !close || open >= close) { window.alert('Closing time must be later than opening time.'); return false; }
    }
    if (current === 3 && !steps[3].querySelector('input[name="selected_services[]"]:checked')) {
      window.alert('Please keep at least one service.'); return false;
    }
    return true;
  }
  next.addEventListener('click', () => { if (validCurrent()) show(Math.min(current + 1, steps.length - 1)); });
  prev.addEventListener('click', () => show(Math.max(current - 1, 0)));
  form.addEventListener('change', (event) => {
    if (event.target && event.target.name === 'industry') renderServices();
  });
  form.addEventListener('submit', (event) => {
    if (!steps[3].querySelector('input[name="selected_services[]"]:checked')) {
      event.preventDefault(); window.alert('Select at least one service.');
    }
  });
  show(0);
})();

/* Search the industry library in the wizard and standalone importer. */
(function () {
  document.querySelectorAll('.scb-template-search').forEach(input => {
    const grid = input.closest('.scb-wizard-step')?.querySelector('.scb-template-grid') || input.closest('.scb-admin')?.querySelector('.scb-template-grid');
    if (!grid) return;
    input.addEventListener('input', () => {
      const q = input.value.toLowerCase().trim();
      Array.from(grid.children).forEach(card => { card.hidden = !!q && !card.textContent.toLowerCase().includes(q); });
    });
  });
})();
/* Import replacement requires explicit acknowledgement, in both admin and workspace. */
(function () {
  document.querySelectorAll('.scb-import-options').forEach(group => {
    const form = group.closest('form');
    const confirm = group.querySelector('input[name="confirm_replace"]');
    const warning = group.querySelector('.scb-import-warning');
    function refresh() {
      const replace = group.querySelector('select[name="import_mode"], input[name="import_mode"]:checked')?.value === 'replace';
      warning.hidden = !replace;
      if (!replace) confirm.checked = false;
    }
    group.addEventListener('change', refresh);
    form.addEventListener('submit', event => {
      if (group.querySelector('select[name="import_mode"], input[name="import_mode"]:checked')?.value === 'replace' && !confirm.checked) {
        event.preventDefault();
        window.alert('Confirm replacement before importing. Your current active services will be made inactive.');
      }
    });
    refresh();
  });
})();

/* Bulk service management. Filtering clears hidden selections to avoid surprises. */
(function () {
  'use strict';
  const form = document.getElementById('scb-bulk-services');
  if (!form) return;
  const rows = Array.from(form.querySelectorAll('.scb-bulk-service-row'));
  const checkbox = row => row.querySelector('input[name="service_ids[]"]');
  const filter = form.querySelector('#scb-service-filter');
  const search = form.querySelector('#scb-service-search');
  const selectAll = form.querySelector('#scb-services-select-all');
  const counter = form.querySelector('#scb-services-selection');
  const operation = form.querySelector('select[name="bulk_operation"]');
  const confirmBox = form.querySelector('input[name="confirm_delete"]');
  const confirmPanel = form.querySelector('.scb-bulk-confirm');
  const visible = () => rows.filter(row => !row.hidden);
  function refresh() {
    const shown = visible();
    const selected = shown.filter(row => checkbox(row).checked).length;
    selectAll.checked = shown.length > 0 && selected === shown.length;
    selectAll.indeterminate = selected > 0 && selected < shown.length;
    selectAll.disabled = shown.length === 0;
    counter.textContent = `${selected} selected · ${shown.length} visible`;
    form.querySelector('#scb-services-empty').hidden = shown.length > 0;
  }
  function applyFilter() {
    const q = search.value.toLowerCase().trim();
    rows.forEach(row => {
      row.hidden = (filter.value !== 'all' && row.dataset.status !== filter.value) || (!!q && !row.dataset.search.toLowerCase().includes(q));
      if (row.hidden) checkbox(row).checked = false;
    });
    refresh();
  }
  search.addEventListener('input', applyFilter);
  filter.addEventListener('change', applyFilter);
  selectAll.addEventListener('change', () => { visible().forEach(row => { checkbox(row).checked = selectAll.checked; }); refresh(); });
  form.querySelector('#scb-services-select-inactive').addEventListener('click', () => {
    search.value = ''; filter.value = 'draft'; applyFilter();
    visible().forEach(row => { checkbox(row).checked = true; }); refresh();
  });
  form.querySelector('#scb-services-clear').addEventListener('click', () => { rows.forEach(row => { checkbox(row).checked = false; }); refresh(); });
  rows.forEach(row => checkbox(row).addEventListener('change', refresh));
  function updateConfirmation() {
    const deleting = operation.value === 'delete';
    confirmPanel.hidden = !deleting;
    confirmBox.required = deleting;
    if (!deleting) confirmBox.checked = false;
  }
  operation.addEventListener('change', updateConfirmation);
  form.addEventListener('submit', event => {
    const selected = visible().filter(row => checkbox(row).checked).length;
    if (!selected || !operation.value) { event.preventDefault(); window.alert('Select at least one service and a bulk action.'); return; }
    if (operation.value === 'delete' && (!confirmBox.checked || !window.confirm(`Permanently delete ${selected} selected service(s) where no booking history exists? This cannot be undone.`))) { event.preventDefault(); }
  });
  applyFilter(); updateConfirmation();
})();

/* Keep collapsed industry cards informative when their options change. */
(function () {
  document.querySelectorAll('.scb-preset-panel form').forEach(form => {
    const count = form.querySelector('.scb-pack-details .scb-pack-count');
    const draft = form.querySelector('input[name="draft"]');
    const draftLabels = [form.querySelector('.scb-pack-settings .scb-pack-count'), form.closest('.scb-preset-panel').querySelector('.scb-pack-state')];
    const button = form.querySelector('.scb-pack-import');
    function refresh() {
      const selected = form.querySelectorAll('input[name="selected_services[]"]:checked').length;
      if (count) count.textContent = selected + ' selected';
      if (button) button.disabled = selected === 0;
      if (draft) draftLabels.forEach(label => { if (label) label.textContent = draft.checked ? 'Drafts' : 'Active'; });
    }
    form.addEventListener('change', refresh);
    refresh();
  });
})();
