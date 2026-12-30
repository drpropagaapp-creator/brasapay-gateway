/**
 * Lê os textos e as imagens de uma página própria em HTML (upsell e downsell) e devolve o HTML com
 * as trocas feitas. Só os trechos alterados mudam: o resto do código do vendedor fica idêntico.
 *
 * Textos que a página monta por JavaScript podem ficar em um bloco de dados, que também vira campo:
 *   <script type="application/json" data-textos>{"Planos":[{"Nome":"Básico"}]}</script>
 *
 * Bloco excluído no editor recebe data-excluido e some da página (ver buildUpsellSrcdoc), mas continua
 * no código: o JavaScript da página que depende dele não quebra, e o vendedor pode trazê-lo de volta.
 */
const TOKEN = /<!--[\s\S]*?-->|<(script|style|svg|title|textarea|noscript|template)\b((?:"[^"]*"|'[^']*'|[^'">])*)>([\s\S]*?)<\/\1\s*>|<(\/?)([a-z][\w-]*)((?:"[^"]*"|'[^']*'|[^'">])*)>|<![^>]*>/gi;
const VOID = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);
const SECTION = new Set(['section', 'header', 'footer', 'nav', 'aside', 'article']);
const CARD = new Set(['li', 'figure', 'details']);
const ROOT = new Set(['html', 'head', 'body', 'main']);
const LABELS = {
    h1: 'Título', h2: 'Título', h3: 'Subtítulo', h4: 'Subtítulo', h5: 'Subtítulo', h6: 'Subtítulo',
    button: 'Botão', a: 'Link', summary: 'Pergunta', li: 'Item', p: 'Texto', div: 'Texto', td: 'Texto', th: 'Texto',
    label: 'Texto', figcaption: 'Legenda', blockquote: 'Citação', body: 'Texto',
};
const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0' };

