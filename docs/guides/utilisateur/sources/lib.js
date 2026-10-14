// Aides docx-js pour les trois guides utilisateur BeninLink (charte : vert profond #12503A, ocre #E0A63C).
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, AlignmentType, ImageRun, Table, TableRow, TableCell,
  WidthType, ShadingType, BorderStyle, PageBreak, LevelFormat, TableOfContents, Header, Footer, PageNumber,
  convertMillimetersToTwip, VerticalAlign,
} = require('docx');

const VERT = '12503A', OCRE = 'E0A63C', GRIS = '5F6B66', FOND = 'F3F6F4', ROUGE = 'B3261E';
const CAPTURES = process.env.CAPTURES || path.join(__dirname, 'captures');
const LARGEUR_TEXTE = convertMillimetersToTwip(160); // A4 (210) − 2 × 25 mm

const sizeOf = (buffer) => {
  // PNG : largeur/hauteur dans l'en-tête IHDR
  return { width: buffer.readUInt32BE(16), height: buffer.readUInt32BE(20) };
};

function texte(t, opts = {}) { return new TextRun({ text: t, font: 'Calibri', size: 22, ...opts }); }
function p(t, opts = {}) {
  const runs = Array.isArray(t) ? t : [texte(t)];
  return new Paragraph({ children: runs, spacing: { after: 120, line: 300 }, ...opts });
}
function gras(t) { return texte(t, { bold: true }); }
// registre des titres : le sommaire statique le lit (le champ TOC de Word reste vide tant qu'il n'est pas mis à jour)
const titres = [];
function h1(t) { titres.push({ niveau: 1, t }); return new Paragraph({ text: t, heading: HeadingLevel.HEADING_1, spacing: { before: 360, after: 160 } }); }
function h2(t) { titres.push({ niveau: 2, t }); return new Paragraph({ text: t, heading: HeadingLevel.HEADING_2, spacing: { before: 280, after: 120 } }); }
function h3(t) { return new Paragraph({ text: t, heading: HeadingLevel.HEADING_3, spacing: { before: 200, after: 80 } }); }
function puce(t, niveau = 0) {
  const runs = Array.isArray(t) ? t : [texte(t)];
  return new Paragraph({ children: runs, numbering: { reference: 'puces', level: niveau }, spacing: { after: 60, line: 290 } });
}
let compteurListes = 0;
function etapes(items) {
  // chaque liste numérotée repart à 1 : une instance de numérotation par liste
  const instance = compteurListes++;
  return items.map((t) => new Paragraph({ children: Array.isArray(t) ? t : [texte(t)], numbering: { reference: 'etapes', level: 0, instance }, spacing: { after: 80, line: 290 } }));
}
function encadre(titre, t, couleur = VERT) {
  const runs = Array.isArray(t) ? t : [texte(t)];
  return new Table({
    width: { size: LARGEUR_TEXTE, type: WidthType.DXA }, columnWidths: [LARGEUR_TEXTE],
    rows: [new TableRow({ children: [new TableCell({
      width: { size: LARGEUR_TEXTE, type: WidthType.DXA },
      shading: { type: ShadingType.CLEAR, color: 'auto', fill: FOND },
      borders: { top: { style: BorderStyle.NONE, size: 0 }, bottom: { style: BorderStyle.NONE, size: 0 }, right: { style: BorderStyle.NONE, size: 0 }, left: { style: BorderStyle.SINGLE, size: 24, color: couleur } },
      margins: { top: 120, bottom: 120, left: 200, right: 200 },
      children: [new Paragraph({ children: [texte(titre, { bold: true, color: couleur })], spacing: { after: 60 } }), new Paragraph({ children: runs, spacing: { after: 0, line: 290 } })],
    })] })],
  });
}
const astuce = (t) => encadre('Astuce', t, VERT);
const attention = (t) => encadre('Attention', t, ROUGE);
const info = (t) => encadre('À savoir', t, OCRE);

