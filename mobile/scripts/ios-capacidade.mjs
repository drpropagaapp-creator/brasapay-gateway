// Garante que o identificador do app na Apple tem as capacidades que o app declara: "Associated Domains" (o
// link que abre o app) e "Push Notifications" (avisos de venda). Sem a capacidade ligada, a assinatura é recusada.
// Roda no GitHub Actions, com a chave da App Store Connect guardada nos segredos do repositório. Nada da chave é impresso:
// a saída é só "já estava ligada", "ligada agora" ou o erro que a Apple devolveu.
import { createPrivateKey, sign } from "node:crypto";

const { ASC_KEY_ID: kid, ASC_ISSUER_ID: iss, ASC_PRIVATE_KEY: pem } = process.env;
const BUNDLE = process.env.BUNDLE_ID ?? "br.com.brasapay.app";
const CAPABILITIES = [
  ["ASSOCIATED_DOMAINS", "Associated Domains"],
  ["PUSH_NOTIFICATIONS", "Push Notifications"],
];

if (!kid || !iss || !pem) {
  console.error("Faltam os segredos ASC_KEY_ID, ASC_ISSUER_ID ou ASC_PRIVATE_KEY.");
  process.exit(1);
}

const b64 = (v) => Buffer.from(typeof v === "string" ? v : JSON.stringify(v)).toString("base64url");

/** Credencial de curta duração (10 min) no formato que a App Store Connect pede (JWT ES256). */
function token() {
  const now = Math.floor(Date.now() / 1000);
  const head = b64({ alg: "ES256", kid, typ: "JWT" });
  const body = b64({ iss, iat: now, exp: now + 600, aud: "appstoreconnect-v1" });
  const signature = sign("sha256", Buffer.from(`${head}.${body}`), { key: createPrivateKey(pem), dsaEncoding: "ieee-p1363" });
  return `${head}.${body}.${signature.toString("base64url")}`;
}

async function api(path, init = {}) {
  const res = await fetch(`https://api.appstoreconnect.apple.com${path}`, { ...init, headers: { Authorization: `Bearer ${token()}`, "Content-Type": "application/json" } });
  const text = await res.text();
  if (!res.ok) {
    let detail = text.slice(0, 600);
    try {
      detail = JSON.parse(text).errors.map((e) => `${e.code}: ${e.detail ?? e.title}`).join(" | ");
    } catch {
      /* resposta que não é JSON: vai o começo do texto */
    }
    const error = new Error(`A App Store Connect respondeu ${res.status} em ${path.split("?")[0]}: ${detail}`);
    error.status = res.status;
    throw error;
  }
  return text ? JSON.parse(text) : null;
}

const found = await api(`/v1/bundleIds?filter[identifier]=${encodeURIComponent(BUNDLE)}&limit=200`);
const bundle = found.data.find((b) => b.attributes.identifier === BUNDLE);
if (!bundle) {
  console.error(`O identificador ${BUNDLE} não foi encontrado nesta conta da Apple. Cadastre em Certificates, IDs & Profiles → Identifiers (ou ao criar o app na App Store Connect).`);
  process.exit(1);
}

// Esta consulta não aceita "limit" (a Apple recusa com 400): vem a lista inteira, que é curta.
const current = await api(`/v1/bundleIds/${bundle.id}/bundleIdCapabilities`);
for (const [capability, label] of CAPABILITIES) {
  if (current.data.some((c) => c.attributes.capabilityType === capability)) {
    console.log(`${label}: já estava ligada no identificador do app.`);
    continue;
  }
  try {
    await api("/v1/bundleIdCapabilities", {
      method: "POST",
      body: JSON.stringify({ data: { type: "bundleIdCapabilities", attributes: { capabilityType: capability }, relationships: { bundleId: { data: { type: "bundleIds", id: bundle.id } } } } }),
    });
    console.log(`${label}: ligada agora no identificador do app.`);
  } catch (e) {
    // Outra execução ligou no mesmo instante: o resultado é o mesmo.
    if (e.status === 409) console.log(`${label}: já estava ligada no identificador do app.`);
    else throw e;
  }
}
