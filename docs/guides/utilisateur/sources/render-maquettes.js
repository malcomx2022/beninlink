// Rend chaque écran des maquettes HTML en PNG (fond du téléphone / de la page).
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const path = require('path');
const fs = require('fs');
const out = process.env.CAPTURES || require('path').join(__dirname, 'captures');
const maquettes = '/home/user/beninlink/maquettes';
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1400, height: 1000 }, deviceScaleFactor: 2 });
  const page = await ctx.newPage();
  // Apps mobiles : écrans .screen[data-screen], fonction go(id), élément .phone
  for (const [file, prefix] of [['1_app_marchand.html', 'marchand'], ['2_app_livreur.html', 'livreur']]) {
    await page.goto('file://' + path.join(maquettes, file), { waitUntil: 'networkidle' });
    await page.waitForTimeout(800);
    const screens = await page.$$eval('.screen', els => els.map(e => ({ id: e.getAttribute('data-screen'), title: e.getAttribute('data-title') })));
    for (const s of screens) {
      await page.evaluate(id => { if (typeof go === 'function') go(id); }, s.id);
      await page.waitForTimeout(250);
      const phone = await page.$('.phone');
      const file = path.join(out, `${prefix}-${s.id}.png`);
      await phone.screenshot({ path: file });
      console.log(prefix, s.id, '—', s.title);
    }
  }
  // Back-office : vues .view[data-view], fonction ? on cherche un sélecteur de navigation
  await page.goto('file://' + path.join(maquettes, '3_back_office_web.html'), { waitUntil: 'networkidle' });
  await page.waitForTimeout(800);
  const views = await page.$$eval('.view', els => els.map(e => e.getAttribute('data-view')));
  const fns = await page.evaluate(() => Object.keys(window).filter(k => typeof window[k] === 'function' && /show|go|nav|view|open/i.test(k)));
  console.log('back-office views:', views.join(', '), '| fns:', fns.join(', '));
  for (const v of views) {
    await page.evaluate(v => {
      document.querySelectorAll('.view').forEach(e => e.classList.remove('on'));
      const el = document.querySelector(`.view[data-view="${v}"]`); if (el) el.classList.add('on');
      const nav = document.querySelector(`[data-go="${v}"], [data-nav="${v}"], a[href="#${v}"]`); if (nav) { document.querySelectorAll('.nav a, .menu a, [data-go]').forEach(a => a.classList.remove('on','active')); nav.classList.add('on'); }
      const t = document.getElementById('ptitle'); const src = el && el.getAttribute('data-title'); if (t && src) t.textContent = src;
    }, v);
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, `backoffice-${v}.png`), fullPage: false });
    console.log('backoffice', v);
  }
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
