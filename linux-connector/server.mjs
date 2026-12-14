#!/usr/bin/env node
import http from 'node:http';
import net from 'node:net';
import fs from 'node:fs';
import path from 'node:path';
import { execFile } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const configPath = process.argv[2] || path.join(__dirname, 'config.json');
const templatePath = path.join(__dirname, 'receipt-template.json');

const resolvePublicDir = () => {
    const localPublic = path.join(__dirname, 'public');
    if (fs.existsSync(path.join(localPublic, 'index.html'))) return localPublic;
    const sharedPublic = path.resolve(__dirname, '..', 'surface-connector', 'public');
    if (fs.existsSync(path.join(sharedPublic, 'index.html'))) return sharedPublic;
    throw new Error('Folder public kiosk tidak ditemui (semak ./public atau ../surface-connector/public).');
};

const log = (msg) => {
    const stamp = new Date().toISOString().replace('T', ' ').slice(0, 19);
    console.log(`[${stamp}] ${msg}`);
};

const readConfig = () => {
    if (!fs.existsSync(configPath)) {
        throw new Error(`config.json tidak ditemui: ${configPath}`);
    }
    const cfg = JSON.parse(fs.readFileSync(configPath, 'utf8'));
    for (const key of ['QmsUrl', 'DeviceToken', 'ListenAddress', 'ListenPort']) {
        if (!cfg[key] || String(cfg[key]).trim() === '') {
            throw new Error(`config.json tidak mempunyai nilai ${key}.`);
        }
    }
    if (String(cfg.DeviceToken).startsWith('PASTE_')) {
        throw new Error('Masukkan token peranti sebenar dalam config.json sebelum memulakan connector.');
    }
    return {
        QmsUrl: String(cfg.QmsUrl).replace(/\/+$/, ''),
        DeviceToken: String(cfg.DeviceToken).trim(),
        PrinterMode: String(cfg.PrinterMode || 'usb').toLowerCase(), // 'usb' | 'tcp' | 'cups'
        PrinterDevice: String(cfg.PrinterDevice || '/dev/usb/lp0'),
        PrinterHost: String(cfg.PrinterHost || '10.135.118.68'),
        PrinterPort: Number(cfg.PrinterPort || 9100),
        PrinterName: String(cfg.PrinterName || 'POS-80'),
        ListenAddress: String(cfg.ListenAddress || '127.0.0.1'),
        ListenPort: Number(cfg.ListenPort || 17883),
    };
};

const config = readConfig();
const publicDir = resolvePublicDir();

const getDefaultTemplate = () => ({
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
    qrCaption: 'Imbas QR: Pantau giliran & nilai',
    logoSizeMm: 16,
    logoDataUrl: '',
    printerName: '',
});

const sanitizeTemplate = (input) => {
    const d = getDefaultTemplate();
    if (!input || typeof input !== 'object') return d;
    const pickNum = (k, min, max) => {
        const n = Number(input[k]);
        return Number.isFinite(n) ? Math.min(max, Math.max(min, Math.round(n))) : d[k];
    };
    const pickText = (k, maxLen) => (input[k] === undefined || input[k] === null ? d[k] : String(input[k]).trim().slice(0, maxLen));
    const pickBool = (k) => (input[k] === undefined || input[k] === null ? d[k] : Boolean(input[k]));
    const allowedFonts = ['Arial', 'Segoe UI', 'Calibri', 'Tahoma', 'Consolas'];
    const rawLogo = String(input.logoDataUrl || '');
    return {
        paperPreset: ['58mm', '72mm', '80mm', 'custom'].includes(input.paperPreset) ? input.paperPreset : d.paperPreset,
        paperWidthMm: pickNum('paperWidthMm', 44, 85),
        paperHeightMm: pickNum('paperHeightMm', 65, 200),
        marginMm: pickNum('marginMm', 0, 10),
        fontFamily: allowedFonts.includes(input.fontFamily) ? input.fontFamily : d.fontFamily,
        headerFontSize: pickNum('headerFontSize', 7, 16),
        titleFontSize: pickNum('titleFontSize', 8, 18),
        numberFontSize: pickNum('numberFontSize', 22, 52),
        bodyFontSize: pickNum('bodyFontSize', 7, 14),
        alignment: ['center', 'left'].includes(input.alignment) ? input.alignment : d.alignment,
        headerLine1: pickText('headerLine1', 60),
        headerLine2: pickText('headerLine2', 60),
        ticketLabel: pickText('ticketLabel', 40),
        footerLine1: pickText('footerLine1', 120),
        footerLine2: pickText('footerLine2', 120),
        showServiceType: pickBool('showServiceType'),
        showDateTime: pickBool('showDateTime'),
        showDividers: pickBool('showDividers'),
        showLogo: pickBool('showLogo'),
        showQrCode: pickBool('showQrCode'),
        qrCaption: pickText('qrCaption', 80),
        logoSizeMm: pickNum('logoSizeMm', 8, 40),
        logoDataUrl: /^data:image\/(png|jpeg|jpg);base64,[A-Za-z0-9+/=]+$/.test(rawLogo) && rawLogo.length <= 450000 ? rawLogo : '',
        printerName: pickText('printerName', 120),
    };
};

