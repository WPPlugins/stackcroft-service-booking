(function () {
  'use strict';
  const config = window.SCB_FRONT || null;
  const allServices = config && Array.isArray(config.services) ? config.services : [];
  const byId = (id) => allServices.find((s) => Number(s.id) === Number(id));
  const esc = (str) => String(str == null ? '' : str).replace(/[&<>"']/g, (c) => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[c]));
  function localDate(offset) {
    const now = new Date();
    now.setUTCDate(now.getUTCDate() + offset);
    try {
      const fmt = new Intl.DateTimeFormat('en-GB', {
        timeZone: (config && config.timezone) || 'UTC', year:'numeric', month:'2-digit', day:'2-digit'
      });
      const parts = Object.fromEntries(fmt.formatToParts(now).map((p) => [p.type, p.value]));
      return `${parts.year}-${parts.month}-${parts.day}`;
    } catch (error) {
      // Some browsers do not support numeric WordPress timezone offsets.
      return now.toISOString().slice(0, 10);
    }
  }
  function niceDate(raw) {
    const [year, month, day] = raw.split('-').map(Number);
    return new Intl.DateTimeFormat('en-GB', {day:'numeric',month:'long',year:'numeric'}).format(new Date(Date.UTC(year, month - 1, day, 12)));
  }
  function formatPrice(p) {
    if (p === '' || p == null) return 'Price on request';
    try { return new Intl.NumberFormat('en-GB', {style:'currency',currency:config.currency}).format(Number(p)); }
    catch (error) { return `${config.currency} ${p}`; }
  }
  function init(root) {
    const state = {serviceId: null, date: '', time: ''};
    const dateInput = root.querySelector('.scb-date-input');
    const staffSelect = root.querySelector('.scb-staff-select');
    const slotGrid = root.querySelector('.scb-slot-grid');
    const slotsMessage = root.querySelector('.scb-slots-message');
    const form = root.querySelector('.scb-customer-form');
    const errorArea = root.querySelector('.scb-form-error');
    const progress = Array.from(root.querySelectorAll('.scb-public-progress span'));
    const steps = Array.from(root.querySelectorAll('[data-scb-step]'));
    let fetchSerial = 0;

    dateInput.min = localDate(0);
    dateInput.max = localDate(90);
    dateInput.value = localDate(1);

    function show(step) {
      steps.forEach((el) => {
        const current = Number(el.getAttribute('data-scb-step')) === step;
        el.hidden = !current;
        el.classList.toggle('is-current', current);
      });
      progress.forEach((el, i) => el.classList.toggle('is-current', i === step - 1));
    }
    function selectedQuote() {
      const service = byId(state.serviceId);
      if (!service || service.price === '' || service.price == null) return null;
      return Number(service.price);
    }
    function updateSummary() {
      const service = byId(state.serviceId);
      if (!service || !state.date || !state.time) return;
      const quote = selectedQuote();
      const price = quote === null ? 'Price on request' : formatPrice(quote);
      const payment = 'Booking only / payment at appointment.';
      root.querySelector('.scb-booking-summary').innerHTML = `<strong>${esc(service.name)}</strong><span>${esc(niceDate(state.date))} at ${esc(state.time)} · ${esc(service.duration)} min</span><span class="scb-summary-total">Total: ${esc(price)}</span><small>${esc(payment)}</small>`;
    }
    function chooseService(id) {
      const service = byId(id);
      if (!service) {
        const status = root.querySelector('.scb-runtime-message');
        if (status) { status.hidden = false; status.classList.add('is-error'); status.textContent = 'That service is unavailable. Reload the page and try again.'; }
        return;
      }
      state.serviceId = Number(id);
      state.time = '';
      staffSelect.replaceChildren();
      const staff = (config.staffByService || {})[String(id)] || [];
      if (staff.length > 1) {
        const any=document.createElement('option'); any.value='0'; any.textContent='Any available professional'; staffSelect.append(any);
      }
      staff.forEach(person => { const option=document.createElement('option'); option.value=String(person.id); option.textContent=person.name; staffSelect.append(option); });
      if (staff.length === 0) { const none=document.createElement('option'); none.value='0'; none.textContent='No team members available'; staffSelect.append(none); }
      staffSelect.disabled = staff.length <= 1;
      root.querySelectorAll('.scb-service-choice').forEach((btn) => btn.classList.toggle('is-selected', Number(btn.dataset.id) === state.serviceId));
      show(2);
      loadSlots();
    }
    async function loadSlots() {
      const serial = ++fetchSerial;
      state.date = dateInput.value;
      state.time = '';
      slotGrid.replaceChildren();
      if (!state.date || !state.serviceId) return;
      slotsMessage.textContent = 'Checking availability…';
      try {
        const url = new URL(config.availabilityUrl, window.location.href);
        url.searchParams.set('service_id', state.serviceId);
        url.searchParams.set('date', state.date);
        url.searchParams.set('staff_id', staffSelect.value || '0');
        const response = await fetch(url.toString(), {cache:'no-store'});
        const data = await response.json();
        if (serial !== fetchSerial) return;
        if (!response.ok) throw new Error(data.message || 'Unable to check availability.');
        if (!data.slots || data.slots.length === 0) {
          slotsMessage.textContent = 'No available times on this date. Try another day.';
          return;
        }
        slotsMessage.textContent = `Available times for ${niceDate(state.date)}`;
        data.slots.forEach((time) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'scb-time-slot';
          button.textContent = time;
          button.addEventListener('click', () => {
            state.time = time;
            fillDetails();
            show(3);
          });
          slotGrid.append(button);
        });
      } catch (error) {
        if (serial === fetchSerial) slotsMessage.textContent = error.message || 'Availability could not be loaded.';
      }
    }
    function fillDetails() {
      const service = byId(state.serviceId);

      const container = root.querySelector('.scb-industry-fields');
      container.replaceChildren();
      const fields = (config.fields || {})[service.industry] || [];
      fields.forEach((definition) => {
        const label = document.createElement('label');
        label.textContent = definition.label + (definition.required ? ' *' : '');
        let field;
        if (definition.type === 'textarea') {
          field = document.createElement('textarea');
          field.rows = 3;
        } else if (definition.type === 'select') {
          field = document.createElement('select');
          const placeholder = document.createElement('option');
          placeholder.value = '';
          placeholder.textContent = 'Please select';
          field.append(placeholder);
          (definition.options || []).forEach((option) => {
            const el = document.createElement('option');
            el.value = option;
            el.textContent = option;
            field.append(el);
          });
        } else {
          field = document.createElement('input');
          field.type = 'text';
        }
        field.name = `details[${definition.key}]`;
        field.dataset.detailKey = definition.key;
        field.maxLength = definition.type === 'textarea' ? 1500 : 190;
        if (definition.required) field.required = true;
        label.append(field);
        container.append(label);
      });
      updateSummary();
      errorArea.hidden = true;
    }
    // Delegation works for nested arrow spans and service tiles replaced by page builders.
    root.addEventListener('click', (event) => {
      const target = event.target;
      const button = target && target.closest ? target.closest('.scb-service-choice') : null;
      if (!button || !root.contains(button)) return;
      event.preventDefault();
      chooseService(button.dataset.id);
    });
    root.querySelectorAll('[data-scb-back]').forEach((button) => button.addEventListener('click', () => show(Number(button.dataset.scbBack))));
    dateInput.addEventListener('change', loadSlots);
    staffSelect.addEventListener('change', loadSlots);
    form.addEventListener('change', updateSummary);
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      errorArea.hidden = true;
      const submit = form.querySelector('.scb-submit');
      submit.disabled = true;
      submit.textContent = 'Processing…';
      const fields = {};
      form.querySelectorAll('[data-detail-key]').forEach((field) => { fields[field.dataset.detailKey] = field.value; });
      const payload = {
        service_id: state.serviceId, staff_id: Number(staffSelect.value || 0), date: state.date, time: state.time,
        name: form.elements.name.value, email: form.elements.email.value,
        phone: form.elements.phone.value, website: form.elements.website.value, consent: true,
        details: fields, followup_consent: !!form.querySelector('[name=followup_consent]:checked')
      };
      try {
        // Request a fresh nonce at submission time, including on cached booking pages.
        const tokenResponse = await fetch(config.bookingTokenUrl, {credentials:'same-origin', cache:'no-store'});
        const token = await tokenResponse.json();
        if (!tokenResponse.ok || typeof token.nonce !== 'string' || !token.nonce) {
          throw new Error('Security check failed. Please refresh and try again.');
        }
        const response = await fetch(config.bookingUrl, {
          method: 'POST', headers: {'Content-Type':'application/json', 'X-Stackcroft-Booking-Nonce':token.nonce},
          body: JSON.stringify(payload), credentials:'same-origin', cache:'no-store'
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
          if (response.status === 409) {
            throw new Error('This appointment has just been taken. Go back and choose another time.');
          }
          throw new Error(result.message || 'Your booking could not be completed.');
        }
        const service = byId(state.serviceId);
        const charged = result.quoted_price == null ? 'Price on request' : formatPrice(result.quoted_price);
        root.querySelector('.scb-confirmation-summary').innerHTML = `<strong>${esc(service.name)}</strong><span>${esc(niceDate(state.date))} at ${esc(state.time)}</span><span>${esc(charged)} · payable directly to the business</span><small>Booking reference #${esc(result.booking_id)}</small>`;
        show(4);
      } catch (error) {
        errorArea.textContent = error.message || 'Unexpected error. Please retry.';
        errorArea.hidden = false;
      } finally {
        submit.disabled = false;
        submit.textContent = 'Confirm appointment →';
      }
    });
    root.querySelector('.scb-restart').addEventListener('click', () => {
      form.reset(); state.serviceId = null; state.time = ''; state.date = '';
      dateInput.value = localDate(1);
      slotGrid.replaceChildren();
      root.querySelectorAll('.scb-service-choice').forEach((button) => button.classList.remove('is-selected'));
      show(1);
    });
    show(1);
  }
  function boot() {
    document.querySelectorAll('.scb-booking-app').forEach((root) => {
      if (root.dataset.scbInitialized === '1') return;
      const message = root.querySelector('.scb-runtime-message');
      if (!config) {
        if (message) {
          message.textContent = 'Booking cannot start: configuration is missing. Please ask the site owner to check whether the Stackcroft booking script and configuration loaded.';
          message.classList.add('is-error');
        }
        console.error('Stackcroft Service Booking: SCB_FRONT configuration missing');
        return;
      }
      try {
        init(root);
        root.dataset.scbInitialized = '1';
        if (message) message.hidden = true;
      } catch (error) {
        if (message) {
          message.textContent = 'Booking cannot start: ' + (error && error.message ? error.message : 'unknown JavaScript error') + '. Please share this message with the site owner.';
          message.classList.add('is-error');
        }
        console.error('Stackcroft Service Booking: initialization failed', error);
      }
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, {once: true});
  } else {
    boot();
  }
})();
