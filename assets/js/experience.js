(function () {
  'use strict';
  function init() {
    var date = document.querySelector('.scb-manual-date');
    var time = document.querySelector('.scb-manual-time');
    var staff = document.querySelector('.scb-manual-staff');
    var status = document.querySelector('.scb-manual-status');
    var service = document.querySelector('input[name="service_id"]');
    if (!date || !time || !staff || !service || !window.SCB_MANUAL) return;
    function fill(message) {
      time.replaceChildren();
      var option = document.createElement('option'); option.value = ''; option.textContent = message;
      time.appendChild(option);
    }
    function reload() {
      fill('Loading...');
      if (!date.value) { fill('Choose a date first'); return; }
      status.textContent = 'Checking available times';
      var url = SCB_MANUAL.availability + '?date=' + encodeURIComponent(date.value) + '&service_id=' + encodeURIComponent(service.value) + '&staff_id=' + encodeURIComponent(staff.value);
      fetch(url, {credentials:'same-origin'}).then(function(res) { return res.json().then(function(data) { if (!res.ok) throw new Error(data.message || 'Unable to fetch availability'); return data; }); }).then(function(data) {
        fill('Select available time');
        (data.slots || []).forEach(function(slot) {
          var opt = document.createElement('option'); opt.value = slot; opt.textContent = slot; time.appendChild(opt);
        });
        status.textContent = (data.slots || []).length ? (data.slots.length + ' available times') : 'No appointments available on this day.';
      }).catch(function(e) { fill('Could not load times'); status.textContent = e.message || 'Check connection'; });
    }
    date.addEventListener('change',reload);
    staff.addEventListener('change',reload);
    if (date.value) reload();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init); else init();
})();