const getReceiptTemplate = () => {
    if (fs.existsSync(templatePath)) {
        try {
            return sanitizeTemplate(JSON.parse(fs.readFileSync(templatePath, 'utf8')));
        } catch (err) {
            log(`Gagal baca receipt-template.json, guna lalai: ${err.message}`);
        }
    }
    return getDefaultTemplate();
};

const saveReceiptTemplate = (input) => {
    const safe = sanitizeTemplate(input);
    fs.writeFileSync(templatePath, JSON.stringify(safe, null, 2), 'utf8');
    return safe;
};

const defaultPrinterTarget = () => {
    if (config.PrinterMode === 'tcp') return `tcp://${config.PrinterHost}:${config.PrinterPort}`;
    if (config.PrinterMode === 'cups') return `cups://${config.PrinterName}`;
    return config.PrinterDevice;
};

const resolveActivePrinter = (tpl = null, overrideName = '') => {
    if (overrideName && String(overrideName).trim()) return String(overrideName).trim();
    const activeTpl = tpl || getReceiptTemplate();
    if (activeTpl.printerName && String(activeTpl.printerName).trim()) return String(activeTpl.printerName).trim();
    return defaultPrinterTarget();
};

const execAsync = (cmd, args) => new Promise((resolve) => {
    execFile(cmd, args, { timeout: 3000 }, (err, stdout) => {
        resolve(err ? '' : String(stdout || ''));
    });
});

const listLinuxPrinters = async () => {
    const list = [];
    // 1. Direct USB thermal printers (/dev/usb/lp*)
    try {
        if (fs.existsSync('/dev/usb')) {
            for (const entry of fs.readdirSync('/dev/usb')) {
                if (/^lp\d+$/.test(entry)) {
                    const devPath = `/dev/usb/${entry}`;
                    let writable = false;
                    try { fs.accessSync(devPath, fs.constants.W_OK); writable = true; } catch { writable = false; }
                    list.push({
                        name: devPath,
                        port: 'USB RAW',
                        driver: 'ESC/POS Direct',
                        status: writable ? 'Sedia (USB)' : 'Tiada Akses (tambah user ke kumpulan lp)',
                        online: writable,
                    });
                }
            }
        }
    } catch { /* ignore */ }

    // 2. Configured TCP ESC/POS printer
    if (config.PrinterHost) {
        const tcpTarget = `tcp://${config.PrinterHost}:${config.PrinterPort}`;
        list.push({
            name: tcpTarget,
            port: `${config.PrinterHost}:${config.PrinterPort}`,
            driver: 'ESC/POS LAN RAW',
            status: 'LAN TCP 9100',
            online: true,
        });
    }

    // 3. CUPS queues (if lpstat is installed)
    const lpstatOut = await execAsync('lpstat', ['-p']);
    for (const line of lpstatOut.split(/\r?\n/)) {
        const m = line.match(/^printer\s+(\S+)\s+(.*)$/i);
        if (m) {
            const disabled = /disabled|offline/i.test(m[2]);
            list.push({
                name: `cups://${m[1]}`,
                port: 'CUPS',
                driver: 'CUPS Queue',
                status: disabled ? 'Luar Talian' : 'Sedia (CUPS)',
                online: !disabled,
            });
        }
    }
    return list;
};

const logoRasterCache = new Map();

