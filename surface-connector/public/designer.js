var PRESETS = {
  '58mm': { paperPreset: '58mm', paperWidthMm: 58, paperHeightMm: 95, marginMm: 2, headerFontSize: 9, titleFontSize: 10, numberFontSize: 34, bodyFontSize: 8 },
  '72mm': { paperPreset: '72mm', paperWidthMm: 72, paperHeightMm: 110, marginMm: 3, headerFontSize: 10, titleFontSize: 11, numberFontSize: 38, bodyFontSize: 9 },
  '80mm': { paperPreset: '80mm', paperWidthMm: 80, paperHeightMm: 125, marginMm: 3, headerFontSize: 10, titleFontSize: 12, numberFontSize: 42, bodyFontSize: 9 }
};

var DEFAULTS = {
  paperPreset: '58mm',
  paperWidthMm: 58,
  paperHeightMm: 95,
  marginMm: 2,
  fontFamily: 'Arial',
  headerFontSize: 9,
  titleFontSize: 10,
  numberFontSize: 34,
  bodyFontSize: 8,
  alignment: 'center',
  headerLine1: 'PEJABAT PENDIDIKAN DAERAH',
  headerLine2: 'CONTOH',
  ticketLabel: 'NOMBOR GILIRAN',
  footerLine1: 'Sila tunggu nombor anda dipanggil.',
  footerLine2: 'Terima kasih.',
  showServiceType: false,
  showDateTime: true,
  showDividers: true,
  showLogo: true,
  showQrCode: true,
  logoSizeMm: 16,
  logoDataUrl: '',
  printerName: ''
};

var SAMPLES = {
  A: { ticket_no: '1001', counter_code: 'A', counter_name: 'Sekolah Rendah', service_type: 'Sekolah Rendah' },
  B: { ticket_no: '2001', counter_code: 'B', counter_name: 'Sekolah Menengah', service_type: 'Sekolah Menengah' }
};

var $ = function (id) { return document.getElementById(id); };
var fields = ['paperWidthMm', 'paperHeightMm', 'marginMm', 'fontFamily', 'alignment', 'headerFontSize', 'titleFontSize', 'numberFontSize', 'bodyFontSize', 'headerLine1', 'headerLine2', 'ticketLabel', 'footerLine1', 'footerLine2', 'showDividers', 'showDateTime', 'showServiceType', 'showLogo', 'showQrCode', 'logoSizeMm', 'printerName'];
var isFileMode = window.location.protocol === 'file:';
var STORAGE_KEY = 'ppdku_receipt_template_v1';
var currentPreset = '58mm';
var customLogoDataUrl = '';
var installedPrinters = [];
var configDefaultPrinter = '';

function downloadTemplateJson(tpl) {
  var blob = new Blob([JSON.stringify(tpl, null, 2)], { type: 'application/json' });
  var url = URL.createObjectURL(blob);
  var a = document.createElement('a');
  a.href = url;
  a.download = 'receipt-template.json';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}

var bannerTimer = null;
function showBanner(msg, ok) {
  if (ok === undefined) ok = true;
  var el = $('status-banner');
  el.textContent = msg;
  el.className = 'banner ' + (ok ? 'ok' : 'err');
  el.hidden = false;
  clearTimeout(bannerTimer);
  bannerTimer = setTimeout(function () { el.hidden = true; }, 4500);
}

function readForm() {
  return {
    paperPreset: currentPreset,
    paperWidthMm: Number($('paperWidthMm').value) || 58,
    paperHeightMm: Number($('paperHeightMm').value) || 95,
    marginMm: Number($('marginMm').value) || 0,
    fontFamily: $('fontFamily').value,
    alignment: $('alignment').value,
    headerFontSize: Number($('headerFontSize').value) || 9,
    titleFontSize: Number($('titleFontSize').value) || 10,
    numberFontSize: Number($('numberFontSize').value) || 34,
    bodyFontSize: Number($('bodyFontSize').value) || 8,
    headerLine1: $('headerLine1').value,
    headerLine2: $('headerLine2').value,
    ticketLabel: $('ticketLabel').value,
    footerLine1: $('footerLine1').value,
    footerLine2: $('footerLine2').value,
    showDividers: $('showDividers').checked,
    showDateTime: $('showDateTime').checked,
    showServiceType: $('showServiceType').checked,
    showLogo: $('showLogo').checked,
    showQrCode: $('showQrCode') ? $('showQrCode').checked : true,
    logoSizeMm: Number($('logoSizeMm').value) || 16,
    logoDataUrl: customLogoDataUrl,
    printerName: $('printerName').value || ''
  };
}

