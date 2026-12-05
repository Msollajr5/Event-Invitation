/**
 * Automated Responsive & Theme Audit (Phase F5)
 * Connects to headless Chrome via CDP (Node 24 built-in WebSocket) and tests every page
 * across 12 viewports (320px -> 2560px, landscape phone, tablet portrait & landscape)
 * in both Light and Dark modes. Fails if scrollWidth > innerWidth.
 * Also captures Light & Dark screenshots of Overview, Guests, Card designer, and Scanner banner.
 */
import fs from 'node:fs';
import path from 'node:path';
import { spawn } from 'node:child_process';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const SNAP_DIR = 'C:\\Users\\hp\\.gemini\\antigravity\\brain\\dfac377c-e952-4bce-a707-7f80af4a4f54\\scratch\\snaps';
const OUT_DIR = 'C:\\Users\\hp\\.gemini\\antigravity\\brain\\dfac377c-e952-4bce-a707-7f80af4a4f54';
const PORT = 9223;

const PAGES = [
  'dashboard.php', 'events.php', 'guests.php', 'invitations.php',
  'distribution.php', 'scanner.php', 'attendance.php', 'reports.php', 'invitation_studio.php'
];

const VIEWPORTS = [
  { name: '320', w: 320, h: 700 },
  { name: '375', w: 375, h: 812 },
  { name: '414', w: 414, h: 896 },
  { name: '768', w: 768, h: 1024 },
  { name: '1024', w: 1024, h: 768 },
  { name: '1280', w: 1280, h: 800 },
  { name: '1440', w: 1440, h: 900 },
  { name: '1920', w: 1920, h: 1080 },
  { name: '2560', w: 2560, h: 1440 },
  { name: 'landscape_844x390', w: 844, h: 390 },
  { name: 'tablet_810x1080', w: 810, h: 1080 },
  { name: 'tablet_1080x810', w: 1080, h: 810 }
];

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function waitForChrome() {
  for (let i = 0; i < 40; i++) {
    try {
      const res = await fetch(`http://127.0.0.1:${PORT}/json/list`);
      const list = await res.json();
      const page = list.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
      if (page) return page.webSocketDebuggerUrl;
    } catch (e) {}
    await sleep(200);
  }
  throw new Error('Chrome CDP did not start in time');
}

class CDP {
  constructor(wsUrl) {
    this.ws = new WebSocket(wsUrl);
    this.id = 0;
    this.pending = new Map();
    this.ready = new Promise((resolve, reject) => {
      this.ws.addEventListener('open', resolve);
      this.ws.addEventListener('error', reject);
    });
    this.ws.addEventListener('message', (ev) => {
      const msg = JSON.parse(ev.data);
      if (msg.id && this.pending.has(msg.id)) {
        const { resolve, reject } = this.pending.get(msg.id);
        this.pending.delete(msg.id);
        if (msg.error) reject(new Error(msg.error.message));
        else resolve(msg.result);
      }
    });
  }
  send(method, params = {}) {
    const id = ++this.id;
    return new Promise((resolve, reject) => {
      this.pending.set(id, { resolve, reject });
      this.ws.send(JSON.stringify({ id, method, params }));
    });
  }
  close() { try { this.ws.close(); } catch (e) {} }
}

const chromeProc = spawn(CHROME, [
  '--headless=new',
  '--disable-gpu',
  `--remote-debugging-port=${PORT}`,
  '--no-first-run',
  '--no-default-browser-check',
  'about:blank'
], { stdio: 'ignore' });

let cdp;
let failures = [];
let totalChecks = 0;

try {
  const wsUrl = await waitForChrome();
  cdp = new CDP(wsUrl);
  await cdp.ready;
  await cdp.send('Page.enable');
  await cdp.send('Runtime.enable');

  for (const page of PAGES) {
    const htmlFile = path.join(SNAP_DIR, page.replace('.php', '.html'));
    const fileUrl = 'file:///' + htmlFile.replace(/\\/g, '/');

    await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await cdp.send('Page.navigate', { url: fileUrl });
    await sleep(900);

    for (const theme of ['light', 'dark']) {
      await cdp.send('Runtime.evaluate', {
        expression: `document.documentElement.setAttribute('data-theme', '${theme}'); window.dispatchEvent(new CustomEvent('leula:themechange', { detail: { theme: '${theme}' } }));`
      });
      await sleep(120);

      for (const vp of VIEWPORTS) {
        totalChecks++;
        await cdp.send('Emulation.setDeviceMetricsOverride', {
          width: vp.w, height: vp.h, deviceScaleFactor: 1, mobile: vp.w < 768
        });
        await sleep(60);

        const ev = await cdp.send('Runtime.evaluate', {
          expression: `JSON.stringify({ sw: document.documentElement.scrollWidth, iw: window.innerWidth })`,
          returnByValue: true
        });
        const metrics = JSON.parse(ev.result.value);
        if (metrics.sw > metrics.iw + 1) {
          failures.push(`${page} [${theme}] @ ${vp.name} (${vp.w}x${vp.h}): scrollWidth=${metrics.sw} > innerWidth=${metrics.iw}`);
        }
      }

      // Capture required Light & Dark screenshots at 1440px, 768px, and 390px
      if (['dashboard.php', 'guests.php', 'invitation_studio.php', 'scanner.php'].includes(page)) {
        const baseName = page.replace('.php', '');
        const shotSizes = [
          { tag: '1440', w: 1440, h: 960, dpr: 1, mobile: false },
          { tag: '768', w: 768, h: 1024, dpr: 1, mobile: false },
          { tag: '390', w: 390, h: 844, dpr: 2, mobile: true }
        ];
        if (page === 'scanner.php') {
          await cdp.send('Runtime.evaluate', {
            expression: `if (typeof showScanBanner === 'function') showScanBanner('success', 'Thanks for coming', '<strong>Erick Msola</strong> &bull; VVIP', 'Admitted 1 guest(s) &bull; Main Gate');`
          });
        }
        for (const sz of shotSizes) {
          await cdp.send('Emulation.setDeviceMetricsOverride', {
            width: sz.w, height: sz.h, deviceScaleFactor: sz.dpr, mobile: sz.mobile
          });
          await cdp.send('Runtime.evaluate', {
            expression: `document.querySelectorAll('.ds-reveal').forEach(el => el.classList.add('is-visible')); void document.body.offsetHeight;`
          });
          await sleep(500);
          const shot = await cdp.send('Page.captureScreenshot', { format: 'png' });
          const outFile = path.join(OUT_DIR, `final_${baseName}_${theme}_${sz.tag}.png`);
          fs.writeFileSync(outFile, Buffer.from(shot.data, 'base64'));
        }
      }
    }
  }

  console.log(`RESPONSIVE AUDIT: ${totalChecks - failures.length}/${totalChecks} checks passed (${PAGES.length} pages x 12 viewports x 2 themes).`);
  if (failures.length) {
    console.log('OVERFLOWS FOUND:');
    failures.slice(0, 25).forEach((f) => console.log('  - ' + f));
  }
} finally {
  if (cdp) cdp.close();
  try { chromeProc.kill(); } catch (e) {}
}

process.exit(failures.length ? 1 : 0);