const decode = (raw) => raw.replace(/&(?:#(\d+)|#x([\da-f]+)|(\w+));/gi, (all, dec, hex, name) => {
    if (name) return Object.hasOwn(ENTITIES, name) ? ENTITIES[name] : all;
    const code = dec ? Number(dec) : parseInt(hex, 16);

    return code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : all;
});
const encode = (value) => value.replace(/&(?!#?\w+;)/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\u00a0/g, '&nbsp;');
const encodeAttr = (value) => encode(value).replace(/"/g, '&quot;').replace(/'/g, '&#39;');

function jsonItems(data, path, items) {
    if (typeof data === 'string') {
        const [group, ...rest] = path;
        const label = rest.map((key) => (typeof key === 'number' ? key + 1 : key)).join(' · ') || group;
        const id = `d:${path.join('/')}`;
        // Só itens de lista podem sair: a página espera encontrar os outros textos.
        const element = typeof path.at(-1) === 'number' ? { id, data: true, removed: false } : null;
        items.push({ kind: 'data', path, value: data, group: `data:${group}`, groupTitle: String(group), label, block: id, target: element, parents: element ? [element] : [] });
    } else if (data && typeof data === 'object') {
        for (const key of Object.keys(data)) jsonItems(data[key], [...path, Array.isArray(data) ? Number(key) : key], items);
    }
}

export const isRemoved = (element, removals = {}) => removals[element.id] ?? element.removed;
export const isHidden = (parents, removals) => parents.some((element) => isRemoved(element, removals));

/** Itens editáveis e botões de compra e recusa, na ordem da página. */
export function readPage(html) {
    const items = [];
    const actions = [];
    const stack = [];
    let elements = 0;
    let loose = 0;
    let last = 0;
    let pictureSources = [];

    /** Seção, cartão (item de lista, foto com legenda, pergunta) e elementos em volta do ponto atual. */
    const context = (own) => {
        const section = stack.find((el) => SECTION.has(el.tag)) ?? stack.find((el) => !ROOT.has(el.tag)) ?? null;

        return {
            group: section ? `s${section.id}` : `b${loose}`,
            section,
            card: stack.findLast((el) => CARD.has(el.tag) && el !== own) ?? null,
            parents: [...stack],
        };
    };
    const element = (tag, attrs, index) => {
        elements += 1;
        const mark = /\sdata-excluido(?:="[^"]*")?(?=[\s/>]|$)/i.exec(attrs);
        const at = index + 1 + tag.length;

        return { id: elements, tag, at, removed: !!mark, mark: mark ? [at + mark.index, at + mark.index + mark[0].length] : null };
    };

    const addText = (start, end) => {
        const raw = html.slice(start, end);
        if (!/[\p{L}\p{N}]/u.test(decode(raw)) || stack.some((el) => el.generated || el.tag === 'head')) return;
        const from = start + raw.search(/\S/);
        const to = start + raw.trimEnd().length;
        const block = stack.findLast((el) => LABELS[el.tag]);
        items.push({
            kind: 'text', start: from, end: to, ...context(block), target: block && !ROOT.has(block.tag) ? block : null, block: block ? `e${block.id}` : `x${from}`,
            tag: block?.tag ?? '', label: LABELS[block?.tag] ?? 'Texto', value: decode(html.slice(from, to)).replace(/[^\S\u00a0]+/g, ' '),
        });
    };

    for (const match of html.matchAll(TOKEN)) {
        const [token, rawTag, rawAttrs, rawBody, closing, name, attrs] = match;
        addText(last, match.index);
        last = match.index + token.length;

        if (rawTag) {
            if (/^script$/i.test(rawTag) && /\bdata-textos\b/i.test(rawAttrs)) {
                const start = last - token.length + token.indexOf('>', rawTag.length + rawAttrs.length) + 1;
                try {
                    const found = [];
                    jsonItems(JSON.parse(rawBody), [], found);
                    items.push(...found.filter((item) => item.path.length > 0).map((item) => ({ ...item, start, end: start + rawBody.length })));
                } catch { /* bloco inválido: fica só no código */ }
            }
            continue;
        }
        if (!name) continue;

        const tag = name.toLowerCase();
        if (closing) {
            const at = stack.findLastIndex((el) => el.tag === tag);
            if (at !== -1) stack.length = at;
            if (tag === 'picture') pictureSources = [];
            if (stack.length === 0 || stack.at(-1).tag === 'body') loose += 1;
            continue;
        }
        if (tag === 'source' && stack.some((el) => el.tag === 'picture')) pictureSources.push([match.index, last]);
        if (tag === 'img') {
            const src = /(\ssrc\s*=\s*)(?:"([^"]*)"|'([^']*)')/i.exec(token);
            if (src) {
                const srcset = /\ssrcset\s*=\s*(?:"[^"]*"|'[^']*')/i.exec(token);
                const value = src[2] ?? src[3];
                const start = match.index + src.index + src[1].length + 1;
                const image = element('img', attrs, match.index);
                const around = context();
                items.push({
                    kind: 'image', start, end: start + value.length, tagStart: match.index, value: decode(value),
                    // Versões alternativas da imagem: saem quando a imagem é trocada, senão a antiga continuaria aparecendo.
                    drop: [...pictureSources, ...(srcset ? [[match.index + srcset.index, match.index + srcset.index + srcset[0].length]] : [])],
                    ...around, parents: [...around.parents, image], target: image, block: `i${match.index}`, tag: 'img',
                    label: decode(/\salt\s*=\s*"([^"]*)"/i.exec(token)?.[1] ?? '') || 'Imagem',
                });
            }
        }
        if (!VOID.has(tag) && !/\/\s*$/.test(attrs)) {
            // Preço e tempo vêm do gateway: não são texto do vendedor.
            stack.push({ ...element(tag, attrs, match.index), generated: /\bdata-upsell-(?:price|timer)\b/i.test(attrs) });
            const action = /\sdata-upsell(?:\s*=\s*["']?(\w*))?(?=["'\s/]|$)/i.exec(attrs);
            if (action) actions.push({ kind: /^(recusar|decline)$/i.test(action[1] ?? '') ? 'decline' : 'accept', parents: [...stack] });
        }
    }
    addText(last, html.length);

    return { items: items.map((item, index) => ({ ...item, id: `p${index}` })), actions };
}

export const parsePage = (html) => readPage(html).items;

/** Agrupa por seção da página e por bloco (um título com partes em itálico é um bloco só). */
export function groupItems(items) {
    const groups = [];
    for (const item of items) {
        let group = groups.find((g) => g.key === item.group);
        if (!group) groups.push((group = { key: item.group, title: item.groupTitle ?? '', target: item.section ?? null, blocks: [], parts: [] }));
        let block = group.blocks.find((b) => b.key === item.block);
        if (!block) {
            block = { key: item.block, label: item.label, tag: item.tag, target: item.target, parents: item.parents, items: [] };
            group.blocks.push(block);
            // Blocos do mesmo cartão ficam juntos, para poder excluir o cartão inteiro.
            const card = item.card ?? null;
            if (!card || group.parts.at(-1)?.card !== card) group.parts.push({ key: block.key, card, blocks: [] });
            group.parts.at(-1).blocks.push(block);
        }
        block.items.push(item);
    }
    for (const group of groups) {
        const heading = group.blocks.find((b) => /^h[1-6]$/.test(b.tag)) ?? group.blocks.find((b) => b.tag !== 'img');
        group.title ||= heading ? heading.items.map((i) => i.value).join(' ') : 'Imagens';
    }

    return groups;
}

/**
 * Monta o HTML com as trocas (`edits`: id → valor) e exclusões (`removals`: elemento → sim ou não). Com `marks`, cada item ganha uma marca invisível
 * para a prévia saber qual texto ou imagem corresponde a cada campo.
 */
export function renderPage(html, items, edits = {}, { marks = false, removals = {} } = {}) {
    const changes = [];
    const blocks = new Map();
    const targets = new Map(items.flatMap((item) => [item.target, item.card, item.section]).filter((el) => el && !el.data).map((el) => [el.id, el]));
    for (const el of targets.values()) {
        const removed = isRemoved(el, removals);
        if (marks) changes.push([el.at, el.at, ` data-pve="${el.id}"`]);
        if (removed && !el.removed) changes.push([el.at, el.at, ' data-excluido']);
        if (!removed && el.removed) changes.push([...el.mark, '']);
    }
    // De trás para frente, para tirar um item de lista não mudar a posição dos anteriores.
    for (const item of [...items].reverse()) {
        const edited = Object.hasOwn(edits, item.id) && edits[item.id] !== item.value;
        const value = String(edits[item.id] ?? '');
        if (item.kind === 'data') {
            const removed = item.target && isRemoved(item.target, removals);
            if (!edited && !removed) continue;
            const data = blocks.get(item.start) ?? { end: item.end, content: JSON.parse(html.slice(item.start, item.end)) };
            const target = item.path.slice(0, -1).reduce((node, key) => node[key], data.content);
            if (removed) target.splice(item.path.at(-1), 1);
            else target[item.path.at(-1)] = value;
            blocks.set(item.start, data);
        } else if (item.kind === 'image') {
            if (marks) changes.push([item.tagStart + 4, item.tagStart + 4, ` data-pv="${item.id}"`]);
            if (edited) changes.push([item.start, item.end, encodeAttr(value)], ...item.drop.map(([from, to]) => [from, to, '']));
        } else {
            if (marks) changes.push([item.start, item.start, `<!--pv:${item.id}-->`]);
            // Vazio na prévia vira um espaço, para o texto poder voltar sem recarregar.
            if (edited) changes.push([item.start, item.end, encode(value) || (marks ? ' ' : '')]);
        }
    }
    for (const [start, { end, content }] of blocks) changes.push([start, end, JSON.stringify(content, null, 1).replace(/</g, '\\u003c')]);

    let out = '';
    let at = 0;
    for (const [start, end, text] of changes.sort((a, b) => a[0] - b[0] || a[1] - b[1])) {
        out += html.slice(at, start) + text;
        at = end;
    }

    return out + html.slice(at);
}

/** Roda dentro da prévia: troca textos na hora, leva ao trecho do campo e avisa onde a pessoa clicou. */
function previewBridge() {
    const nodes = {};
    const comments = document.createTreeWalker(document.documentElement, NodeFilter.SHOW_COMMENT);
    while (comments.nextNode()) {
        const id = /^pv:(\w+)$/.exec(comments.currentNode.data);
        const text = comments.currentNode.nextSibling;
        if (id && text && text.nodeType === 3) nodes[id[1]] = text;
    }
    document.querySelectorAll('[data-pv]').forEach((img) => { nodes[img.getAttribute('data-pv')] = img; });
    const send = (type, data) => parent.postMessage({ type: `brasapay-previa-${type}`, ...data }, '*');
    const idOf = (node) => Object.keys(nodes).find((id) => nodes[id] === node);

    addEventListener('message', (e) => {
        if (e.source !== parent || !e.data) return;
        const { type, id, value, top } = e.data;
        if (type === 'brasapay-previa-excluir') {
            document.querySelectorAll(`[data-pve="${Number(id)}"]`).forEach((el) => el.toggleAttribute('data-excluido', !!value));
        }
        if (type === 'brasapay-previa-rolar') scrollTo({ top, behavior: 'instant' });
        const node = nodes[id];
        if (!node) return;
        const isText = node.nodeType === 3;
        if (type === 'brasapay-previa-trocar') {
            if (isText) {
                node.nodeValue = /^\s*/.exec(node.nodeValue)[0] + value + /\s*$/.exec(node.nodeValue)[0];
            } else {
                node.removeAttribute('srcset');
                if (node.parentNode.tagName === 'PICTURE') node.parentNode.querySelectorAll('source').forEach((s) => s.remove());
                node.src = value;
            }
        }
        if (type === 'brasapay-previa-mostrar') {
            const el = isText ? node.parentElement : node;
            for (let up = el; up; up = up.parentElement) if (up.tagName === 'DETAILS') up.open = true;
            // scrollIntoView rolaria também o painel e, no celular, tiraria o campo da tela.
            for (let up = el.parentElement; up && up !== document.body; up = up.parentElement) {
                if (up.scrollWidth > up.clientWidth && /auto|scroll/.test(getComputedStyle(up).overflowX)) {
                    up.scrollLeft += el.getBoundingClientRect().left - up.getBoundingClientRect().left;
                }
            }
            const box = el.getBoundingClientRect();
            scrollTo({ top: scrollY + box.top - Math.max(0, innerHeight - box.height) / 2, behavior: 'smooth' });
            el.animate([{ outline: '3px solid #E1FB4D', outlineOffset: '4px' }, { outline: '3px solid transparent', outlineOffset: '4px' }], { duration: 1600 });
        }
    });
    addEventListener('click', (e) => {
        const caret = document.caretRangeFromPoint ? document.caretRangeFromPoint(e.clientX, e.clientY) : null;
        const inside = caret && e.target.contains(caret.startContainer) ? idOf(caret.startContainer) : null;
        const id = inside || idOf(e.target) || Object.keys(nodes).find((key) => nodes[key].nodeType === 3 && nodes[key].parentElement === e.target);
        if (id) send('clique', { id });
    }, true);
    addEventListener('scroll', () => send('rolagem', { top: scrollY }), { passive: true });
    // O que o JavaScript da página reescreveu ao abrir não tem mais marca: não adianta oferecer campo.
    send('pronta', { ids: Object.keys(nodes) });
}

/** HTML da prévia, com as marcas e a ponte. O nonce entra depois, em buildUpsellSrcdoc. */
export function previewPage(html, items, edits, removals) {
    const page = renderPage(html, items, edits, { marks: true, removals });
    const script = `<script>(${previewBridge.toString()})();<\/script>`;
    const end = page.toLowerCase().lastIndexOf('</body>');

    return end === -1 ? page + script : page.slice(0, end) + script + page.slice(end);
}