function image(nom, legende, largeurMm = 160) {
  const chemin = path.join(CAPTURES, nom);
  if (!fs.existsSync(chemin)) { throw new Error('capture absente : ' + nom); }
  const buffer = fs.readFileSync(chemin);
  const { width, height } = sizeOf(buffer);
  let largeurPt = largeurMm * 72 / 25.4;
  let hauteurPt = largeurPt * height / width;
  // une capture pleine page ne dépasse pas la hauteur utile d'une page A4 (≈ 200 mm pour l'image)
  const hauteurMax = 200 * 72 / 25.4;
  if (hauteurPt > hauteurMax) { largeurPt = largeurPt * hauteurMax / hauteurPt; hauteurPt = hauteurMax; }
  return [
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 120, after: 40 }, keepNext: true,
      children: [new ImageRun({ type: 'png', data: buffer, transformation: { width: Math.round(largeurPt), height: Math.round(hauteurPt) } })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 200 }, children: [texte(legende, { italics: true, size: 18, color: GRIS })] }),
  ];
}
// deux captures de téléphone côte à côte
function deuxImages(nom1, legende1, nom2, legende2, largeurMm = 70) {
  const cellule = (nom, legende) => {
    const buffer = fs.readFileSync(path.join(CAPTURES, nom));
    const { width, height } = sizeOf(buffer);
    const largeurPt = largeurMm * 72 / 25.4;
    return new TableCell({ width: { size: LARGEUR_TEXTE / 2, type: WidthType.DXA }, borders: sansBordure(), verticalAlign: VerticalAlign.TOP, margins: { top: 60, bottom: 60, left: 60, right: 60 }, children: [
      new Paragraph({ alignment: AlignmentType.CENTER, children: [new ImageRun({ type: 'png', data: buffer, transformation: { width: Math.round(largeurPt), height: Math.round(largeurPt * height / width) } })] }),
      new Paragraph({ alignment: AlignmentType.CENTER, children: [texte(legende, { italics: true, size: 18, color: GRIS })] }),
    ] });
  };
  return new Table({ width: { size: LARGEUR_TEXTE, type: WidthType.DXA }, columnWidths: [LARGEUR_TEXTE / 2, LARGEUR_TEXTE / 2], rows: [new TableRow({ children: [cellule(nom1, legende1), cellule(nom2, legende2)] })] });
}
function sansBordure() { const n = { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' }; return { top: n, bottom: n, left: n, right: n }; }

function tableau(entetes, lignes, largeurs) {
  const total = LARGEUR_TEXTE;
  const cols = largeurs ? largeurs.map((l) => Math.round(total * l)) : entetes.map(() => Math.round(total / entetes.length));
  const bord = { style: BorderStyle.SINGLE, size: 4, color: 'C9D3CE' };
  const borders = { top: bord, bottom: bord, left: bord, right: bord };
  const cellule = (t, i, entete) => new TableCell({ width: { size: cols[i], type: WidthType.DXA }, borders, margins: { top: 60, bottom: 60, left: 100, right: 100 },
    shading: entete ? { type: ShadingType.CLEAR, color: 'auto', fill: VERT } : undefined,
    children: [new Paragraph({ children: [texte(String(t), entete ? { bold: true, color: 'FFFFFF', size: 20 } : { size: 20 })], spacing: { after: 0, line: 260 } })] });
  return new Table({ width: { size: total, type: WidthType.DXA }, columnWidths: cols, rows: [
    new TableRow({ tableHeader: true, children: entetes.map((e, i) => cellule(e, i, true)) }),
    ...lignes.map((l) => new TableRow({ children: l.map((c, i) => cellule(c, i, false)) })),
  ] });
}
const saut = () => new Paragraph({ children: [new PageBreak()] });

function couverture(titre, sousTitre, version) {
  return [
    new Paragraph({ spacing: { before: 2400 } }),
    new Paragraph({ children: [texte('BeninLink', { bold: true, size: 56, color: VERT })], spacing: { after: 200 } }),
    new Paragraph({ children: [texte(titre, { bold: true, size: 40 })], spacing: { after: 200 } }),
    new Paragraph({ children: [texte(sousTitre, { size: 26, color: GRIS })], spacing: { after: 600 } }),
    new Paragraph({ children: [texte(version, { size: 20, color: GRIS })] }),
    new Paragraph({ children: [texte('Montants en FCFA entiers · Langue : français', { size: 20, color: GRIS })] }),
    saut(),
  ];
}

function document(titre, sections, version) {
  return new Document({
    creator: 'BeninLink', title: titre, description: 'Guide utilisateur BeninLink',
    styles: {
      default: { document: { run: { font: 'Calibri', size: 22 } } },
      paragraphStyles: [
        { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { size: 34, bold: true, color: VERT, font: 'Calibri' }, paragraph: { spacing: { before: 360, after: 160 }, outlineLevel: 0 } },
        { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { size: 28, bold: true, color: VERT, font: 'Calibri' }, paragraph: { spacing: { before: 280, after: 120 }, outlineLevel: 1 } },
        { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { size: 24, bold: true, color: '1F3B31', font: 'Calibri' }, paragraph: { spacing: { before: 200, after: 80 }, outlineLevel: 2 } },
      ],
    },
    numbering: { config: [
      { reference: 'puces', levels: [
        { level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 560, hanging: 280 } } } },
        { level: 1, format: LevelFormat.BULLET, text: '–', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 1000, hanging: 280 } } } },
      ] },
      { reference: 'etapes', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 560, hanging: 360 } } } }] },
    ] },
    sections: [{
      properties: { page: { margin: { top: convertMillimetersToTwip(22), bottom: convertMillimetersToTwip(22), left: convertMillimetersToTwip(25), right: convertMillimetersToTwip(25) } } },
      headers: { default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [texte(titre, { size: 18, color: GRIS })] })] }) },
      footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [texte('BeninLink — ' + version + ' — page ', { size: 18, color: GRIS }), new TextRun({ children: [PageNumber.CURRENT], size: 18, color: GRIS, font: 'Calibri' })] })] }) },
      children: sections,
    }],
  });
}
function sommaire() {
  const lignes = titres.map(({ niveau, t }) => new Paragraph({
    children: [texte(t, niveau === 1 ? { bold: true, color: VERT } : { color: GRIS })],
    spacing: { after: niveau === 1 ? 60 : 30, before: niveau === 1 ? 120 : 0 },
    indent: { left: niveau === 1 ? 0 : 480 },
  }));
  return [new Paragraph({ children: [texte('Sommaire', { bold: true, size: 34, color: VERT })], spacing: { after: 200 } }), ...lignes, saut()];
}
async function ecrire(doc, chemin) {
  const buffer = await Packer.toBuffer(doc);
  fs.mkdirSync(path.dirname(chemin), { recursive: true });
  fs.writeFileSync(chemin, buffer);
  console.log('écrit', chemin, Math.round(buffer.length / 1024), 'Ko');
}
module.exports = { texte, p, gras, h1, h2, h3, puce, etapes, astuce, attention, info, image, deuxImages, tableau, saut, couverture, document, sommaire, ecrire, CAPTURES };
