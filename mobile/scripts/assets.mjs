#!/usr/bin/env node
/**
 * Ativos do app (Android, iPhone, casca local e lojas) a partir do ícone da marca em mobile/marca/icone-512.png
 * (o mesmo ícone 512 do PWA do painel). Rodar de novo sempre que a marca mudar:
 *   npm run assets
 *
 * O ícone original tem fundo branco. Para a abertura escura, o ícone adaptativo e a notificação, o branco vira
 * transparência ("cor para alfa"), sem perder o degradê verde/azul.
 */
import { mkdir, readFile, readdir, writeFile } from "node:fs/promises";
import { existsSync } from "node:fs";
import sharp from "sharp";

const SOURCE = "marca/icone-512.png";
const RES = "android/app/src/main/res";
const IOS = "ios/App/App/Assets.xcassets";
const STORE = "marca/loja";

const DARK = { r: 0x18, g: 0x18, b: 0x1b, alpha: 1 };
const WHITE = { r: 255, g: 255, b: 255, alpha: 1 };
const CLEAR = { r: 0, g: 0, b: 0, alpha: 0 };

/** O símbolo sem o fundo branco, recortado rente. */
async function symbol() {
  const { data, info } = await sharp(SOURCE).removeAlpha().raw().toBuffer({ resolveWithObject: true });
  const out = Buffer.alloc(info.width * info.height * 4);
  for (let i = 0, j = 0; i < data.length; i += 3, j += 4) {
    const [r, g, b] = [data[i], data[i + 1], data[i + 2]];
    // Quanto o pixel se afasta do branco: essa é a opacidade da tinta sobre o branco.
    const a = Math.max(255 - r, 255 - g, 255 - b) / 255;
    if (a < 0.02) continue;
    const un = (c) => Math.max(0, Math.min(255, Math.round((c - 255 * (1 - a)) / a)));
    out[j] = un(r);
    out[j + 1] = un(g);
    out[j + 2] = un(b);
    out[j + 3] = Math.round(a * 255);
  }
  return sharp(out, { raw: { width: info.width, height: info.height, channels: 4 } }).trim({ threshold: 1 }).png().toBuffer();
}

const SYMBOL = await symbol();

/** O símbolo centralizado num quadrado; `scale` é a fração do lado que ele ocupa. */
async function centered(size, scale, background, input = SYMBOL) {
  const box = Math.round(size * scale);
  const inner = await sharp(input).resize({ width: box, height: box, fit: "contain", background: CLEAR }).png().toBuffer();
  return sharp({ create: { width: size, height: size, channels: 4, background } })
    .composite([{ input: inner, gravity: "center" }])
    .png()
    .toBuffer();
}

/** Recorta com cantos arredondados (`radius` = metade do lado vira círculo). */
function rounded(buffer, size, radius) {
  const mask = Buffer.from(`<svg width="${size}" height="${size}"><rect width="${size}" height="${size}" rx="${radius}" ry="${radius}"/></svg>`);
  return sharp(buffer).composite([{ input: mask, blend: "dest-in" }]);
}

/** Silhueta branca (ícone da barra de notificações do Android: só o alfa conta). */
async function silhouette(size) {
  const shape = await centered(size, 0.9, CLEAR);
  const alpha = await sharp(shape).extractChannel("alpha").raw().toBuffer();
  return sharp({ create: { width: size, height: size, channels: 3, background: { r: 255, g: 255, b: 255 } } })
    .joinChannel(alpha, { raw: { width: size, height: size, channels: 1 } })
    .png();
}

const save = (pipeline, file) => pipeline.png({ compressionLevel: 9 }).toFile(file);

