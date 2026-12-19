/* SPDX-License-Identifier: GPL-2.0-or-later */
(() => {
  'use strict';

  const byId = id => document.getElementById(id);
  const inbox = [];
  const selector = byId('entries');
  const message = byId('message');
  const outage = byId('failure');
  const stage = byId('status');
  const live = byId('live');
  const selected = () => inbox[Number(selector.value)];

  function showRecord() {
    byId('empty').hidden = Boolean(inbox.length);
    byId('record').hidden = !inbox.length;
    const item = selected();
    if (!item) return;
    byId('subject').textContent = item.vehicle + ' · ' + item.service;
    byId('body').textContent = item.message;
    byId('mail-state').textContent = item.failed ? 'Email failed' : 'Handed to mailer';
    byId('mail-state').classList.toggle('failed', item.failed);
    byId('retry').hidden = !item.failed;
    byId('accepted').hidden = item.failed;
    stage.value = item.stage;
  }

  function show(view, moveFocus = false) {
    for (const name of ['quote', 'inbox']) {
      byId(name + '-view').hidden = name !== view;
      byId(name + '-switch').setAttribute('aria-pressed', String(name === view));
    }
    if (view === 'inbox') showRecord();
    if (moveFocus) byId(view + '-switch').focus();
  }

  function reset() {
    inbox.length = 0;
    selector.replaceChildren();
    byId('counter').textContent = '0';
    for (const id of ['service', 'vehicle', 'status']) byId(id).selectedIndex = 0;
    message.value = message.defaultValue;
    message.setCustomValidity('');
    outage.checked = true;
    byId('subject').textContent = '';
    byId('body').textContent = '';
    show('quote');
  }

  byId('quote-switch').addEventListener('click', () => show('quote'));
  byId('inbox-switch').addEventListener('click', () => show('inbox'));
  byId('start').addEventListener('click', () => show('quote', true));
  selector.addEventListener('change', showRecord);
  message.addEventListener('input', () => message.setCustomValidity(''));

  byId('submit').addEventListener('click', () => {
    message.setCustomValidity(message.value.trim() ? '' : 'Add a sample message.');
    if (!message.reportValidity()) return;
    const item = {
      vehicle: byId('vehicle').value,
      service: byId('service').value,
      message: message.value.trim(),
      failed: outage.checked,
      stage: 'New'
    };
    const count = inbox.push(item);
    const option = document.createElement('option');
    option.textContent = '#' + count + ' · Alex Taylor · ' + item.vehicle;
    option.value = String(count - 1);
    selector.prepend(option);
    selector.value = option.value;
    byId('counter').textContent = String(count);
    show('inbox', true);
    live.textContent = 'Test quote ' + count + ' saved. ' + byId('mail-state').textContent + '.';
  });

  stage.addEventListener('change', () => {
    selected().stage = stage.value;
    live.textContent = 'Demo stage saved as ' + stage.value + '.';
  });
  byId('retry').addEventListener('click', () => {
    selected().failed = false;
    outage.checked = false;
    showRecord();
    stage.focus();
    live.textContent = 'Simulated mail restored. Notification handed to the mailer.';
  });
  byId('reset').addEventListener('click', () => {
    reset();
    live.textContent = 'Demo reset. Saved test quotes cleared.';
  });

  reset();
  for (const id of ['reset', 'submit', 'quote-switch', 'inbox-switch']) byId(id).disabled = false;
})();