const renderLogoEscPos = (tpl) => new Promise((resolve) => {
    if (!tpl.showLogo) return resolve(Buffer.alloc(0));
    const scriptPath = path.join(__dirname, 'logo-to-escpos.py');
    if (!fs.existsSync(scriptPath)) return resolve(Buffer.alloc(0));

    const maxDots = tpl.paperWidthMm >= 72 ? 512 : 360;
    const targetDots = Math.min(maxDots, Math.max(64, Math.round((tpl.logoSizeMm || 16) * 8)));
    const hasCustom = Boolean(tpl.logoDataUrl && tpl.logoDataUrl.startsWith('data:image/'));
    const defaultLogoPath = path.join(publicDir, 'logo.png');
    if (!hasCustom && !fs.existsSync(defaultLogoPath)) return resolve(Buffer.alloc(0));

    const cacheKey = `${hasCustom ? tpl.logoDataUrl.slice(0, 64) + ':' + tpl.logoDataUrl.length : defaultLogoPath}:${targetDots}`;
    if (logoRasterCache.has(cacheKey)) {
        return resolve(logoRasterCache.get(cacheKey));
    }

    const args = [scriptPath, hasCustom ? '--stdin' : defaultLogoPath, String(targetDots)];
    const child = execFile('python3', args, { encoding: 'buffer', maxBuffer: 2 * 1024 * 1024, timeout: 3000 }, (err, stdout) => {
        if (err || !stdout || stdout.length === 0) {
            if (err) log(`Langkau cetak logo (pasang python3-pil jika belum): ${err.message}`);
            return resolve(Buffer.alloc(0));
        }
        logoRasterCache.set(cacheKey, stdout);
        resolve(stdout);
    });
    if (hasCustom) {
        child.stdin.end(tpl.logoDataUrl);
    }
});