function updatePrinterStatusUi() {
  var selected = $('printerName').value || configDefaultPrinter;
  var match = null;
  for (var i = 0; i < installedPrinters.length; i++) {
    if (installedPrinters[i].name === selected) { match = installedPrinters[i]; break; }
  }
  var dot = $('printer-status-dot');
  var txt = $('printer-status-text');
  var port = $('printerPortInfo');
  if (!installedPrinters.length) {
    dot.setAttribute('data-state', 'unknown');
    txt.textContent = isFileMode ? 'Mod Fail Tempatan' : 'Tiada Pencetak Ditemui';
    port.value = isFileMode ? 'Buka http://127.0.0.1:17883/designer untuk senarai pencetak' : '—';
    return;
  }
  if (!match) {
    dot.setAttribute('data-state', 'offline');
    txt.textContent = 'Pencetak tidak ditemui';
    port.value = selected ? ('Tidak ditemui: ' + selected) : '—';
    $('printer-badge').textContent = 'Pencetak: ' + (selected || 'Tiada') + ' (Tidak Ditemui)';
    return;
  }
  dot.setAttribute('data-state', match.online ? 'online' : 'offline');
  txt.textContent = match.status || (match.online ? 'Sedia' : 'Luar Talian');
  var parts = [];
  if (match.port) parts.push(match.port);
  if (match.driver) parts.push(match.driver);
  port.value = parts.length ? parts.join(' · ') : 'Pencetak Windows';
  $('printer-badge').textContent = 'Pencetak: ' + match.name + ' (' + txt.textContent + ')';
}

function populatePrinters(printers, activeName) {
  installedPrinters = Array.isArray(printers) ? printers : [];
  if (activeName) configDefaultPrinter = activeName;
  var select = $('printerName');
  var currentVal = select.value || activeName || '';
  select.innerHTML = '';
  var defOpt = document.createElement('option');
  defOpt.value = '';
  defOpt.textContent = configDefaultPrinter ? ('Lalai (' + configDefaultPrinter + ')') : '(Guna lalai config.json)';
  select.appendChild(defOpt);
  var foundCurrent = false;
  for (var i = 0; i < installedPrinters.length; i++) {
    var p = installedPrinters[i];
    var opt = document.createElement('option');
    opt.value = p.name;
    var statusTag = p.online ? '● Sedia' : ('✕ ' + (p.status || 'Luar Talian'));
    opt.textContent = p.name + ' — ' + statusTag + (p.port ? (' (' + p.port + ')') : '');
    select.appendChild(opt);
    if (p.name === currentVal) foundCurrent = true;
  }
  if (currentVal && foundCurrent) select.value = currentVal;
  updatePrinterStatusUi();
}

function syncPresetButtons() {
  var btns = document.querySelectorAll('[data-preset]');
  for (var i = 0; i < btns.length; i++) {
    btns[i].classList.toggle('is-active', btns[i].getAttribute('data-preset') === currentPreset);
  }
}

