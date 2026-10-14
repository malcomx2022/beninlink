// Captures du back-office local (base migrée S150) : admin, panneau marchand, responsable d'agence, super-admin, public.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fs = require('fs');
const OUT = process.env.CAPTURES || require('path').join(__dirname, 'captures');
const manifest = [];
async function connexion(page, base, email, mdp) {
  await page.goto(base + '/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=email]', email); await page.fill('input[name=password]', mdp);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => {}), page.click('button[type=submit], input[type=submit]')]);
  return page.url();
}
async function capturer(page, base, role, pages) {
  for (const [slug, chemin, full] of pages) {
    try {
      const r = await page.goto(base + chemin, { waitUntil: 'networkidle', timeout: 30000 });
      await page.waitForTimeout(500);
      // un pied de page fixe se retrouverait au milieu d'une capture pleine page : on le remet dans le flux
      if (full) { await page.addStyleTag({ content: 'footer, .footer, .main-footer, .site-footer { position: static !important; }' }).catch(() => {}); await page.waitForTimeout(100); }
      const titre = await page.title();
      const fichier = `${OUT}/bo-${role}-${slug}.png`;
      await page.screenshot({ path: fichier, fullPage: !!full });
      manifest.push({ role, slug, chemin, url: page.url(), status: r ? r.status() : null, titre });
      console.log(role, slug, r ? r.status() : '-', '|', titre, '|', page.url().replace(base, ''));
    } catch (e) { console.log(role, slug, 'ERREUR', e.message.split('\n')[0]); manifest.push({ role, slug, chemin, erreur: e.message.split('\n')[0] }); }
  }
}
async function liens(page) {
  return page.$$eval('aside a, nav a, .sidebar a, #sidebar a, .main-sidebar a, .side-nav a', els => els.map(e => `${e.textContent.replace(/\s+/g,' ').trim()} -> ${e.getAttribute('href')}`).filter(t => !t.startsWith(' ->') && !t.includes('#')));
}
(async () => {
  const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP pme.test 127.0.0.1'] });
  const base = 'http://pme.test:8089';
  // ── Administrateur du transporteur
  let ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' });
  let page = await ctx.newPage();
  await page.goto(base + '/login', { waitUntil: 'networkidle' });
  await page.screenshot({ path: `${OUT}/bo-commun-connexion.png` });
  await page.goto(base + '/password/reset', { waitUntil: 'networkidle' }).catch(() => {});
  await page.screenshot({ path: `${OUT}/bo-commun-mot-de-passe-oublie.png` });
  console.log('admin →', await connexion(page, base, 'company@wemaxdevs.com', '12345678'));
  const la = await liens(page); fs.writeFileSync(`${OUT}/liens-admin.txt`, la.join('\n'));
  await capturer(page, base, 'admin', [
    ['tableau-de-bord', '/dashboard'],
    ['colis-liste', '/admin/parcel/index'],
    ['colis-creation', '/admin/parcel/create', true],
    ['colis-fiche', '/admin/parcel/details/3', true],
    ['colis-historique', '/admin/parcel/logs/3'],
    ['colis-import', '/admin/parcel/import-parcel'],
    ['douane-alertes', '/admin/customs/alerts'],
    ['douane-regles', '/admin/customs/rules'],
    ['ramassage-regulier', '/admin/pickup-request/regular'],
    ['ramassage-express', '/admin/pickup-request/express'],
    ['marchands-liste', '/admin/merchant/index'],
    ['marchand-creation', '/admin/merchant/create', true],
    ['marchand-fiche', '/admin/merchant/view/2', true],
    ['marchands-paiements', '/admin/payment/index'],
    ['livreurs-liste', '/admin/deliveryman'],
    ['livreur-creation', '/admin/deliveryman/create', true],
    ['agences-liste', '/admin/hubs'],
    ['agence-creation', '/admin/hubs/create', true],
    ['agences-responsables', '/admin/hub/incharge/1/index'],
    ['agences-paiements', '/admin/request/hub/payment/index'],
    ['recharges', '/admin/wallet-request'],
    ['paiements-recus', '/admin/online-payment-list'],
    ['comptes-tetes', '/admin/account-heads'],
    ['comptes-liste', '/admin/accounts/index'],
    ['transfert-fonds', '/admin/fund-transfer/index'],
    ['revenus', '/admin/income'],
    ['depenses', '/admin/expense'],
    ['transactions-bancaires', '/admin/bank-transaction'],
    ['releves-payes', '/admin/paid/invoice'],
    ['facture-manuelle', '/admin/settings/invoice-generate-menually/index'],
    ['salaire-generer', '/admin/salary/salary-generate'],
    ['salaires', '/admin/salarys'],
    ['departements', '/admin/departments'],
    ['designations', '/admin/designations'],
    ['rapport-statut-colis', '/admin/reports/parcel-reports'],
    ['rapport-sommaire', '/admin/reports/parcel-total-summery'],
    ['rapport-marchand-agence-livreur', '/admin/reports/merchant-hub-deliveryman'],
    ['journaux', '/admin/logs'],
    ['fraude', '/admin/fraud'],
    ['taches', '/admin/todo/todo_list'],
    ['support', '/admin/support/index'],
    ['push', '/admin/push-notification'],
    ['offres', '/admin/news-offer'],
    ['roles', '/admin/roles'],
    ['role-creation', '/admin/roles/create', true],
    ['utilisateurs', '/admin/users'],
    ['abonnement', '/subscription'],
    ['parametres-generaux', '/admin/general-settings/index', true],
    ['zones-bareme', '/admin/delivery-zone/index', true],
    ['zones-grille', '/admin/delivery-zone/grid', true],
    ['categories-livraison', '/admin/delivery-category/index'],
    ['types-livraison', '/admin/delivery-type/index'],
    ['liquide-fragile-tva', '/admin/liquid-fragile/index'],
    ['sms-parametres', '/admin/sms-settings/index'],
    ['sms-envoi', '/admin/sms-send-settings/index'],
    ['emballage', '/admin/packaging/index'],
    ['site-public', '/admin/front-web/section'],
    ['sauvegarde', '/admin/database-backup'],
    ['profil', '/admin/profile/2'],
    ['mot-de-passe', '/admin/profile/change-password/2'],
  ]);
  await ctx.close();
  // ── PME (panneau marchand web)
  ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' }); page = await ctx.newPage();
  console.log('marchand →', await connexion(page, base, 'pilote1@recette.beninlink.app', 'pilote2026'));
  await capturer(page, base, 'marchand', [
    ['tableau-de-bord', '/dashboard'],
    ['colis-liste', '/merchant/parcel/index'],
    ['colis-creation', '/merchant/parcel/create', true],
    ['colis-fiche', '/merchant/parcel/details/1', true],
    ['colis-historique', '/merchant/parcel/logs/1'],
    ['colis-import', '/merchant/parcel/import-parcel'],
    ['banque-colis', '/merchant/parcel-bank/index'],
    ['portefeuille', '/merchant/my-wallet'],
    ['recharge', '/merchant/my-wallet/recharge'],
    ['paiements-recus', '/merchant/payment/received'],
    ['releves', '/merchant/invoice'],
    ['comptes-paiement', '/merchant/accounts/payment-accounts'],
    ['demande-retrait', '/merchant/payment-request/index'],
    ['demande-retrait-creation', '/merchant/payment-request/create'],
    ['transactions-compte', '/merchant/accounts/account-transaction'],
    ['releves-mouvements', '/merchant/accounts/statements'],
    ['points-ramassage', '/merchant/shops/index'],
    ['point-ramassage-creation', '/merchant/shops/create', true],
    ['frais-livraison', '/merchant/settings/delivery-charges'],
    ['frais-cod', '/merchant/settings/cod-charges'],
    ['fraude', '/merchant/fraud'],
    ['support', '/merchant/support/index'],
    ['rapport-statut', '/merchant/reports/parcel-reports'],
    ['sommaire', '/merchant/reports/total-summery'],
    ['profil', '/merchant/profile/5', true],
    ['mot-de-passe', '/merchant/profile/change-password/5'],
  ]);
  await ctx.close();
  // ── Responsable d'agence (compte branch@wemaxdevs.com, type INCHARGE)
  ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' }); page = await ctx.newPage();
  console.log('agence →', await connexion(page, base, 'agence.cadjehoun@recette.beninlink.app', 'pilote2026'));
  const lh = await liens(page); fs.writeFileSync(`${OUT}/liens-agence.txt`, lh.join('\n'));
  await capturer(page, base, 'agence', [
    ['tableau-de-bord', '/dashboard'],
    ['colis-liste', '/admin/parcel/index'],
    ['livreurs', '/admin/deliveryman'],
    ['demandes-paiement', '/admin/hub/payment-request/index'],
    ['demande-paiement-creation', '/admin/hub/payment-request/create'],
    ['remises-livreurs', '/admin/hub/cash-received-deliveryman'],
    ['remise-livreur-creation', '/admin/hub/cash-received-deliveryman/create'],
  ]);
  await ctx.close();
  // ── Super-administrateur (domaine central : localhost)
  ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' }); page = await ctx.newPage();
  const central = 'http://localhost:8089';
  console.log('super-admin →', await connexion(page, central, 'admin@wemaxdevs.com', '12345678'));
  const ls = await liens(page); fs.writeFileSync(`${OUT}/liens-superadmin.txt`, ls.join('\n'));
  await capturer(page, central, 'superadmin', [
    ['tableau-de-bord', '/dashboard'],
    ['societes', '/super-admin/company'],
    ['societe-creation', '/super-admin/company/create', true],
    ['forfaits', '/super-admin/plan'],
    ['abonnements', '/admin/subscription/history'],
    ['reporting-saas', '/super-admin/reporting'],
    ['devises', '/super-admin/currency'],
    ['categories', '/super-admin/category/index'],
    ['parametres-generaux', '/admin/general-settings/index', true],
  ]);
  await ctx.close();
  // ── Public : accueil + suivi
  ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' }); page = await ctx.newPage();
  await page.goto(base + '/', { waitUntil: 'networkidle' }).catch(() => {});
  await page.screenshot({ path: `${OUT}/bo-public-accueil.png` });
  await page.goto(base + '/tracking', { waitUntil: 'networkidle' }).catch(() => {});
  await page.screenshot({ path: `${OUT}/bo-public-suivi.png` });
  fs.writeFileSync(`${OUT}/manifest-backoffice.json`, JSON.stringify(manifest, null, 2));
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