// Build ESC/POS binary buffer from ticket + receipt template
const buildEscPosBuffer = async (ticket, tpl) => {
    const ESC = 0x1b;
    const GS = 0x1d;
    const chunks = [];
    const pushBytes = (...bytes) => chunks.push(Buffer.from(bytes));
    const pushText = (str = '') => {
        // Normalize Malay/Latin printable ASCII safely for standard thermal codepages
        const clean = String(str)
            .replace(/[–—]/g, '-')
            .replace(/[‘’]/g, "'")
            .replace(/[“”]/g, '"')
            .replace(/[^\x20-\x7E\n]/g, '');
        chunks.push(Buffer.from(`${clean}\n`, 'ascii'));
    };

    const cols = tpl.paperWidthMm >= 72 ? 42 : 32;
    const divider = '-'.repeat(cols);
    const alignCode = tpl.alignment === 'left' ? 0 : 1;

    pushBytes(ESC, 0x40); // Initialize printer
    pushBytes(ESC, 0x61, alignCode); // Alignment

    // Optional thermal raster logo (Jata Malaysia / custom logo)
    const logoBytes = await renderLogoEscPos(tpl);
    if (logoBytes.length > 0) {
        chunks.push(logoBytes);
    }

    // Header
    pushBytes(ESC, 0x45, 0x01); // Bold on
    if (tpl.headerLine1) pushText(tpl.headerLine1);
    if (tpl.headerLine2) pushText(tpl.headerLine2);
    pushBytes(ESC, 0x45, 0x00); // Bold off

    if (tpl.showDividers) pushText(divider);

    // Ticket label
    if (tpl.ticketLabel) {
        pushText(tpl.ticketLabel);
    }

    // Large bold ticket number (3x width x 3x height via GS ! 0x22, or 4x4 0x33 for 80mm)
    const numSizeByte = tpl.paperWidthMm >= 72 ? 0x33 : 0x22;
    pushBytes(ESC, 0x45, 0x01);
    pushBytes(GS, 0x21, numSizeByte);
    pushText(String(ticket.ticket_no || '1001'));
    pushBytes(GS, 0x21, 0x00); // Reset character size

    // Counter line (double height)
    const counterText = ticket.counter_name
        ? `KAUNTER ${ticket.counter_code} - ${ticket.counter_name}`
        : `KAUNTER ${ticket.counter_code}`;
    pushBytes(GS, 0x21, 0x01);
    pushText(counterText);
    pushBytes(GS, 0x21, 0x00);
    pushBytes(ESC, 0x45, 0x00);

    if (tpl.showServiceType && ticket.service_type) {
        pushText(String(ticket.service_type));
    }

    if (tpl.showDateTime) {
        const dt = ticket.issued_at ? new Date(ticket.issued_at) : new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const dateStr = `${pad(dt.getDate())}/${pad(dt.getMonth() + 1)}/${dt.getFullYear()} ${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
        pushText(dateStr);
    }

    if (tpl.showDividers) pushText(divider);

    if (tpl.footerLine1) pushText(tpl.footerLine1);
    if (tpl.footerLine2) pushText(tpl.footerLine2);

    // Optional native ESC/POS QR code linking directly to this ticket's live status & 1-5 rating
    if (tpl.showQrCode !== false && ticket.status_url) {
        const qrData = Buffer.from(String(ticket.status_url), 'ascii');
        const storeLen = qrData.length + 3;
        const pL = storeLen & 0xff;
        const pH = (storeLen >> 8) & 0xff;
        const moduleSize = tpl.paperWidthMm >= 72 ? 5 : 4;
        pushBytes(ESC, 0x61, 0x01); // Center QR
        pushBytes(GS, 0x28, 0x6b, 0x04, 0x00, 0x31, 0x41, 0x32, 0x00); // Model 2
        pushBytes(GS, 0x28, 0x6b, 0x03, 0x00, 0x31, 0x43, moduleSize); // Module size (4 or 5)
        pushBytes(GS, 0x28, 0x6b, 0x03, 0x00, 0x31, 0x45, 0x31); // Error correction M (49)
        pushBytes(GS, 0x28, 0x6b, pL, pH, 0x31, 0x50, 0x30); // Store QR data
        chunks.push(qrData);
        pushBytes(GS, 0x28, 0x6b, 0x03, 0x00, 0x31, 0x51, 0x30); // Print QR
        if (tpl.qrCaption) pushText(tpl.qrCaption);
        pushBytes(ESC, 0x61, alignCode);
        pushText('\n\n');
    } else {
        pushText('\n\n\n');
    }
    pushBytes(GS, 0x56, 0x42, 0x03); // Feed & partial cut

    return Buffer.concat(chunks);
};

const sendToPrinter = (target, buffer) => new Promise((resolve, reject) => {
    const str = String(target || '').trim();
    if (!str) return reject(new Error('Tiada pencetak ditetapkan.'));

    // Mode 1: TCP RAW (tcp://host:port)
    if (str.startsWith('tcp://')) {
        const match = str.match(/^tcp:\/\/([^:]+):(\d+)$/);
        if (!match) return reject(new Error(`Format TCP tidak sah: ${str}`));
        const [, host, portStr] = match;
        const socket = net.createConnection({ host, port: Number(portStr), timeout: 6000 }, () => {
            socket.end(buffer);
        });
        socket.on('timeout', () => {
            socket.destroy();
            reject(new Error(`Masa tamat menghubungi pencetak LAN ${host}:${portStr}.`));
        });
        socket.on('error', (err) => reject(new Error(`Gagal sambung pencetak LAN ${host}:${portStr}: ${err.message}`)));
        socket.on('close', (hadErr) => { if (!hadErr) resolve(); });
        return;
    }

    // Mode 2: CUPS (cups://queueName)
    if (str.startsWith('cups://')) {
        const queue = str.slice('cups://'.length);
        const child = execFile('lp', ['-d', queue, '-o', 'raw'], { timeout: 8000 }, (err, _out, stderr) => {
            if (err) return reject(new Error(`Ralat CUPS (${queue}): ${stderr || err.message}`));
            resolve();
        });
        child.stdin.end(buffer);
        return;
    }

    // Mode 3: Direct USB device (/dev/usb/lp0)
    if (str.startsWith('/dev/')) {
        fs.open(str, 'w', (openErr, fd) => {
            if (openErr) return reject(new Error(`Gagal buka pencetak USB ${str}: ${openErr.message}`));
            fs.write(fd, buffer, 0, buffer.length, null, (writeErr) => {
                fs.close(fd, () => {
                    if (writeErr) return reject(new Error(`Gagal cetak ke ${str}: ${writeErr.message}`));
                    resolve();
                });
            });
        });
        return;
    }

    // Fallback: treat bare name as CUPS queue
    const child = execFile('lp', ['-d', str, '-o', 'raw'], { timeout: 8000 }, (err, _out, stderr) => {
        if (err) return reject(new Error(`Ralat pencetak '${str}': ${stderr || err.message}`));
        resolve();
    });
    child.stdin.end(buffer);
});

let printQueue = Promise.resolve();

const printTicket = (ticket, templateOverride = null, printerOverride = '') => {
    const job = printQueue.then(async () => {
        const tpl = templateOverride ? sanitizeTemplate(templateOverride) : getReceiptTemplate();
        const target = resolveActivePrinter(tpl, printerOverride);
        const buf = await buildEscPosBuffer(ticket, tpl);
        await sendToPrinter(target, buf);
        return target;
    });
    printQueue = job.catch(() => {});
    return job;
};

const invokeQms = async (method, apiPath, body = null) => {
    const res = await fetch(`${config.QmsUrl}${apiPath}`, {
        method,
        headers: {
            'X-QMS-Kiosk-Token': config.DeviceToken,
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
        signal: AbortSignal.timeout(20000),
    });
    if (!res.ok) {
        const text = await res.text().catch(() => '');
        throw new Error(`QMS HTTP ${res.status}: ${text.slice(0, 180)}`);
    }
    return res.json();
};

const reportPrintResult = async (ticketId, printed, errorMessage = '') => {
    const body = printed
        ? { status: 'PRINTED' }
        : { status: 'FAILED', error: String(errorMessage).slice(0, 500) };
    try {
        await invokeQms('POST', `/api/kiosk/tickets/${ticketId}/print-result`, body);
    } catch (err) {
        log(`Tidak dapat lapor status cetakan tiket ${ticketId}: ${err.message}`);
    }
};

const sendJson = (res, statusCode, body) => {
    const payload = Buffer.from(JSON.stringify(body), 'utf8');
    res.writeHead(statusCode, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': payload.length,
        'Cache-Control': 'no-store',
    });
    res.end(payload);
};

const sendStatic = (res, fileName, contentType) => {
    const fullPath = path.join(publicDir, fileName);
    if (!fs.existsSync(fullPath)) {
        return sendJson(res, 404, { error: 'Fail tidak dijumpai.' });
    }
    const data = fs.readFileSync(fullPath);
    res.writeHead(200, {
        'Content-Type': contentType,
        'Content-Length': data.length,
        'Cache-Control': 'no-store',
    });
    res.end(data);
};

const readJsonBody = (req) => new Promise((resolve, reject) => {
    const chunks = [];
    let size = 0;
    req.on('data', (chunk) => {
        size += chunk.length;
        if (size > 1_000_000) {
            req.destroy();
            return reject(new Error('Permintaan terlalu besar.'));
        }
        chunks.push(chunk);
    });
    req.on('end', () => {
        try {
            const raw = Buffer.concat(chunks).toString('utf8').trim();
            if (!raw) return reject(new Error('Badan permintaan kosong.'));
            resolve(JSON.parse(raw));
        } catch (err) {
            reject(new Error(`JSON tidak sah: ${err.message}`));
        }
    });
    req.on('error', reject);
});

const staticRoutes = {
    '/': ['index.html', 'text/html; charset=utf-8'],
    '/index.html': ['index.html', 'text/html; charset=utf-8'],
    '/app.css': ['app.css', 'text/css; charset=utf-8'],
    '/app.js': ['app.js', 'application/javascript; charset=utf-8'],
    '/designer': ['designer.html', 'text/html; charset=utf-8'],
    '/designer.html': ['designer.html', 'text/html; charset=utf-8'],
    '/designer.css': ['designer.css', 'text/css; charset=utf-8'],
    '/designer.js': ['designer.js', 'application/javascript; charset=utf-8'],
    '/logo.png': ['logo.png', 'image/png'],
};

const server = http.createServer(async (req, res) => {
    try {
        const urlObj = new URL(req.url || '/', `http://${req.headers.host || '127.0.0.1'}`);
        const pathname = urlObj.pathname;

        if (req.method === 'GET' && staticRoutes[pathname]) {
            const [file, mime] = staticRoutes[pathname];
            return sendStatic(res, file, mime);
        }

        if (req.method === 'GET' && pathname === '/health') {
            const activePrinter = resolveActivePrinter();
            const printers = await listLinuxPrinters();
            const matched = printers.find((p) => p.name === activePrinter);
            return sendJson(res, 200, {
                ok: true,
                platform: 'linux',
                printer: activePrinter,
                printerOnline: matched ? Boolean(matched.online) : false,
                printerStatus: matched ? matched.status : 'Tidak Ditemui',
            });
        }

        if (req.method === 'GET' && pathname === '/printers') {
            return sendJson(res, 200, {
                active: resolveActivePrinter(),
                printers: await listLinuxPrinters(),
            });
        }

        if (req.method === 'GET' && pathname === '/counters') {
            const data = await invokeQms('GET', '/api/kiosk/counters');
            return sendJson(res, 200, data);
        }

        if (req.method === 'GET' && pathname === '/receipt-template') {
            const tpl = getReceiptTemplate();
            return sendJson(res, 200, {
                template: tpl,
                defaults: getDefaultTemplate(),
                printer: resolveActivePrinter(tpl),
                printers: await listLinuxPrinters(),
            });
        }

        if (req.method === 'POST' && pathname === '/receipt-template') {
            const payload = await readJsonBody(req);
            const saved = saveReceiptTemplate(payload);
            const activePrinter = resolveActivePrinter(saved);
            log(`Templat resit dikemas kini (${saved.paperWidthMm}mm, pencetak '${activePrinter}').`);
            return sendJson(res, 200, { ok: true, template: saved, printer: activePrinter });
        }

        if (req.method === 'POST' && pathname === '/test-print') {
            const payload = await readJsonBody(req);
            const sampleTicket = {
                ticket_no: payload.sampleTicketNo || '1001',
                counter_code: payload.sampleCounterCode || 'A',
                counter_name: payload.sampleCounterName || 'Sekolah Rendah',
                service_type: payload.sampleServiceType || 'Sekolah Rendah',
                issued_at: new Date().toISOString(),
            };
            const usedPrinter = await printTicket(sampleTicket, payload.template || null, payload.printerName || '');
            log(`Cetakan ujian resit berjaya dihantar ke '${usedPrinter}' (tanpa tiket QMS).`);
            return sendJson(res, 200, { ok: true, printed: true, printer: usedPrinter });
        }

        if (req.method === 'POST' && pathname === '/issue') {
            const payload = await readJsonBody(req);
            if (!['A', 'B'].includes(payload.counter) || !/^[a-f0-9]{64}$/.test(String(payload.request_id || ''))) {
                return sendJson(res, 422, { error: 'Permintaan kiosk tidak sah.' });
            }
            const issued = await invokeQms('POST', '/api/kiosk/tickets', {
                counter: payload.counter,
                request_id: payload.request_id,
            });
            const ticket = issued.ticket;
            try {
                const usedPrinter = await printTicket(ticket);
                await reportPrintResult(Number(ticket.id), true);
                log(`Tiket ${ticket.ticket_no} (Kaunter ${ticket.counter_code}) berjaya dicetak ke '${usedPrinter}'.`);
                return sendJson(res, 201, { ticket, printed: true });
            } catch (printErr) {
                await reportPrintResult(Number(ticket.id), false, printErr.message);
                log(`Gagal cetak tiket ${ticket.ticket_no}: ${printErr.message}`);
                return sendJson(res, 502, { ticket, printed: false, error: printErr.message });
            }
        }

        if (req.method === 'POST' && pathname === '/reprint') {
            const payload = await readJsonBody(req);
            const ticketId = Number(payload.ticket_id);
            if (!Number.isInteger(ticketId) || ticketId < 1) {
                return sendJson(res, 422, { error: 'ticket_id tidak sah.' });
            }
            const data = await invokeQms('GET', `/api/kiosk/tickets/${ticketId}`);
            const ticket = data.ticket;
            try {
                await printTicket(ticket);
                await reportPrintResult(ticketId, true);
                return sendJson(res, 200, { ticket, printed: true });
            } catch (printErr) {
                await reportPrintResult(ticketId, false, printErr.message);
                return sendJson(res, 502, { ticket, printed: false, error: printErr.message });
            }
        }

        return sendJson(res, 404, { error: 'Tidak dijumpai.' });
    } catch (err) {
        log(`Ralat permintaan: ${err.message}`);
        if (!res.headersSent) {
            sendJson(res, 502, { error: 'Tidak dapat menghubungi QMS atau pencetak. Sila maklumkan petugas.' });
        }
    }
});

server.listen(config.ListenPort, config.ListenAddress, () => {
    log(`PPDKU Linux Kiosk Connector berjalan di http://${config.ListenAddress}:${config.ListenPort}/ (pencetak: ${resolveActivePrinter()})`);
});