function renderPreview() {
  var t = readForm();
  var sample = SAMPLES[$('sample-counter').value] || SAMPLES.A;
  var pxPerMm = 3.78;
  var paper = $('thermal-paper');
  var inner = $('receipt-inner');
  paper.style.width = Math.round(t.paperWidthMm * pxPerMm) + 'px';
  paper.style.minHeight = Math.round(t.paperHeightMm * pxPerMm) + 'px';
  inner.style.padding = Math.round(t.marginMm * pxPerMm) + 'px';
  inner.style.fontFamily = t.fontFamily + ', Arial, sans-serif';
  inner.style.textAlign = t.alignment;

  $('val-headerFontSize').textContent = t.headerFontSize;
  $('val-titleFontSize').textContent = t.titleFontSize;
  $('val-numberFontSize').textContent = t.numberFontSize;
  $('val-bodyFontSize').textContent = t.bodyFontSize;
  $('val-logoSizeMm').textContent = t.logoSizeMm;
  $('preview-dims').textContent = t.paperWidthMm + ' mm × ' + t.paperHeightMm + ' mm · Margin ' + t.marginMm + ' mm';

  var logoWrap = $('p-logo-wrap');
  var logoImg = $('p-logo');
  logoWrap.hidden = !t.showLogo;
  logoImg.src = t.logoDataUrl || 'logo.png';
  logoImg.style.height = Math.round(t.logoSizeMm * pxPerMm) + 'px';

  var pt = function (n) { return n + 'pt'; };
  $('p-header1').textContent = t.headerLine1;
  $('p-header1').style.fontSize = pt(t.headerFontSize);
  $('p-header1').hidden = !t.headerLine1.trim();

  $('p-header2').textContent = t.headerLine2;
  $('p-header2').style.fontSize = pt(t.headerFontSize);
  $('p-header2').hidden = !t.headerLine2.trim();

  $('p-div1').hidden = !t.showDividers;
  $('p-div2').hidden = !t.showDividers;

  $('p-label').textContent = t.ticketLabel;
  $('p-label').style.fontSize = pt(t.titleFontSize);
  $('p-label').hidden = !t.ticketLabel.trim();

  $('p-number').textContent = sample.ticket_no;
  $('p-number').style.fontSize = pt(t.numberFontSize);

  $('p-counter').textContent = 'Kaunter ' + sample.counter_code + ' - ' + sample.counter_name;
  $('p-counter').style.fontSize = pt(t.headerFontSize);

  $('p-service').textContent = sample.service_type;
  $('p-service').style.fontSize = pt(t.bodyFontSize);
  $('p-service').hidden = !t.showServiceType;

  var now = new Date();
  $('p-datetime').textContent = now.toLocaleDateString('en-GB') + ' ' + now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
  $('p-datetime').style.fontSize = pt(t.bodyFontSize);
  $('p-datetime').hidden = !t.showDateTime;

  $('p-footer1').textContent = t.footerLine1;
  $('p-footer1').style.fontSize = pt(t.bodyFontSize);
  $('p-footer1').hidden = !t.footerLine1.trim();

  $('p-footer2').textContent = t.footerLine2;
  $('p-footer2').style.fontSize = pt(t.bodyFontSize);
  $('p-footer2').hidden = !t.footerLine2.trim();

  if ($('p-qr-wrap')) $('p-qr-wrap').hidden = t.showQrCode === false;
}

function writeForm(tpl) {
  currentPreset = tpl.paperPreset || '58mm';
  customLogoDataUrl = tpl.logoDataUrl || '';
  for (var i = 0; i < fields.length; i++) {
    var key = fields[i];
    var el = $(key);
    if (!el) continue;
    if (el.type === 'checkbox') el.checked = Boolean(tpl[key]);
    else el.value = (tpl[key] !== undefined && tpl[key] !== null) ? tpl[key] : '';
  }
  syncPresetButtons();
  renderPreview();
}

var presetBtns = document.querySelectorAll('[data-preset]');
for (var pIdx = 0; pIdx < presetBtns.length; pIdx++) {
  (function (btn) {
    btn.addEventListener('click', function () {
      var preset = PRESETS[btn.getAttribute('data-preset')];
      if (!preset) return;
      var merged = Object.assign({}, readForm(), preset);
      writeForm(merged);
    });
  })(presetBtns[pIdx]);
}

for (var fIdx = 0; fIdx < fields.length; fIdx++) {
  (function (key) {
    var el = $(key);
    if (!el) return;
    el.addEventListener('input', function () {
      if (key === 'paperWidthMm' || key === 'paperHeightMm' || key === 'marginMm') {
        currentPreset = 'custom';
        syncPresetButtons();
      }
      renderPreview();
    });
  })(fields[fIdx]);
}

$('sample-counter').addEventListener('change', renderPreview);
$('printerName').addEventListener('change', updatePrinterStatusUi);

$('btn-refresh-printers').addEventListener('click', function () {
  var btn = $('btn-refresh-printers');
  btn.disabled = true;
  fetch('/printers', { cache: 'no-store' })
    .then(function (res) { if (!res.ok) throw new Error(); return res.json(); })
    .then(function (data) {
      populatePrinters(data.printers, data.active);
      showBanner('Senarai pencetak dikemas kini (' + (data.printers ? data.printers.length : 0) + ' pencetak ditemui).');
    })
    .catch(function () {
      showBanner('Tidak dapat menyemak pencetak (connector tidak berjalan).', false);
    })
    .then(function () { btn.disabled = false; });
});