// Casca local: a tela de reserva usa o arquivo; a página "sem conexão" leva o símbolo embutido, porque com
// `server.url` o Capacitor serve só o HTML de erro, não os arquivos ao lado dele.
await save(sharp(await centered(192, 1, CLEAR)), "shell/brasapay-simbolo.png");
const OFFLINE = "shell/offline.html";
const embedded = (await sharp(await centered(144, 1, CLEAR)).webp({ quality: 88 }).toBuffer()).toString("base64");
await writeFile(OFFLINE, (await readFile(OFFLINE, "utf8")).replace(/(<img src=")[^"]*(")/, `$1data:image/webp;base64,${embedded}$2`));

// Android: ícone legado (48 dp), redondo e a frente do ícone adaptativo (108 dp; o símbolo cabe na área segura de
// 66 dp). O fundo do ícone adaptativo é branco (values/ic_launcher_background.xml), como o ícone do PWA.
const DENSITIES = { mdpi: 1, hdpi: 1.5, xhdpi: 2, xxhdpi: 3, xxxhdpi: 4 };
for (const [name, factor] of Object.entries(DENSITIES)) {
  const dir = `${RES}/mipmap-${name}`;
  await mkdir(dir, { recursive: true });
  const legacy = Math.round(48 * factor);
  const adaptive = Math.round(108 * factor);
  await save(rounded(await centered(legacy, 0.7, WHITE), legacy, Math.round(legacy * 0.2)), `${dir}/ic_launcher.png`);
  await save(rounded(await centered(legacy, 0.6, WHITE), legacy, legacy / 2), `${dir}/ic_launcher_round.png`);
  await save(sharp(await centered(adaptive, 0.5, CLEAR)), `${dir}/ic_launcher_foreground.png`);

  // Notificação: 24 dp, silhueta branca.
  const stat = `${RES}/drawable-${name}`;
  await mkdir(stat, { recursive: true });
  await save(await silhouette(Math.round(24 * factor)), `${stat}/ic_stat_brasapay.png`);
}
await writeFile(
  `${RES}/values/ic_launcher_background.xml`,
  `<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_background">#FFFFFF</color>\n</resources>\n`,
);
await writeFile(
  `${RES}/values/brasapay_colors.xml`,
  `<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <!-- Cor de destaque das notificações (a mesma do tema do PWA). -->\n    <color name="brasapay_notificacao">#0D8D95</color>\n    <color name="brasapay_fundo">#18181B</color>\n</resources>\n`,
);

// Abertura: fundo escuro do painel com o símbolo no centro. Reescreve cada splash.png do modelo no mesmo tamanho.
async function splash(width, height) {
  const side = Math.round(Math.min(width, height) * 0.28);
  const mark = await sharp(SYMBOL).resize({ width: side, height: side, fit: "contain", background: CLEAR }).png().toBuffer();
  return sharp({ create: { width, height, channels: 4, background: DARK } }).composite([{ input: mark, gravity: "center" }]);
}
for (const dir of await readdir(RES)) {
  const file = `${RES}/${dir}/splash.png`;
  if (!dir.startsWith("drawable") || !existsSync(file)) continue;
  const { width, height } = await sharp(file).metadata();
  await save(await splash(width, height), file);
}

// iPhone: ícone 1024 sem transparência (a Apple recusa ícone com alfa) e a abertura 2732.
if (existsSync(IOS)) {
  const iconDir = `${IOS}/AppIcon.appiconset`;
  for (const f of await readdir(iconDir)) {
    if (!f.endsWith(".png")) continue;
    const { width } = await sharp(`${iconDir}/${f}`).metadata();
    await sharp(await centered(width, 0.72, WHITE)).removeAlpha().png().toFile(`${iconDir}/${f}`);
  }
  const splashDir = `${IOS}/Splash.imageset`;
  for (const f of await readdir(splashDir)) {
    if (!f.endsWith(".png")) continue;
    const { width, height } = await sharp(`${splashDir}/${f}`).metadata();
    await save(await splash(width, height), `${splashDir}/${f}`);
  }
}

// Lojas: ícone 512 do Google Play (sem transparência) e o recurso gráfico 1024 × 500.
await mkdir(STORE, { recursive: true });
await sharp(await centered(512, 0.72, WHITE)).removeAlpha().png().toFile(`${STORE}/icone-512.png`);
{
  const mark = await sharp(SYMBOL).resize({ width: 260, height: 260, fit: "contain", background: CLEAR }).png().toBuffer();
  const title = Buffer.from(
    `<svg width="1024" height="500" xmlns="http://www.w3.org/2000/svg">
      <text x="560" y="262" font-family="Segoe UI, Roboto, Arial, sans-serif" font-size="88" font-weight="700" fill="#F4F4F5">BrasaPay</text>
      <text x="562" y="318" font-family="Segoe UI, Roboto, Arial, sans-serif" font-size="30" fill="#A1A1AA">Suas vendas na palma da mão</text>
    </svg>`,
  );
  await sharp({ create: { width: 1024, height: 500, channels: 4, background: DARK } })
    .composite([
      { input: mark, left: 250, top: 120 },
      { input: title, left: 0, top: 0 },
    ])
    .removeAlpha()
    .png()
    .toFile(`${STORE}/recurso-grafico-1024x500.png`);
}

console.log("Ativos gerados: shell/, android/res, ios/Assets.xcassets e marca/loja.");
