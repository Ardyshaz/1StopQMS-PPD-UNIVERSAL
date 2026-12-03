var choices = Array.prototype.slice.call(document.querySelectorAll('[data-counter]'));
var promptEl = document.querySelector('#prompt');
var choicePanel = document.querySelector('#choices');
var result = document.querySelector('#result');
var ticketNumber = document.querySelector('#ticket-number');
var resultLabel = document.querySelector('#result-label');
var resultMessage = document.querySelector('#result-message');
var reprint = document.querySelector('#reprint');
var clock = document.querySelector('#clock');
var lastTicket = null;
var returnTimer = null;
var counterState = {};

function applyCounterAvailability() {
  choices.forEach(function (button) {
    var code = button.getAttribute('data-counter');
    var info = counterState[code];
    var smallEl = button.querySelector('.choice-copy small');
    if (smallEl && !button.getAttribute('data-default-sub')) {
      button.setAttribute('data-default-sub', smallEl.textContent);
    }
    var isClosed = Boolean(info && info.available === false);
    if (isClosed) {
      button.disabled = true;
      button.setAttribute('data-closed', '1');
      if (button.className.indexOf('is-closed') === -1) {
        button.className += ' is-closed';
      }
      if (smallEl) {
        var note = info.status_note ? (' · ' + info.status_note) : '';
        smallEl.textContent = (info.status === 'PAUSED' ? 'SEDANG REHAT' : 'KAUNTER DITUTUP') + note;
      }
    } else {
      button.removeAttribute('data-closed');
      button.className = button.className.replace(/\bis-closed\b/g, '').replace(/\s+/g, ' ').trim();
      if (result.hidden) {
        button.disabled = false;
      }
      if (smallEl && button.getAttribute('data-default-sub')) {
        smallEl.textContent = button.getAttribute('data-default-sub');
      }
    }
  });
}

function refreshCounters() {
  fetch('/counters', { headers: { Accept: 'application/json' } })
    .then(function (res) { return res.ok ? res.json() : null; })
    .then(function (data) {
      if (data && data.counters) {
        counterState = data.counters;
        applyCounterAvailability();
      }
    })
    .catch(function () {});
}

function requestId() {
  var bytes = new Uint8Array(32);
  window.crypto.getRandomValues(bytes);
  var out = '';
  for (var i = 0; i < bytes.length; i++) {
    var hex = bytes[i].toString(16);
    out += hex.length < 2 ? ('0' + hex) : hex;
  }
  return out;
}

function showHome() {
  clearTimeout(returnTimer);
  lastTicket = null;
  result.hidden = true;
  promptEl.hidden = false;
  choicePanel.hidden = false;
  reprint.hidden = true;
  choices.forEach(function (button) {
    button.disabled = button.getAttribute('data-closed') === '1';
  });
  refreshCounters();
}

function scheduleHome() {
  clearTimeout(returnTimer);
  returnTimer = setTimeout(showHome, 4000);
}

function showResult(ticket, printed, error) {
  var hasTicket = Boolean(ticket && ticket.ticket_no);
  lastTicket = hasTicket ? ticket : null;
  promptEl.hidden = true;
  choicePanel.hidden = true;
  result.hidden = false;
  ticketNumber.textContent = hasTicket ? ticket.ticket_no : '—';
  if (printed) {
    resultLabel.textContent = 'Nombor anda';
    resultMessage.textContent = 'Tiket anda sedang dicetak. Sila ambil tiket di pencetak.';
    reprint.hidden = true;
  } else if (hasTicket) {
    resultLabel.textContent = 'Tiket telah direkodkan';
    resultMessage.textContent = error || 'Cetakan belum berjaya. Sila tekan Cetak Semula atau hubungi petugas.';
    reprint.textContent = 'Cetak Semula Tiket Ini';
    reprint.hidden = false;
  } else {
    resultLabel.textContent = 'Sambungan tergendala';
    resultMessage.textContent = 'Tidak dapat menghubungi pelayan QMS (tiada tiket direkodkan). Sila cuba semula sebentar lagi atau maklumkan petugas.';
    reprint.textContent = 'Cuba Semula';
    reprint.hidden = false;
  }
  scheduleHome();
}

function postJson(path, body) {
  return fetch(path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  }).then(function (response) {
    return response.json().catch(function () { return {}; }).then(function (data) {
      return { response: response, data: data };
    });
  });
}

choices.forEach(function (button) {
  button.addEventListener('click', function () {
    if (button.disabled) return;
    var id = requestId();
    choices.forEach(function (item) { item.disabled = true; });
    promptEl.querySelector('h2').textContent = 'Sila tunggu sebentar…';
    postJson('/issue', { counter: button.getAttribute('data-counter'), request_id: id })
      .then(function (r) { showResult(r.data.ticket, r.response.ok && r.data.printed, r.data.error); })
      .catch(function () { showResult(null, false, 'Sistem kiosk tidak dapat dihubungi. Sila maklumkan petugas.'); })
      .then(function () { promptEl.querySelector('h2').textContent = 'Sila pilih urusan anda'; });
  });
});

reprint.addEventListener('click', function () {
  if (!lastTicket || !lastTicket.id) {
    showHome();
    return;
  }
  reprint.disabled = true;
  reprint.textContent = 'Sedang mencetak…';
  postJson('/reprint', { ticket_id: lastTicket.id })
    .then(function (r) { showResult(r.data.ticket || lastTicket, r.response.ok && r.data.printed, r.data.error); })
    .catch(function () { showResult(lastTicket, false, 'Tidak dapat mencetak semula. Sila maklumkan petugas.'); })
    .then(function () {
      reprint.disabled = false;
      reprint.textContent = 'Cetak Semula Tiket Ini';
    });
});

// Keyboard shortcuts for Desktop PC / USB 2-key pad (1/A -> Counter A, 2/B -> Counter B)
document.addEventListener('keydown', function (event) {
  if (!result.hidden) return;
  var key = (event.key || '').toLowerCase();
  var targetCode = (key === '1' || key === 'a') ? 'A' : ((key === '2' || key === 'b') ? 'B' : '');
  if (!targetCode) return;
  for (var i = 0; i < choices.length; i++) {
    if (choices[i].getAttribute('data-counter') === targetCode && !choices[i].disabled) {
      choices[i].click();
      break;
    }
  }
});

function updateClock() {
  clock.textContent = new Intl.DateTimeFormat('ms-MY', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: 'numeric', minute: '2-digit'
  }).format(new Date());
}

updateClock();
setInterval(updateClock, 1000 * 30);
refreshCounters();
setInterval(refreshCounters, 1000 * 10);