$('logoFile').addEventListener('change', function (event) {
  var file = event.target.files && event.target.files[0];
  if (!file) return;
  if (file.size > 300 * 1024) {
    showBanner('Fail logo terlalu besar (maksimum 300 KB).', false);
    event.target.value = '';
    return;
  }
  var reader = new FileReader();
  reader.onload = function () {
    if (typeof reader.result === 'string' && /^data:image\/(png|jpeg|jpg);base64,/.test(reader.result)) {
      customLogoDataUrl = reader.result;
      $('showLogo').checked = true;
      renderPreview();
      showBanner('Logo tersuai dimuatkan. Klik Simpan Tetapan untuk kekalkan.');
    }
  };
  reader.readAsDataURL(file);
});

$('btn-logo-default').addEventListener('click', function () {
  customLogoDataUrl = '';
  $('logoFile').value = '';
  $('showLogo').checked = true;
  renderPreview();
  showBanner('Logo lalai (Jata Malaysia / PPDKU) dipilih.');
});

$('btn-reset').addEventListener('click', function () {
  writeForm(DEFAULTS);
  showBanner('Tetapan lalai (58mm kecil) dipulihkan. Klik Simpan untuk aktifkan.');
});

$('btn-save').addEventListener('click', function () {
  var tpl = readForm();
  try { localStorage.setItem(STORAGE_KEY, JSON.stringify(tpl)); } catch (e) {}
  if (isFileMode) {
    downloadTemplateJson(tpl);
    showBanner('Fail receipt-template.json dimuat turun! Salin ke folder connector pada Surface Go 2.');
    return;
  }
  var btn = $('btn-save');
  btn.disabled = true;
  fetch('/receipt-template', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(tpl)
  })
    .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
    .then(function (r) {
      if (!r.ok || !r.data.ok) throw new Error(r.data.error || 'Gagal menyimpan tetapan.');
      writeForm(r.data.template);
      updatePrinterStatusUi();
      showBanner('Tetapan resit berjaya disimpan dan aktif serta-merta!');
    })
    .catch(function () {
      downloadTemplateJson(tpl);
      showBanner('Connector tidak ditemui — fail receipt-template.json dimuat turun.', true);
    })
    .then(function () { btn.disabled = false; });
});

$('btn-test-print').addEventListener('click', function () {
  if (isFileMode) {
    window.print();
    return;
  }
  var btn = $('btn-test-print');
  var sample = SAMPLES[$('sample-counter').value] || SAMPLES.A;
  var chosenPrinter = $('printerName').value || configDefaultPrinter;
  var dot = $('printer-status-dot');
  var txt = $('printer-status-text');
  btn.disabled = true;
  btn.textContent = '⏳ Mencetak…';
  dot.setAttribute('data-state', 'printing');
  txt.textContent = chosenPrinter ? ('Menghantar ke ' + chosenPrinter + '…') : 'Menghantar cetakan…';
  fetch('/test-print', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      template: readForm(),
      printerName: $('printerName').value || '',
      sampleTicketNo: sample.ticket_no,
      sampleCounterCode: sample.counter_code,
      sampleCounterName: sample.counter_name,
      sampleServiceType: sample.service_type
    })
  })
    .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
    .then(function (r) {
      if (!r.ok || !r.data.ok) throw new Error(r.data.error || 'Cetakan ujian gagal.');
      showBanner('✓ Cetakan ujian berjaya dihantar ke ' + (r.data.printer || chosenPrinter) + ' (tanpa tiket QMS).');
    })
    .catch(function (err) {
      showBanner((err && err.message) || 'Gagal mencetak. Semak status pencetak Windows.', false);
    })
    .then(function () {
      btn.disabled = false;
      btn.textContent = '🖨️ Cetak Ujian';
      updatePrinterStatusUi();
    });
});

function init() {
  var initial = Object.assign({}, DEFAULTS);
  try {
    var cached = localStorage.getItem(STORAGE_KEY);
    if (cached) initial = Object.assign({}, DEFAULTS, JSON.parse(cached));
  } catch (e) {}
  writeForm(initial);

  if (isFileMode) {
    $('printer-badge').textContent = 'Mod Fail Tempatan';
    updatePrinterStatusUi();
    return;
  }

  fetch('/receipt-template', { cache: 'no-store' })
    .then(function (res) { if (!res.ok) throw new Error(); return res.json(); })
    .then(function (data) {
      if (data.template) writeForm(data.template);
      populatePrinters(data.printers || [], data.printer || '');
    })
    .catch(function () {
      $('printer-badge').textContent = 'Mod Pratonton Luar Talian';
      updatePrinterStatusUi();
    });
}

init();
