<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AuroraCanvas from '@/components/landing/AuroraCanvas.vue';
import CheckoutScene from '@/components/landing/CheckoutScene.vue';
import DashboardMock from '@/components/landing/DashboardMock.vue';
import EmberCanvas from '@/components/landing/EmberCanvas.vue';
import PhoneScene from '@/components/landing/PhoneScene.vue';
import { usePwaInstall } from '@/composables/usePwaInstall';

gsap.registerPlugin(ScrollTrigger);

/**
 * Landing pública do BrasaPay — visual novo (claro, teal + lime) com os movimentos
 * da versão cinematográfica: abertura com a logo, título palavra por palavra,
 * celular ao vivo, painel que assenta com o scroll, cenas pinadas do checkout e do
 * app, caminho desenhado pelo scroll, faixas gigantes e assinatura no rodapé.
 */

// ——— Dados que o dono ainda precisa informar (aparecem entre colchetes) ———
const SUPORTE = {
    canal: '[SEU CANAL DE SUPORTE]',
    email: '[SEU E-MAIL DE SUPORTE]',
    whatsapp: '[SEU WHATSAPP]',
    horario: '[HORÁRIO DE ATENDIMENTO]',
    cnpj: '[SEU CNPJ]',
    taxas: '[INSIRA AQUI AS SUAS TAXAS]',
    prazos: '[INSIRA OS PRAZOS DE RECEBIMENTO DE PIX, CARTÃO E BOLETO]',
};

const root = ref(null);
const introState = ref('idle');
let lenis = null;
let mm = null;
let heroPlayed = false;
let saleTimer = 0;

// ——— Conteúdo ———
const HERO_LINES = [
    [{ w: 'Venda,' }, { w: 'receba' }, { w: 'e' }, { w: 'cresça,' }],
    [{ w: 'tudo', g: true }, { w: 'em', g: true }, { w: 'um', g: true }, { w: 'só', g: true }, { w: 'lugar.', g: true }],
];
const REC_HEAD = 'Tudo o que você precisa para vender, em um só painel.';

const CHIPS = ['Checkout', 'Pix, cartão e boleto', 'Assinaturas', 'Saques', 'Análises', 'Integrações e API'];
const CHIP_CARD = [0, 0, 2, 1, 3, null];
const activeChip = ref(0);

const STEPS = [
    { n: 1, title: 'Crie sua conta grátis', text: 'Cadastro rápido, direto pelo site ou pelo celular.' },
    { n: 2, title: 'Cadastre seus produtos', text: 'Defina preço, formas de pagamento e personalize o checkout.' },
    { n: 3, title: 'Venda e receba', text: 'Compartilhe o link de pagamento e acompanhe cada venda no painel.' },
];
const JOURNEY = [
    { x: 200, y: 44 },
    { x: 600, y: 28 },
    { x: 1000, y: 12 },
];
const JOURNEY_PATH = 'M200 44 C 330 50, 470 22, 600 28 S 870 8, 1000 12';

const TOOLS = [
    { n: '01', title: 'Produtos', text: 'Cadastre produtos físicos e digitais, com preço, ofertas e estoque.' },
    { n: '02', title: 'Clientes', text: 'Histórico de compras de cada cliente em um só lugar.' },
    { n: '03', title: 'Financeiro', text: 'Saldo, vendas pendentes, reembolsos e saques organizados.' },
    { n: '04', title: 'Vender mais', text: 'Recursos para aumentar o ticket médio e recuperar carrinhos.' },
    { n: '05', title: 'Análises', text: 'Conversão, ticket médio e desempenho de vendas por período.' },
    { n: '06', title: 'Integrações e API', text: 'Conecte a BrasaPay às ferramentas que você já usa.' },
];

const BANDS = ['Pix', 'Cartão', 'Boleto', 'Assinaturas', 'Saques'];

const FAQ = [
    ['Preciso pagar para abrir a conta?', `Não. A conta é gratuita. Você só paga a taxa por venda aprovada: ${SUPORTE.taxas}.`],
    ['Quais formas de pagamento posso receber?', 'Pix, cartão de crédito e boleto, todos no mesmo checkout.'],
    ['Quando o dinheiro fica disponível?', `${SUPORTE.prazos}.`],
    ['Posso vender assinaturas?', 'Sim. Crie planos recorrentes e acompanhe as assinaturas ativas, em atraso e canceladas no painel.'],
    ['Meus dados e os dos meus clientes estão seguros?', 'Sim. Proteja sua conta com autenticação em dois fatores, além das proteções da plataforma.'],
];
const openFaq = ref(0);

const year = new Date().getFullYear();

// ——— Celular do hero: vendas chegando ao vivo ———
const brl = (v) => v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const POOL = [
    { tag: 'PX', name: 'Ana Souza', meta: 'Pix · agora', value: 197, tone: 'green' },
    { tag: 'CC', name: 'Carlos Lima', meta: 'Cartão · 3x', value: 497, tone: 'teal' },
    { tag: 'BL', name: 'Loja Online', meta: 'Boleto · pendente', value: 89.9, tone: 'gray', pending: true },
    { tag: 'PX', name: 'Bruno Rocha', meta: 'Pix · agora', value: 67, tone: 'green' },
    { tag: 'CC', name: 'Júlia Mendes', meta: 'Cartão · 12x', value: 1497, tone: 'teal' },
    { tag: 'PX', name: 'Paula Reis', meta: 'Pix · agora', value: 297, tone: 'green' },
];
let saleSeq = 3;
let poolIdx = 3;
const sales = ref(POOL.slice(0, 3).map((s, i) => ({ ...s, id: i })));
const total = ref(0);
const totalText = computed(() => brl(total.value));
const lastPix = ref(197);

function countTo(value, duration = 1.4) {
    const o = { v: total.value };
    gsap.to(o, { v: value, duration, ease: 'power2.out', onUpdate: () => (total.value = o.v) });
}
function pushSale() {
    const s = POOL[poolIdx % POOL.length];
    poolIdx += 1;
    sales.value = [{ ...s, id: saleSeq++ }, ...sales.value].slice(0, 3);
    if (!s.pending) countTo(total.value + s.value, 0.9);
    if (s.tag === 'PX') lastPix.value = s.value;
}

// ——— Instalar o app (PWA) ———
const { canTriggerNativeInstallPrompt, triggerInstall } = usePwaInstall('landing');
const installHint = ref(false);
async function installApp() {
    if (canTriggerNativeInstallPrompt.value) {
        await triggerInstall();
        return;
    }
    installHint.value = true;
}

// ——— Abertura + entrada do hero ———
function heroEntrance(instant) {
    if (heroPlayed) return;
    heroPlayed = true;
    const q = gsap.utils.selector(root.value);
    if (instant) {
        gsap.set(q('.hero-word i, .hero-fade, .hero-visual, .hero-float, .hero-tilt, .lp-nav'), { clearProps: 'all' });
        total.value = 2480.5;
        return;
    }
    gsap.timeline({ defaults: { ease: 'power4.out' } })
        .to(q('.lp-nav'), { yPercent: 0, opacity: 1, duration: 0.7 }, 0)
        .to(q('.hero-word i'), { yPercent: 0, duration: 1.05, stagger: 0.055 }, 0.05)
        .to(q('.hero-fade'), { y: 0, opacity: 1, duration: 0.9, stagger: 0.08 }, 0.45)
        .to(q('.hero-visual'), { y: 0, opacity: 1, duration: 1.4, ease: 'expo.out' }, 0.7)
        .to(q('.hero-tilt'), { y: 0, opacity: 1, rotate: (i, el) => Number(el.dataset.rot), duration: 1.1, stagger: 0.1, ease: 'back.out(1.4)' }, 1.0)
        .to(q('.hero-float'), { y: 0, opacity: 1, scale: 1, duration: 0.9, stagger: 0.15, ease: 'back.out(1.6)' }, 1.3)
        .add(() => countTo(2480.5, 1.6), 1.1);
}

function runIntro() {
    introState.value = 'play';
    setTimeout(() => heroEntrance(false), 2000);
    setTimeout(() => (introState.value = 'skip'), 2850);
}

// ——— Microinterações ———
function magnetic(e) {
    if (e.pointerType !== 'mouse') return;
    const el = e.currentTarget;
    const r = el.getBoundingClientRect();
    el.style.setProperty('--tx', `${((e.clientX - r.left - r.width / 2) * 0.3).toFixed(1)}px`);
    el.style.setProperty('--ty', `${((e.clientY - r.top - r.height / 2) * 0.3).toFixed(1)}px`);
}
function magneticOut(e) {
    e.currentTarget.style.setProperty('--tx', '0px');
    e.currentTarget.style.setProperty('--ty', '0px');
}
function spot(e) {
    if (e.pointerType !== 'mouse') return;
    const el = e.currentTarget;
    const r = el.getBoundingClientRect();
    const px = (e.clientX - r.left) / r.width;
    const py = (e.clientY - r.top) / r.height;
    el.style.setProperty('--mx', `${(px * 100).toFixed(1)}%`);
    el.style.setProperty('--my', `${(py * 100).toFixed(1)}%`);
    el.style.setProperty('--rx', `${((0.5 - py) * 5).toFixed(2)}deg`);
    el.style.setProperty('--ry', `${((px - 0.5) * 6).toFixed(2)}deg`);
}
function spotOut(e) {
    e.currentTarget.style.setProperty('--rx', '0deg');
    e.currentTarget.style.setProperty('--ry', '0deg');
}
function heroGlow(e) {
    const el = e.currentTarget;
    const r = el.getBoundingClientRect();
    el.style.setProperty('--gx', `${e.clientX - r.left}px`);
    el.style.setProperty('--gy', `${e.clientY - r.top}px`);
}

onMounted(() => {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
        introState.value = 'skip';
        heroEntrance(true);
        return;
    }
    runIntro();
    saleTimer = setInterval(() => document.visibilityState === 'visible' && heroPlayed && pushSale(), 3400);

    mm = gsap.matchMedia();
    mm.add('all', () => {
        const q = gsap.utils.selector(root.value);

        // Rolagem suave.
        lenis = new Lenis({ duration: 1.15, smoothWheel: true });
        lenis.on('scroll', ScrollTrigger.update);
        const raf = (time) => lenis.raf(time * 1000);
        gsap.ticker.add(raf);
        gsap.ticker.lagSmoothing(0);

        q('a[href^="#"]').forEach((a) => {
            a.addEventListener('click', (ev) => {
                const id = a.getAttribute('href');
                if (id.length > 1 && document.querySelector(id)) {
                    ev.preventDefault();
                    lenis.scrollTo(id, { offset: -90 });
                }
            });
        });

        // Estados iniciais da entrada.
        if (!heroPlayed) {
            gsap.set(q('.hero-word i'), { yPercent: 115 });
            gsap.set(q('.hero-fade'), { y: 26, opacity: 0 });
            gsap.set(q('.hero-visual'), { y: 160, opacity: 0 });
            gsap.set(q('.hero-tilt'), { y: 80, opacity: 0, rotate: 0 });
            gsap.set(q('.hero-float'), { y: 30, opacity: 0, scale: 0.9 });
            gsap.set(q('.lp-nav'), { yPercent: -140, opacity: 0 });
        }

        // Progresso da leitura.
        gsap.to(q('.lp-progress'), { scaleX: 1, ease: 'none', scrollTrigger: { start: 0, end: 'max', scrub: 0.4 } });

        // Nav: ganha fundo ao descer, esconde ao descer e volta ao subir.
        let lastY = 0;
        ScrollTrigger.create({
            start: 40,
            end: 'max',
            onToggle: (self) => q('.lp-nav')[0]?.classList.toggle('is-solid', self.isActive),
            onUpdate(self) {
                if (!heroPlayed) return;
                const y = self.scroll();
                gsap.to(q('.lp-nav'), { yPercent: y > lastY + 4 && y > 400 ? -140 : 0, duration: 0.35, ease: 'power2.out', overwrite: 'auto' });
                lastY = y;
            },
        });

        // Hero: o texto recua; o celular sobe e os cartões abrem em leque.
        const heroST = { trigger: q('.hero')[0], start: 'top top', end: 'bottom top', scrub: true };
        gsap.to(q('.hero-copy'), { yPercent: -14, opacity: 0.15, ease: 'none', scrollTrigger: { ...heroST, end: '55% top' } });
        gsap.to(q('.hero-phone'), { y: -70, ease: 'none', scrollTrigger: heroST });
        gsap.to(q('.hero-tilt-a'), { x: -60, y: -30, rotate: -20, ease: 'none', scrollTrigger: heroST });
        gsap.to(q('.hero-tilt-b'), { x: 60, y: -50, rotate: 16, ease: 'none', scrollTrigger: heroST });
        q('.hero-float').forEach((el, i) => {
            gsap.to(el, { yPercent: i % 2 ? -90 : -140, ease: 'none', scrollTrigger: heroST });
        });

        // Texto que acende palavra por palavra.
        q('.scrub').forEach((el) => {
            const words = el.querySelectorAll('.scrub-w');
            gsap.set(words, { opacity: 0.14 });
            gsap.to(words, {
                opacity: 1,
                stagger: 0.08,
                ease: 'none',
                scrollTrigger: { trigger: el, start: 'top 85%', end: 'bottom 55%', scrub: true },
            });
        });

        // Revelações genéricas.
        ScrollTrigger.batch(q('.lp-reveal'), {
            start: 'top 88%',
            once: true,
            onEnter: (els) =>
                gsap.fromTo(
                    els,
                    { y: 36, opacity: 0, filter: 'blur(8px)' },
                    { y: 0, opacity: 1, filter: 'blur(0px)', duration: 0.95, stagger: 0.1, ease: 'power3.out' }
                ),
        });

        // Chips entram em cascata.
        gsap.fromTo(
            q('.chip'),
            { y: 18, opacity: 0, scale: 0.9 },
            { y: 0, opacity: 1, scale: 1, duration: 0.6, stagger: 0.06, ease: 'back.out(1.8)', scrollTrigger: { trigger: q('.chips')[0], start: 'top 88%', once: true } }
        );

        // Painel ao vivo: chega inclinado e assenta com o scroll.
        gsap.fromTo(
            q('.live-dash'),
            { rotateX: 24, scale: 0.9, transformPerspective: 1600, transformOrigin: '50% 0%' },
            { rotateX: 0, scale: 1, ease: 'none', scrollTrigger: { trigger: q('.live-stage')[0], start: 'top 95%', end: 'top 25%', scrub: 0.8 } }
        );
        q('.live-float').forEach((el, i) => {
            gsap.to(el, {
                yPercent: i % 2 ? -40 : -70,
                ease: 'none',
                scrollTrigger: { trigger: q('.live-stage')[0], start: 'top 85%', end: 'bottom top', scrub: true },
            });
        });

        // Como funciona: o caminho se desenha e os passos acendem.
        const nodes = q('.jr-node');
        const steps = q('.step');
        gsap.fromTo(
            q('.jr-path'),
            { strokeDashoffset: 1 },
            {
                strokeDashoffset: 0,
                ease: 'none',
                scrollTrigger: {
                    trigger: q('.steps')[0],
                    start: 'top 80%',
                    end: 'center 45%',
                    scrub: 0.6,
                    onUpdate(self) {
                        [0.02, 0.5, 0.96].forEach((m, i) => {
                            const on = self.progress >= m;
                            nodes[i]?.classList.toggle('is-on', on);
                            steps[i]?.classList.toggle('is-on', on);
                        });
                    },
                },
            }
        );

        // Faixas gigantes deslizando em sentidos opostos.
        gsap.fromTo(q('.band-a'), { xPercent: 0 }, { xPercent: -28, ease: 'none', scrollTrigger: { trigger: q('.bands')[0], start: 'top bottom', end: 'bottom top', scrub: true } });
        gsap.fromTo(q('.band-b'), { xPercent: -28 }, { xPercent: 0, ease: 'none', scrollTrigger: { trigger: q('.bands')[0], start: 'top bottom', end: 'bottom top', scrub: true } });

        // CTA final: linhas em cascata + brilho que respira.
        gsap.fromTo(
            q('.cta-line'),
            { y: 40, opacity: 0 },
            { y: 0, opacity: 1, duration: 1, stagger: 0.14, ease: 'power3.out', scrollTrigger: { trigger: q('.cta')[0], start: 'top 78%', once: true } }
        );
        gsap.to(q('.cta-glow'), { scale: 1.18, opacity: 0.95, duration: 2.8, yoyo: true, repeat: -1, ease: 'sine.inOut' });

        // Assinatura gigante do rodapé deslizando.
        gsap.fromTo(
            q('.lp-drift span'),
            { xPercent: 5 },
            { xPercent: -5, ease: 'none', scrollTrigger: { trigger: q('.lp-footer')[0], start: 'top bottom', end: 'bottom bottom', scrub: true } }
        );

        requestAnimationFrame(() => {
            ScrollTrigger.sort();
            ScrollTrigger.refresh();
        });

        return () => {
            gsap.ticker.remove(raf);
            lenis?.destroy();
            lenis = null;
        };
    });
});

onBeforeUnmount(() => {
    clearInterval(saleTimer);
    mm?.revert();
    ScrollTrigger.getAll().forEach((t) => t.kill());
    lenis?.destroy();
});
</script>

<template>
    <Head title="BrasaPay — Venda, receba e cresça, tudo em um só lugar">
        <meta
            name="description"
            content="Gateway de pagamentos para quem vende online. Receba por Pix, cartão e boleto, venda com checkout próprio e acompanhe cada centavo em um painel simples."
        />
        <meta property="og:title" content="BrasaPay — Venda, receba e cresça, tudo em um só lugar" />
        <meta property="og:description" content="Pix, cartão e boleto em um só lugar. Rápido, fácil e seguro." />
    </Head>

    <div ref="root" class="lp" :data-intro="introState">
        <!-- Abertura -->
        <div v-if="introState === 'play'" class="intro" aria-hidden="true">
            <span class="intro-glow"></span>
            <div class="intro-lockup">
                <img src="/images/brasapay/logo-branca.png" alt="" class="intro-logo" />
                <span class="intro-shine"></span>
            </div>
            <span class="intro-tag">Venda, receba e cresça.</span>
        </div>

        <span class="lp-progress" aria-hidden="true"></span>

        <!-- Navegação -->
        <header class="lp-nav">
            <div class="lp-nav-in">
                <a href="#topo" class="lp-nav-logo" aria-label="BrasaPay — início"><img src="/images/brasapay/logo-preta.png" alt="BrasaPay" /></a>
                <div class="lp-seg" role="group" aria-label="Público">
                    <a href="#recursos" class="is-on">Para quem vende</a>
                    <a href="#ferramentas">Para empresas</a>
                </div>
                <nav class="lp-nav-links" aria-label="Seções">
                    <a href="#recursos">Recursos</a>
                    <a href="#como-funciona">Como funciona</a>
                    <a href="#ferramentas">Ferramentas</a>
                    <a href="#duvidas">Dúvidas</a>
                </nav>
                <div class="lp-nav-cta">
                    <Link href="/login" class="lp-btn lp-btn-text">Entrar</Link>
                    <Link href="/cadastro" class="lp-btn lp-btn-primary lp-btn-sm">Abrir conta</Link>
                </div>
            </div>
        </header>

        <main>
            <!-- 1. HERO -->
            <section id="topo" class="hero">
                <div class="hero-card" @pointermove="heroGlow">
                    <i class="hero-cursor" aria-hidden="true"></i>
                    <div class="lp-wrap hero-copy">
                        <h1 class="hero-h1" aria-label="Venda, receba e cresça, tudo em um só lugar.">
                            <span v-for="(line, li) in HERO_LINES" :key="li" class="hero-line" aria-hidden="true">
                                <span v-for="(word, wi) in line" :key="wi" class="hero-word"><i :class="{ 'lp-grad': word.g }">{{ word.w }}</i></span>
                            </span>
                        </h1>
                        <p class="hero-sub hero-fade">
                            Receba por Pix, cartão e boleto, venda com checkout próprio e acompanhe cada centavo
                            em um painel simples. Rápido, fácil e seguro.
                        </p>
                        <div class="hero-ctas hero-fade">
                            <Link href="/cadastro" class="lp-btn lp-btn-primary lp-btn-xl" @pointermove="magnetic" @pointerleave="magneticOut">
                                Criar conta grátis <span aria-hidden="true" class="lp-arrow">→</span>
                            </Link>
                            <a href="#como-funciona" class="lp-btn lp-btn-ghost lp-btn-xl">Ver como funciona</a>
                        </div>
                    </div>

                    <div class="hero-stage" aria-hidden="true">
                        <div class="hero-halo"></div>
                        <div class="hero-ring"></div>

                        <div class="hero-tilt hero-tilt-a" data-rot="-12">
                            <div class="card-row"><b>BrasaPay</b><span class="card-chip"></span></div>
                            <div class="card-num">•••• •••• •••• 2048</div>
                            <div class="card-foot"><span>VALIDADE 08/30</span><span>DÉBITO E CRÉDITO</span></div>
                        </div>
                        <div class="hero-tilt hero-tilt-b" data-rot="8">
                            <img src="/images/brasapay/icone.png" alt="" />
                            <div class="tilt-lines"><i></i><i></i><i></i></div>
                        </div>

                        <div class="hero-visual">
                            <div class="hero-phone">
                                <div class="phone-screen">
                                    <span class="phone-notch"></span>
                                    <div class="phone-top">
                                        <img src="/images/brasapay/logo-preta.png" alt="" />
                                        <span class="phone-avatar">VC</span>
                                    </div>
                                    <div class="phone-balance">
                                        <span class="pb-label">Vendas de hoje</span>
                                        <strong><sup>R$</sup>{{ totalText }}</strong>
                                        <div class="pb-actions"><span class="is-lime">Sacar</span><span>Cobrar</span></div>
                                    </div>
                                    <p class="phone-title">Últimas vendas</p>
                                    <TransitionGroup name="sale" tag="div" class="phone-sales">
                                        <div v-for="s in sales" :key="s.id" class="sale">
                                            <span class="sale-tag" :class="`is-${s.tone}`">{{ s.tag }}</span>
                                            <span class="sale-main"><b>{{ s.name }}</b><em>{{ s.meta }}</em></span>
                                            <span class="sale-val" :class="{ 'is-pending': s.pending }">{{ s.pending ? '' : '+' }}R$ {{ brl(s.value) }}</span>
                                        </div>
                                    </TransitionGroup>
                                </div>
                            </div>
                        </div>

                        <div class="hero-float hero-float-a">
                            <span class="float-ic is-green">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                            </span>
                            <span class="float-txt"><b>Pix recebido</b><em>+R$ {{ brl(lastPix) }}</em></span>
                        </div>
                        <div class="hero-float hero-float-b is-dark">
                            <span class="float-ic is-lime">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7" /></svg>
                            </span>
                            <span class="float-txt"><b>Saque enviado</b><em>Para sua conta</em></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. RECURSOS -->
            <section id="recursos" class="lp-sec">
                <div class="lp-wrap">
                    <p class="lp-eyebrow lp-reveal">RECURSOS</p>
                    <h2 class="lp-h2 scrub" :aria-label="REC_HEAD">
                        <span v-for="(w, i) in REC_HEAD.split(' ')" :key="i" class="scrub-w" :class="{ 'lp-grad': i >= 7 }" aria-hidden="true">{{ w }}&nbsp;</span>
                    </h2>
                    <div class="chips" role="tablist" aria-label="Recursos">
                        <button
                            v-for="(c, i) in CHIPS"
                            :key="c"
                            type="button"
                            role="tab"
                            class="chip"
                            :class="{ 'is-on': activeChip === i }"
                            :aria-selected="activeChip === i"
                            @click="activeChip = i"
                        >
                            {{ c }}
                        </button>
                    </div>

                    <div class="rec-grid">
                        <!-- Checkout -->
                        <article class="rec-card lp-reveal" :class="{ 'is-focus': CHIP_CARD[activeChip] === 0 }" @pointermove="spot" @pointerleave="spotOut">
                            <span class="rec-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3" /><path d="M3 10h18M7 15h3" /></svg></span>
                            <h3 class="lp-h3">Checkout que converte</h3>
                            <p class="rec-text">Página de pagamento rápida, com a sua marca, pronta para Pix, cartão e boleto. Menos cliques, mais vendas aprovadas.</p>
                            <div class="mini mini-ck" aria-hidden="true">
                                <div class="mini-row"><span>Curso Completo</span><b>R$ 297,00</b></div>
                                <div class="mini-tabs"><span>Pix</span><span>Cartão</span><span>Boleto</span><i class="mini-tab-ind"></i></div>
                                <div class="mini-pay"><span class="mp-a">Pagar R$ 297,00</span><span class="mp-b">✓ Aprovado</span></div>
                            </div>
                        </article>

                        <!-- Carteira -->
                        <article class="rec-card lp-reveal" :class="{ 'is-focus': CHIP_CARD[activeChip] === 1 }" @pointermove="spot" @pointerleave="spotOut">
                            <span class="rec-ic is-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7a2 2 0 0 1 2-2h12v4" /><rect x="3" y="7" width="18" height="13" rx="3" /><circle cx="16.5" cy="13.5" r="1.4" /></svg></span>
                            <h3 class="lp-h3">Carteira e saques</h3>
                            <p class="rec-text">Veja o saldo disponível, as vendas pendentes e os reembolsos em tempo real. Saque para a sua conta quando quiser.</p>
                            <div class="mini mini-wallet" aria-hidden="true">
                                <div class="mw-back"></div>
                                <div class="mw-front">
                                    <span>Saldo disponível</span>
                                    <strong>R$ 2.480,50</strong>
                                    <em>Sacar agora <i>→</i></em>
                                </div>
                            </div>
                        </article>

                        <!-- Assinaturas -->
                        <article class="rec-card lp-reveal" :class="{ 'is-focus': CHIP_CARD[activeChip] === 2 }" @pointermove="spot" @pointerleave="spotOut">
                            <span class="rec-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8" /><path d="M21 3v5h-5" /></svg></span>
                            <h3 class="lp-h3">Assinaturas recorrentes</h3>
                            <p class="rec-text">Cobre mensalidades no automático e acompanhe quem está ativo, quem atrasou e quem cancelou.</p>
                            <div class="mini mini-subs" aria-hidden="true">
                                <div class="ms-row" style="--d: 0s"><span>Plano Mensal</span><b class="pill is-ok">Ativa</b></div>
                                <div class="ms-row" style="--d: 0.15s"><span>Plano Anual</span><b class="pill is-ok">Ativa</b></div>
                                <div class="ms-row" style="--d: 0.3s"><span>Plano Mensal</span><b class="pill is-late">Em atraso</b></div>
                            </div>
                        </article>

                        <!-- Análises -->
                        <article class="rec-card is-dark lp-reveal" :class="{ 'is-focus': CHIP_CARD[activeChip] === 3 }" @pointermove="spot" @pointerleave="spotOut">
                            <span class="rec-glow" aria-hidden="true"></span>
                            <span class="rec-ic is-ghost"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V5M4 19h16M8 15l4-4 3 3 5-6" /></svg></span>
                            <h3 class="lp-h3">Análises em tempo real</h3>
                            <p class="rec-text">Conversão, ticket médio, abandono de carrinho e desempenho por hora. Decida com números, não com achismo.</p>
                            <div class="mini-bars" aria-hidden="true">
                                <i v-for="(h, n) in [40, 62, 48, 100, 70, 84]" :key="n" :class="{ 'is-lime': n === 3 }" :style="{ '--h': `${h}%`, '--d': `${n * 0.08}s` }"></i>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- 3. PAINEL AO VIVO -->
            <section class="lp-dark live">
                <AuroraCanvas />
                <div class="lp-wrap live-in">
                    <p class="lp-eyebrow lp-reveal">PAINEL AO VIVO</p>
                    <h2 class="lp-h2 lp-reveal">Cada venda aparece na hora,<br /><span class="lp-grad">do checkout ao saque.</span></h2>
                    <div class="live-stage">
                        <div class="live-dash-glow" aria-hidden="true"></div>
                        <div class="live-dash"><DashboardMock /></div>
                        <div class="live-float live-float-a" aria-hidden="true">
                            <img src="/images/brasapay/simbolo.png" alt="" />
                            <span><strong>Venda aprovada</strong><em>R$ 497,00 · Pix</em></span>
                        </div>
                        <div class="live-float live-float-b" aria-hidden="true">
                            <span class="float-ic is-lime">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7" /></svg>
                            </span>
                            <span><strong>Saque enviado</strong><em>R$ 2.300,00 · agora</em></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 4. COMO FUNCIONA -->
            <section id="como-funciona" class="lp-sec how">
                <div class="lp-wrap">
                    <p class="lp-eyebrow lp-reveal">COMO FUNCIONA</p>
                    <h2 class="lp-h2 lp-reveal">Comece a vender em <span class="lp-grad">poucos passos.</span></h2>

                    <div class="steps">
                        <svg viewBox="0 0 1200 60" class="jr-svg" preserveAspectRatio="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="jr-g" x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0%" stop-color="#0a7179" />
                                    <stop offset="100%" stop-color="#8cd44e" />
                                </linearGradient>
                            </defs>
                            <path :d="JOURNEY_PATH" class="jr-track" />
                            <path :d="JOURNEY_PATH" pathLength="1" class="jr-path" stroke="url(#jr-g)" />
                            <g v-for="(n, i) in JOURNEY" :key="i" class="jr-node">
                                <circle :cx="n.x" :cy="n.y" r="12" class="jr-halo" />
                                <circle :cx="n.x" :cy="n.y" r="5" class="jr-dot" />
                            </g>
                        </svg>

                        <article v-for="s in STEPS" :key="s.n" class="step lp-reveal" @pointermove="spot" @pointerleave="spotOut">
                            <span class="step-n">{{ s.n }}</span>
                            <h3 class="lp-h3">{{ s.title }}</h3>
                            <p class="rec-text">{{ s.text }}</p>

                            <div v-if="s.n === 1" class="mini mini-form" aria-hidden="true">
                                <span class="mf-label">Nome completo</span>
                                <span class="mf-input"><span class="type" style="--chars: 12">Marina Silva</span></span>
                                <span class="mf-label">E-mail</span>
                                <span class="mf-input"><span class="type type-2" style="--chars: 16">marina@email.com</span></span>
                            </div>
                            <div v-else-if="s.n === 2" class="mini mini-prod" aria-hidden="true">
                                <div class="mp-row" style="--d: 0.1s"><span>Mentoria Premium</span><b>R$ 997</b></div>
                                <div class="mp-row" style="--d: 0.3s"><span>E-book Guia</span><b>R$ 47</b></div>
                                <div class="mp-new">+ Novo produto</div>
                            </div>
                            <div v-else class="mini mini-sale" aria-hidden="true">
                                <span class="ms-ping"></span>
                                <span>Nova venda aprovada</span>
                                <strong>R$ 997,00</strong>
                                <b class="pill is-lime">Aprovado</b>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- 5. CHECKOUT (cena pinada) -->
            <div class="lp-dark lp-dark--scene">
                <CheckoutScene />
            </div>

            <!-- 6. APP (cena pinada) -->
            <div class="lp-dark lp-dark--scene lp-dark--app">
                <PhoneScene>
                    <template #cta>
                        <button type="button" class="lp-btn lp-btn-white" @click="installApp" @pointermove="magnetic" @pointerleave="magneticOut">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14" /></svg>
                            Instalar o app
                        </button>
                        <p v-if="installHint" class="install-hint">
                            No celular, abra o menu do navegador e toque em “Adicionar à tela inicial”.
                        </p>
                    </template>
                </PhoneScene>
            </div>

            <!-- 7. FERRAMENTAS -->
            <section id="ferramentas" class="lp-sec">
                <div class="lp-wrap">
                    <p class="lp-eyebrow lp-reveal">FERRAMENTAS</p>
                    <h2 class="lp-h2 lp-reveal">Ferramentas para o seu negócio,<br /><span class="lp-grad">em uma só plataforma.</span></h2>
                    <div class="tools">
                        <article v-for="t in TOOLS" :key="t.n" class="tool lp-reveal" @pointermove="spot" @pointerleave="spotOut">
                            <span class="tool-n">{{ t.n }}</span>
                            <span><b>{{ t.title }}</b><em>{{ t.text }}</em></span>
                        </article>
                    </div>
                </div>
            </section>

            <!-- 8. FAIXAS -->
            <section class="bands" aria-hidden="true">
                <div class="band band-a">
                    <span v-for="n in 3" :key="`a${n}`" class="band-group">
                        <template v-for="(f, i) in BANDS" :key="`a${n}${i}`"><b :class="{ 'is-outline': i % 2 }">{{ f }}</b><img src="/images/brasapay/simbolo.png" alt="" /></template>
                    </span>
                </div>
                <div class="band band-b">
                    <span v-for="n in 3" :key="`b${n}`" class="band-group">
                        <template v-for="(f, i) in BANDS" :key="`b${n}${i}`"><b :class="{ 'is-outline': !(i % 2) }">{{ f }}</b><img src="/images/brasapay/simbolo.png" alt="" /></template>
                    </span>
                </div>
            </section>

            <!-- 9. DÚVIDAS -->
            <section id="duvidas" class="lp-sec faq-sec">
                <div class="lp-wrap faq-grid">
                    <div class="faq-head">
                        <p class="lp-eyebrow lp-reveal">SUPORTE</p>
                        <h2 class="lp-h2 lp-reveal">Dúvidas</h2>
                        <p class="rec-text lp-reveal">Não achou o que procura? Fale com o nosso time pelo {{ SUPORTE.canal }}.</p>
                    </div>
                    <div class="faq-list">
                        <div v-for="(f, i) in FAQ" :key="f[0]" class="faq lp-reveal" :class="{ 'is-open': openFaq === i }">
                            <button type="button" class="faq-q" :aria-expanded="openFaq === i" @click="openFaq = openFaq === i ? -1 : i">
                                <span>{{ f[0] }}</span>
                                <span class="faq-ic" aria-hidden="true"><i></i><i></i></span>
                            </button>
                            <div class="faq-a"><div><p>{{ f[1] }}</p></div></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 10. CTA -->
            <section class="lp-wrap cta-wrap">
                <div class="cta">
                    <span class="cta-glow" aria-hidden="true"></span>
                    <img src="/images/brasapay/icone.png" alt="" class="cta-icon cta-line" />
                    <h2 class="cta-h cta-line">Pronto para vender mais?</h2>
                    <p class="rec-text cta-line">Abra sua conta em poucos minutos e comece a receber hoje.</p>
                    <div class="hero-ctas cta-line">
                        <Link href="/cadastro" class="lp-btn lp-btn-primary lp-btn-xl" @pointermove="magnetic" @pointerleave="magneticOut">
                            Criar conta grátis <span aria-hidden="true" class="lp-arrow">→</span>
                        </Link>
                        <Link href="/login" class="lp-btn lp-btn-ghost lp-btn-xl">Já tenho conta</Link>
                    </div>
                </div>
            </section>
        </main>

        <footer class="lp-footer">
            <EmberCanvas :density="30" />
            <div class="lp-wrap foot-grid">
                <div class="foot-brand">
                    <img src="/images/brasapay/logo-branca.png" alt="BrasaPay" />
                    <p>Gateway de pagamentos para quem vende online. Pix, cartão e boleto em um só lugar.</p>
                </div>
                <div class="foot-col">
                    <span>PRODUTO</span>
                    <a href="#recursos">Recursos</a>
                    <a href="#como-funciona">Como funciona</a>
                    <a href="#ferramentas">Ferramentas</a>
                </div>
                <div class="foot-col">
                    <span>CONTA</span>
                    <Link href="/login">Entrar</Link>
                    <Link href="/cadastro">Criar conta</Link>
                    <a href="#duvidas">Dúvidas</a>
                </div>
                <div class="foot-col">
                    <span>ATENDIMENTO</span>
                    <em>{{ SUPORTE.email }}</em>
                    <em>{{ SUPORTE.whatsapp }}</em>
                    <em>{{ SUPORTE.horario }}</em>
                </div>
            </div>
            <div class="lp-wrap foot-legal">
                <span>© {{ year }} BrasaPay · CNPJ {{ SUPORTE.cnpj }}</span>
                <span>
                    <Link href="/termos-de-uso">Termos de uso</Link> ·
                    <Link href="/politica-privacidade">Política de privacidade</Link>
                </span>
            </div>
            <div class="lp-drift" aria-hidden="true"><span>BrasaPay</span></div>
        </footer>
    </div>
</template>

<style scoped>
/* ——— Tokens ——— */
.lp {
    --bg: #f4f8f8;
    --ink: #0b2a33;
    --txt: #0b2a33;
    --mut: #4a6670;
    --line: #e3ecec;
    --line-2: #d5e2e3;
    --teal: #0a7179;
    --teal-h: #06545a;
    --lime: #8cd44e;
    --g1: #8cd44e;
    --g2: #0a7179;
    --g3: #0d8d95;
    --grad: linear-gradient(95deg, #0a7179 0%, #138371 55%, #4f9f3a 100%);
    --ease-cinema: cubic-bezier(0.16, 1, 0.3, 1);

    background: var(--bg);
    color: var(--txt);
    font-family: 'Lexend', ui-sans-serif, system-ui, sans-serif;
    font-weight: 300;
    min-height: 100vh;
    overflow-x: clip;
}
.lp-dark {
    --txt: #ffffff;
    --mut: #a9c3c8;
    --line: rgba(255, 255, 255, 0.12);
    --grad: linear-gradient(95deg, #8cd44e 0%, #6fd3a6 55%, #4fc3c9 100%);
    position: relative;
    margin: 0 16px;
    border-radius: 36px;
    overflow: hidden;
    isolation: isolate;
    color: var(--txt);
    background:
        radial-gradient(70% 60% at 85% 100%, rgba(13, 141, 149, 0.45), transparent 70%),
        radial-gradient(50% 40% at 10% 0%, rgba(140, 212, 78, 0.12), transparent 70%),
        #0b2a33;
}
.lp-dark--scene {
    overflow: visible;
    margin-top: 16px;
}
.lp-dark--app {
    background:
        radial-gradient(60% 55% at 75% 50%, rgba(13, 141, 149, 0.5), transparent 70%),
        #0b2a33;
}

/* ——— Utilitários compartilhados com as cenas ——— */
:deep(.lp-wrap) {
    width: min(1200px, 100% - 3rem);
    margin-inline: auto;
}
:deep(.lp-grad) {
    background: var(--grad);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}
:deep(.lp-h2) {
    font-size: clamp(1.9rem, 4.2vw, 3.1rem);
    font-weight: 600;
    line-height: 1.08;
    letter-spacing: -0.04em;
    margin: 0 0 1.2rem;
    color: var(--txt);
}
:deep(.lp-h3) {
    font-size: 1.2rem;
    font-weight: 500;
    letter-spacing: -0.02em;
    margin: 0 0 0.5rem;
}
:deep(.lp-eyebrow) {
    font-size: 0.75rem;
    font-weight: 500;
    letter-spacing: 0.22em;
    color: var(--teal);
    margin: 0 0 1rem;
}
.lp-dark :deep(.lp-eyebrow) {
    color: var(--lime);
}
:deep(.lp-sub-sm) {
    font-size: 1rem;
    line-height: 1.75;
    color: var(--mut);
    max-width: 32rem;
    margin: 0 0 1rem;
}
:deep(.lp-strong) {
    font-size: 1.04rem;
    font-weight: 500;
    line-height: 1.55;
    color: var(--txt);
    max-width: 30rem;
    margin: 0.4rem 0 1.6rem;
}
:deep(.sr-only) {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
:deep(.lp-btn) {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    justify-content: center;
    border-radius: 999px;
    padding: 0.8rem 1.4rem;
    font-family: inherit;
    font-size: 0.95rem;
    font-weight: 500;
    text-decoration: none;
    border: 1px solid transparent;
    cursor: pointer;
    overflow: hidden;
    isolation: isolate;
    transition:
        box-shadow 0.3s var(--ease-cinema),
        border-color 0.2s ease,
        background-color 0.2s ease,
        transform 0.35s var(--ease-cinema);
    transform: translate(var(--tx, 0), var(--ty, 0));
}
:deep(.lp-btn svg) {
    width: 18px;
    height: 18px;
}
:deep(.lp-btn-sm) {
    padding: 0.7rem 1.25rem;
    font-size: 0.9rem;
}
:deep(.lp-btn-xl) {
    padding: 1rem 1.8rem;
    font-size: 1rem;
}
/* Botão principal (as cenas usam .lp-btn-green). */
:deep(.lp-btn-primary),
:deep(.lp-btn-green) {
    background: var(--teal);
    color: #fff;
    box-shadow: 0 10px 30px rgba(10, 113, 121, 0.28);
}
.lp-dark :deep(.lp-btn-green) {
    background: var(--lime);
    color: var(--ink);
    box-shadow: 0 10px 30px rgba(140, 212, 78, 0.25);
}
:deep(.lp-btn-primary::after),
:deep(.lp-btn-green::after) {
    content: '';
    position: absolute;
    inset: 0;
    z-index: -1;
    background: linear-gradient(110deg, transparent 30%, rgba(255, 255, 255, 0.3) 48%, transparent 66%);
    transform: translateX(-120%);
    transition: transform 0.8s var(--ease-cinema);
}
:deep(.lp-btn-primary:hover::after),
:deep(.lp-btn-green:hover::after) {
    transform: translateX(120%);
}
:deep(.lp-btn-primary:hover),
:deep(.lp-btn-green:hover) {
    box-shadow: 0 16px 40px rgba(10, 113, 121, 0.36);
}
:deep(.lp-btn-ghost) {
    color: var(--ink);
    background: #fff;
    border-color: var(--line-2);
}
:deep(.lp-btn-ghost:hover) {
    border-color: #b9cfd1;
    box-shadow: 0 10px 24px rgba(11, 42, 51, 0.08);
}
:deep(.lp-btn-text) {
    color: var(--ink);
    background: transparent;
}
:deep(.lp-btn-text:hover) {
    background: #eef5f5;
}
:deep(.lp-btn-white) {
    background: #fff;
    color: var(--ink);
}
:deep(.lp-btn-white:hover) {
    box-shadow: 0 14px 34px rgba(0, 0, 0, 0.25);
}
:deep(.lp-btn:focus-visible) {
    outline: 2px solid var(--teal);
    outline-offset: 3px;
}
.lp-arrow {
    transition: transform 0.3s var(--ease-cinema);
}
.lp-btn:hover .lp-arrow {
    transform: translateX(4px);
}
.lp-sec {
    padding: clamp(5rem, 13vh, 7.5rem) 0;
}
.rec-text {
    margin: 0;
    font-size: 0.98rem;
    line-height: 1.65;
    color: var(--mut);
}

/* ——— Abertura ——— */
.intro {
    position: fixed;
    inset: 0;
    z-index: 100;
    display: grid;
    place-items: center;
    background: #072128;
    animation: intro-curtain 0.9s var(--ease-cinema) 1.95s both;
}
@keyframes intro-curtain {
    to {
        clip-path: inset(0 0 100% 0);
        visibility: hidden;
    }
}
.intro-glow {
    position: absolute;
    width: 56vmin;
    height: 56vmin;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(13, 141, 149, 0.45), rgba(140, 212, 78, 0.12) 50%, transparent 70%);
    filter: blur(30px);
    animation: intro-bloom 2s var(--ease-cinema) both;
}
@keyframes intro-bloom {
    from {
        transform: scale(0.3);
        opacity: 0;
    }
    60% {
        opacity: 1;
    }
}
.intro-lockup {
    position: relative;
    overflow: hidden;
    padding: 0.6rem 1rem;
}
.intro-logo {
    width: clamp(240px, 38vmin, 380px);
    height: auto;
    display: block;
    clip-path: inset(0 100% 0 0);
    filter: blur(10px) brightness(1.6);
    animation:
        intro-reveal 1.1s var(--ease-cinema) 0.25s forwards,
        intro-focus 0.9s ease 0.8s forwards;
}
@keyframes intro-reveal {
    to {
        clip-path: inset(0 0 0 0);
    }
}
@keyframes intro-focus {
    to {
        filter: blur(0) brightness(1);
    }
}
.intro-shine {
    position: absolute;
    inset: 0;
    background: linear-gradient(100deg, transparent 20%, rgba(255, 255, 255, 0.35) 50%, transparent 80%);
    transform: translateX(-120%);
    animation: intro-shine 0.9s var(--ease-cinema) 1.2s forwards;
    pointer-events: none;
}
@keyframes intro-shine {
    to {
        transform: translateX(120%);
    }
}
.intro-tag {
    position: absolute;
    bottom: 14vh;
    padding-inline: 1rem;
    text-align: center;
    font-size: 0.8rem;
    letter-spacing: 0.24em;
    text-transform: uppercase;
    color: rgba(255, 255, 255, 0.55);
    opacity: 0;
    animation: intro-tag 0.8s var(--ease-cinema) 1.3s forwards;
}
@keyframes intro-tag {
    from {
        opacity: 0;
        transform: translateY(14px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

/* ——— Progresso / Nav ——— */
.lp-progress {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    z-index: 60;
    background: linear-gradient(95deg, var(--teal), var(--lime));
    transform-origin: 0 50%;
    transform: scaleX(0);
    pointer-events: none;
}
.lp-nav {
    position: fixed;
    top: 16px;
    left: 16px;
    right: 16px;
    z-index: 50;
    display: flex;
    justify-content: center;
    pointer-events: none;
}
.lp-nav-in {
    pointer-events: auto;
    width: min(1232px, 100%);
    display: flex;
    align-items: center;
    gap: 1.5rem;
    padding: 14px 16px 14px 24px;
    border-radius: 999px;
    border: 1px solid transparent;
    transition:
        background-color 0.35s ease,
        box-shadow 0.35s ease,
        border-color 0.35s ease,
        padding 0.35s var(--ease-cinema);
}
.lp-nav.is-solid .lp-nav-in {
    background: rgba(255, 255, 255, 0.82);
    backdrop-filter: blur(18px) saturate(1.4);
    border-color: var(--line);
    box-shadow: 0 14px 40px rgba(11, 42, 51, 0.1);
    padding-block: 10px;
}
.lp-nav-logo img {
    height: 30px;
    width: auto;
    display: block;
}
.lp-seg {
    display: flex;
    padding: 4px;
    border-radius: 999px;
    background: #eef5f5;
}
.lp-seg a {
    padding: 8px 16px;
    border-radius: 999px;
    font-size: 0.86rem;
    color: var(--mut);
    transition: color 0.2s, background-color 0.2s;
}
.lp-seg a.is-on {
    background: var(--ink);
    color: #fff;
    font-weight: 500;
}
.lp-seg a:not(.is-on):hover {
    color: var(--ink);
}
.lp-nav-links {
    display: flex;
    gap: 1.6rem;
    flex: 1;
    justify-content: center;
}
.lp-nav-links a {
    position: relative;
    color: var(--mut);
    font-size: 0.93rem;
    transition: color 0.2s;
}
.lp-nav-links a::after {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    bottom: -6px;
    height: 2px;
    border-radius: 2px;
    background: var(--teal);
    transform: scaleX(0);
    transition: transform 0.35s var(--ease-cinema);
}
.lp-nav-links a:hover {
    color: var(--ink);
}
.lp-nav-links a:hover::after {
    transform: scaleX(1);
}
.lp-nav-cta {
    display: flex;
    gap: 0.4rem;
    margin-left: auto;
}
@media (max-width: 1100px) {
    .lp-seg {
        display: none;
    }
}
@media (max-width: 860px) {
    .lp-nav-links {
        display: none;
    }
}
.lp-nav-cta :deep(.lp-btn) {
    white-space: nowrap;
}
@media (max-width: 520px) {
    .lp-nav {
        top: 10px;
        left: 10px;
        right: 10px;
    }
    .lp-nav-in {
        gap: 0.5rem;
        padding: 10px 10px 10px 16px;
    }
    .lp-nav-logo img {
        height: 24px;
    }
    .lp-nav-cta :deep(.lp-btn) {
        padding: 0.6rem 0.9rem;
        font-size: 0.85rem;
    }
    .hero {
        padding: 10px 10px 0;
    }
    .hero-card {
        border-radius: 28px;
    }
}

/* ——— 1. Hero ——— */
.hero {
    padding: 16px 16px 0;
}
.hero-card {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    border-radius: 36px;
    background: #fff;
    text-align: center;
    padding-top: clamp(7.5rem, 15vh, 9rem);
}
.hero-cursor {
    position: absolute;
    left: var(--gx, 50%);
    top: var(--gy, 30%);
    width: 520px;
    height: 520px;
    margin: -260px 0 0 -260px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(140, 212, 78, 0.16), transparent 65%);
    pointer-events: none;
    z-index: -1;
    transition:
        left 0.3s ease,
        top 0.3s ease;
}
.hero-copy {
    position: relative;
    z-index: 3;
    will-change: transform, opacity;
}
.hero-h1 {
    margin: 0 auto 1.4rem;
    font-size: clamp(2.6rem, 6.4vw, 4.6rem);
    font-weight: 600;
    line-height: 1.02;
    letter-spacing: -0.045em;
}
.hero-line {
    display: block;
}
.hero-word {
    display: inline-block;
    overflow: hidden;
    padding-bottom: 0.1em;
    margin-bottom: -0.1em;
    margin-right: 0.22em;
}
.hero-word:last-child {
    margin-right: 0;
}
.hero-word i {
    display: inline-block;
    font-style: normal;
    will-change: transform;
}
.hero-sub {
    max-width: 36rem;
    margin: 0 auto 2rem;
    font-size: 1.1rem;
    line-height: 1.65;
    color: var(--mut);
}
.hero-ctas {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.8rem;
}

.hero-stage {
    position: relative;
    height: 500px;
    margin-top: 3rem;
}
.hero-halo {
    position: absolute;
    left: 50%;
    bottom: -280px;
    width: min(1100px, 130%);
    height: 640px;
    transform: translateX(-50%);
    border-radius: 50%;
    background: radial-gradient(closest-side, #8fd0cf 0%, #c9ebd9 45%, rgba(255, 255, 255, 0) 100%);
    animation: bp-breathe 6s ease-in-out infinite;
}
.hero-ring {
    position: absolute;
    left: 50%;
    top: 40px;
    width: 720px;
    height: 720px;
    margin-left: -360px;
    border-radius: 50%;
    border: 1px dashed rgba(10, 113, 121, 0.22);
    animation: bp-spin 80s linear infinite;
}
.hero-visual {
    position: absolute;
    left: 50%;
    top: 0;
    width: 280px;
    margin-left: -140px;
    z-index: 3;
}
.hero-phone {
    height: 540px;
    border-radius: 46px;
    background: #0b2a33;
    padding: 10px;
    box-shadow:
        0 40px 80px -20px rgba(11, 42, 51, 0.45),
        inset 0 0 0 2px rgba(255, 255, 255, 0.06);
    will-change: transform;
}
.phone-screen {
    height: 100%;
    border-radius: 37px;
    background: #fff;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    text-align: left;
    overflow: hidden;
}
.phone-notch {
    width: 84px;
    height: 22px;
    border-radius: 999px;
    background: #0b2a33;
    margin: 0 auto;
    flex: none;
}
.phone-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.phone-top img {
    height: 18px;
    width: auto;
}
.phone-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #e6f3f1;
    color: var(--teal);
    font-size: 11px;
    font-weight: 600;
    display: grid;
    place-items: center;
}
.phone-balance {
    position: relative;
    overflow: hidden;
    border-radius: 20px;
    background: #0b2a33;
    color: #fff;
    padding: 16px;
}
.phone-balance::after {
    content: '';
    position: absolute;
    right: -40px;
    top: -40px;
    width: 140px;
    height: 140px;
    border-radius: 50%;
    background: radial-gradient(closest-side, rgba(13, 141, 149, 0.7), transparent);
    animation: bp-breathe 4s ease-in-out infinite;
}
.pb-label {
    font-size: 11px;
    color: rgba(255, 255, 255, 0.7);
}
.phone-balance strong {
    display: block;
    margin: 4px 0 12px;
    font-size: 28px;
    font-weight: 500;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
}
.phone-balance sup {
    font-size: 13px;
    margin-right: 4px;
    vertical-align: 0.7em;
    color: rgba(255, 255, 255, 0.7);
}
.pb-actions {
    position: relative;
    z-index: 1;
    display: flex;
    gap: 6px;
}
.pb-actions span {
    flex: 1;
    padding: 7px 0;
    border-radius: 999px;
    text-align: center;
    font-size: 12px;
    font-weight: 500;
    background: rgba(255, 255, 255, 0.14);
}
.pb-actions .is-lime {
    background: var(--lime);
    color: var(--ink);
}
.phone-title {
    margin: 2px 0 0;
    font-size: 12px;
    font-weight: 500;
}
.phone-sales {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.sale {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
}
.sale-tag {
    width: 30px;
    height: 30px;
    flex: none;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 10px;
    font-weight: 600;
}
.sale-tag.is-green {
    background: #eef7ef;
    color: #2f6b1f;
}
.sale-tag.is-teal {
    background: #e6f3f1;
    color: var(--teal);
}
.sale-tag.is-gray {
    background: #f3f5f5;
    color: #6b858c;
}
.sale-main {
    flex: 1;
    min-width: 0;
}
.sale-main b {
    display: block;
    font-weight: 500;
}
.sale-main em {
    font-style: normal;
    font-size: 10.5px;
    color: #6b858c;
}
.sale-val {
    font-weight: 500;
    color: #2f6b1f;
    white-space: nowrap;
}
.sale-val.is-pending {
    color: #6b858c;
}
.sale-enter-active {
    transition:
        transform 0.7s var(--ease-cinema),
        opacity 0.5s ease,
        background-color 1.4s ease;
}
.sale-leave-active {
    position: absolute;
    left: 0;
    right: 0;
    transition:
        transform 0.5s ease,
        opacity 0.4s ease;
}
.sale-move {
    transition: transform 0.7s var(--ease-cinema);
}
.sale-enter-from {
    opacity: 0;
    transform: translateY(-18px) scale(0.96);
}
.sale-leave-to {
    opacity: 0;
    transform: translateY(24px);
}

.hero-tilt {
    position: absolute;
    z-index: 2;
    will-change: transform;
}
.hero-tilt-a {
    transform: rotate(-12deg);
    left: calc(50% - 400px);
    top: 120px;
    width: 240px;
    height: 152px;
    padding: 18px;
    border-radius: 18px;
    color: #fff;
    text-align: left;
    background: linear-gradient(135deg, #0b3a42, #0a7179);
    box-shadow: 0 30px 60px -20px rgba(11, 42, 51, 0.5);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.hero-tilt-a::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: linear-gradient(115deg, transparent 35%, rgba(255, 255, 255, 0.22) 50%, transparent 65%);
    background-size: 250% 100%;
    animation: card-sheen 5s ease-in-out infinite;
}
@keyframes card-sheen {
    0%,
    30% {
        background-position: 120% 0;
    }
    70%,
    100% {
        background-position: -40% 0;
    }
}
.card-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.card-row b {
    font-weight: 600;
    font-size: 15px;
}
.card-chip {
    width: 32px;
    height: 24px;
    border-radius: 6px;
    background: linear-gradient(135deg, #e6d79c, #c9b872);
}
.card-num {
    font-size: 15px;
    letter-spacing: 0.12em;
}
.card-foot {
    display: flex;
    justify-content: space-between;
    font-size: 8.5px;
    letter-spacing: 0.12em;
    color: rgba(255, 255, 255, 0.7);
}
.hero-tilt-b {
    transform: rotate(8deg);
    left: calc(50% + 170px);
    top: 70px;
    width: 230px;
    height: 300px;
    padding: 22px;
    border-radius: 24px;
    background: #f2f7f7;
    border: 1px solid var(--line);
    box-shadow: 0 30px 60px -24px rgba(11, 42, 51, 0.3);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.hero-tilt-b img {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    box-shadow: 0 10px 24px rgba(10, 113, 121, 0.25);
}
.tilt-lines {
    display: grid;
    gap: 8px;
}
.tilt-lines i {
    height: 10px;
    border-radius: 999px;
    background: #dce9e9;
}
.tilt-lines i:nth-child(1) {
    width: 80%;
}
.tilt-lines i:nth-child(2) {
    width: 60%;
}
.tilt-lines i:nth-child(3) {
    width: 40%;
    background: var(--lime);
}
.hero-float {
    position: absolute;
    z-index: 4;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 18px 12px 12px;
    border-radius: 18px;
    text-align: left;
    background: #fff;
    border: 1px solid var(--line);
    box-shadow: 0 24px 50px -18px rgba(11, 42, 51, 0.35);
    will-change: transform;
}
.hero-float.is-dark {
    background: #0b2a33;
    border-color: transparent;
    color: #fff;
}
.hero-float-a {
    left: calc(50% - 330px);
    top: 330px;
}
.hero-float-b {
    left: calc(50% + 120px);
    top: 380px;
}
.float-ic {
    width: 34px;
    height: 34px;
    flex: none;
    border-radius: 50%;
    display: grid;
    place-items: center;
}
.float-ic svg {
    width: 17px;
    height: 17px;
}
.float-ic.is-green {
    background: #eef7ef;
    color: #2f6b1f;
}
.float-ic.is-lime {
    background: var(--lime);
    color: var(--ink);
}
.float-txt b {
    display: block;
    font-size: 13px;
    font-weight: 500;
}
.float-txt em {
    font-style: normal;
    font-size: 12px;
    color: #2f6b1f;
}
.hero-float.is-dark .float-txt em {
    color: rgba(255, 255, 255, 0.65);
}
@media (max-width: 860px) {
    .hero-tilt,
    .hero-float,
    .hero-ring {
        display: none;
    }
    .hero-stage {
        height: 440px;
    }
}

/* ——— 2. Recursos ——— */
.scrub-w {
    display: inline-block;
}
.chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    max-width: 760px;
    margin: 0.4rem 0 2.6rem;
}
.chip {
    min-height: 44px;
    padding: 10px 18px;
    border-radius: 999px;
    border: 1px solid var(--line-2);
    background: #fff;
    color: var(--ink);
    font-family: inherit;
    font-size: 14px;
    cursor: pointer;
    transition:
        background-color 0.25s,
        color 0.25s,
        border-color 0.25s,
        transform 0.3s var(--ease-cinema);
}
.chip:hover {
    transform: translateY(-2px);
    border-color: #b9cfd1;
}
.chip.is-on {
    background: var(--teal);
    border-color: var(--teal);
    color: #fff;
    font-weight: 500;
}
.rec-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    perspective: 1400px;
}
.rec-card,
.step,
.tool {
    position: relative;
    overflow: hidden;
    border-radius: 28px;
    background: #fff;
    border: 1px solid var(--line);
    transform: rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg));
    transition:
        transform 0.35s var(--ease-cinema),
        box-shadow 0.35s var(--ease-cinema),
        border-color 0.3s ease;
}
.rec-card::before,
.step::before,
.tool::before {
    content: '';
    position: absolute;
    inset: 0;
    background: radial-gradient(340px circle at var(--mx, 50%) var(--my, 50%), rgba(10, 113, 121, 0.08), transparent 65%);
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
}
.rec-card:hover,
.step:hover,
.tool:hover {
    box-shadow: 0 24px 50px -24px rgba(11, 42, 51, 0.25);
}
.rec-card:hover::before,
.step:hover::before,
.tool:hover::before {
    opacity: 1;
}
.rec-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 32px;
}
.rec-card.is-focus {
    border-color: var(--teal);
    box-shadow:
        0 0 0 4px rgba(10, 113, 121, 0.12),
        0 24px 50px -24px rgba(11, 42, 51, 0.3);
}
.rec-card.is-dark {
    background: #0b2a33;
    border-color: transparent;
    color: #fff;
}
.rec-card.is-dark .rec-text {
    color: rgba(255, 255, 255, 0.72);
}
.rec-card.is-dark::before {
    background: radial-gradient(340px circle at var(--mx, 50%) var(--my, 50%), rgba(140, 212, 78, 0.14), transparent 65%);
}
.rec-glow {
    position: absolute;
    right: -80px;
    top: -80px;
    width: 260px;
    height: 260px;
    border-radius: 50%;
    background: radial-gradient(closest-side, rgba(13, 141, 149, 0.6), transparent);
    animation: bp-breathe 5s ease-in-out infinite;
}
.rec-ic {
    position: relative;
    width: 44px;
    height: 44px;
    margin-bottom: 8px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #e6f3f1;
    color: var(--teal);
}
.rec-ic svg {
    width: 22px;
    height: 22px;
}
.rec-ic.is-green {
    background: #eef7ef;
    color: #2f6b1f;
}
.rec-ic.is-ghost {
    background: rgba(255, 255, 255, 0.1);
    color: var(--lime);
}
.mini {
    margin-top: auto;
    padding-top: 14px;
}
.mini-ck {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 18px;
    border-radius: 20px;
    background: var(--bg);
}
.mini-row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
}
.mini-row b {
    font-weight: 600;
}
.mini-tabs {
    position: relative;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    padding: 4px;
    border-radius: 14px;
    background: #fff;
    font-size: 12px;
    text-align: center;
}
.mini-tabs span {
    position: relative;
    z-index: 1;
    padding: 7px 0;
    animation: tab-txt 6s ease infinite;
}
.mini-tabs span:nth-child(2) {
    animation-delay: 2s;
}
.mini-tabs span:nth-child(3) {
    animation-delay: 4s;
}
@keyframes tab-txt {
    0%,
    30% {
        color: #fff;
        font-weight: 500;
    }
    34%,
    100% {
        color: var(--ink);
    }
}
.mini-tab-ind {
    position: absolute;
    left: 4px;
    top: 4px;
    bottom: 4px;
    width: calc((100% - 8px) / 3);
    border-radius: 10px;
    background: #0b2a33;
    animation: tab-ind 6s var(--ease-cinema) infinite;
}
@keyframes tab-ind {
    0%,
    30% {
        transform: translateX(0);
    }
    34%,
    63% {
        transform: translateX(100%);
    }
    67%,
    96% {
        transform: translateX(200%);
    }
    100% {
        transform: translateX(0);
    }
}
.mini-pay {
    display: grid;
    place-items: center;
    padding: 11px 0;
    border-radius: 999px;
    background: var(--teal);
    color: #fff;
    font-size: 13px;
    font-weight: 500;
    animation: v-press 4s var(--ease-cinema) infinite;
}
.mp-a,
.mp-b {
    grid-area: 1 / 1;
}
.mp-a {
    animation: v-a 4s ease infinite;
}
.mp-b {
    opacity: 0;
    animation: v-b 4s ease infinite;
}
@keyframes v-press {
    0%,
    38% {
        transform: scale(1);
    }
    44% {
        transform: scale(0.95);
        background: var(--teal);
    }
    52%,
    88% {
        transform: scale(1);
        background: #2f8f3a;
    }
}
@keyframes v-a {
    0%,
    46% {
        opacity: 1;
    }
    52%,
    88% {
        opacity: 0;
    }
    96%,
    100% {
        opacity: 1;
    }
}
@keyframes v-b {
    0%,
    46% {
        opacity: 0;
    }
    52%,
    88% {
        opacity: 1;
    }
    96%,
    100% {
        opacity: 0;
    }
}
.mini-wallet {
    position: relative;
    height: 160px;
}
.mw-back {
    position: absolute;
    left: 6%;
    right: 6%;
    top: 22px;
    height: 120px;
    border-radius: 18px;
    background: linear-gradient(135deg, #0b3a42, #0a7179);
    transform: rotate(-4deg);
    animation: bp-float 6s ease-in-out infinite;
}
.mw-front {
    position: absolute;
    left: 0;
    right: 0;
    top: 36px;
    height: 118px;
    padding: 18px;
    border-radius: 18px;
    background: #0b2a33;
    color: #fff;
    display: flex;
    flex-direction: column;
    gap: 4px;
    box-shadow: 0 20px 40px -18px rgba(11, 42, 51, 0.6);
}
.mw-front span {
    font-size: 12px;
    color: rgba(255, 255, 255, 0.7);
}
.mw-front strong {
    font-size: 24px;
    font-weight: 500;
    letter-spacing: -0.03em;
}
.mw-front em {
    margin-top: auto;
    font-style: normal;
    font-size: 12px;
    font-weight: 500;
    color: var(--lime);
}
.mw-front em i {
    display: inline-block;
    font-style: normal;
    animation: nudge 1.6s ease-in-out infinite;
}
@keyframes nudge {
    50% {
        transform: translateX(4px);
    }
}
.mini-subs {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 16px;
    border-radius: 20px;
    background: var(--bg);
}
.ms-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
    animation: row-in 5s var(--ease-cinema) infinite;
    animation-delay: var(--d);
}
@keyframes row-in {
    0% {
        opacity: 0;
        transform: translateX(-10px);
    }
    12%,
    88% {
        opacity: 1;
        transform: none;
    }
    100% {
        opacity: 0;
    }
}
.pill {
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 500;
}
.pill.is-ok {
    background: #eef7ef;
    color: #2f6b1f;
}
.pill.is-late {
    background: #fff4dc;
    color: #8a5a00;
}
.pill.is-lime {
    background: var(--lime);
    color: var(--ink);
}
.mini-bars {
    position: relative;
    margin-top: auto;
    padding-top: 14px;
    display: flex;
    align-items: flex-end;
    gap: 8px;
    height: 124px;
}
.mini-bars i {
    flex: 1;
    height: var(--h);
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.14);
    transform-origin: bottom;
    animation: v-bar 3.6s var(--ease-cinema) infinite;
    animation-delay: var(--d);
}
.mini-bars i.is-lime {
    background: var(--lime);
    box-shadow: 0 0 24px rgba(140, 212, 78, 0.5);
}
@keyframes v-bar {
    0% {
        transform: scaleY(0.12);
    }
    35%,
    80% {
        transform: scaleY(1);
    }
    100% {
        transform: scaleY(0.12);
    }
}

/* ——— 3. Painel ao vivo ——— */
.live {
    padding: clamp(5rem, 12vh, 7rem) 0 clamp(4rem, 10vh, 6rem);
    text-align: center;
}
.live-in {
    position: relative;
    z-index: 1;
}
.live-stage {
    position: relative;
    margin-top: 3rem;
}
.live-dash-glow {
    position: absolute;
    inset: -6% 8% auto;
    height: 60%;
    background: radial-gradient(50% 60% at 50% 0%, rgba(140, 212, 78, 0.35), transparent 70%);
    filter: blur(40px);
    pointer-events: none;
}
.live-dash {
    position: relative;
    text-align: left;
    will-change: transform;
}
.live-float {
    position: absolute;
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.75rem 1.1rem 0.75rem 0.75rem;
    border-radius: 16px;
    text-align: left;
    background: #fff;
    color: var(--ink);
    box-shadow: 0 24px 60px -24px rgba(0, 0, 0, 0.6);
    z-index: 4;
    will-change: transform;
}
.live-float img {
    width: 34px;
    height: 34px;
    object-fit: contain;
}
.live-float span {
    display: grid;
    line-height: 1.3;
}
.live-float strong {
    font-size: 0.86rem;
    font-weight: 600;
}
.live-float em {
    font-style: normal;
    font-size: 0.76rem;
    color: #2f6b1f;
}
.live-float-a {
    left: 2%;
    top: -30px;
}
.live-float-b {
    right: 3%;
    bottom: -20px;
    background: var(--lime);
}
.live-float-b em {
    color: var(--ink);
}
.live-float-b .float-ic {
    background: var(--ink);
    color: var(--lime);
}
@media (max-width: 900px) {
    .live-float {
        display: none;
    }
}

/* ——— 4. Como funciona ——— */
.how {
    background: #eaf2f2;
    margin-top: clamp(4rem, 10vh, 6rem);
}
.steps {
    position: relative;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    padding-top: 70px;
}
.jr-svg {
    position: absolute;
    left: 0;
    right: 0;
    top: 0;
    width: 100%;
    height: 60px;
    overflow: visible;
}
.jr-track {
    fill: none;
    stroke: rgba(10, 113, 121, 0.18);
    stroke-width: 3;
    stroke-dasharray: 2 10;
    stroke-linecap: round;
    vector-effect: non-scaling-stroke;
}
.jr-path {
    fill: none;
    stroke-width: 4;
    stroke-linecap: round;
    stroke-dasharray: 1;
    stroke-dashoffset: 1;
    vector-effect: non-scaling-stroke;
}
.jr-dot {
    fill: #fff;
    stroke: rgba(10, 113, 121, 0.35);
    stroke-width: 2;
    transition:
        fill 0.4s ease,
        stroke 0.4s ease;
}
.jr-halo {
    fill: rgba(140, 212, 78, 0.35);
    opacity: 0;
    transform-box: fill-box;
    transform-origin: center;
    transform: scale(0.4);
    transition:
        opacity 0.5s ease,
        transform 0.6s var(--ease-cinema);
}
.jr-node.is-on .jr-dot {
    fill: var(--teal);
    stroke: var(--teal);
}
.jr-node.is-on .jr-halo {
    opacity: 1;
    transform: scale(1);
}
@media (max-width: 860px) {
    .steps {
        grid-template-columns: 1fr;
        padding-top: 0;
    }
    .jr-svg {
        display: none;
    }
}
.step {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 32px;
}
.step-n {
    width: 44px;
    height: 44px;
    margin-bottom: 10px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-weight: 600;
    background: #eef5f5;
    color: var(--teal);
    transition:
        background-color 0.5s ease,
        color 0.5s ease,
        transform 0.6s var(--ease-cinema);
}
.step.is-on .step-n {
    background: var(--teal);
    color: #fff;
    transform: scale(1.08);
}
.mini-form,
.mini-prod {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 16px;
    border-radius: 20px;
    background: var(--bg);
    font-size: 12px;
}
.mf-label {
    color: #6b858c;
}
.mf-input {
    padding: 10px 12px;
    border-radius: 12px;
    background: #fff;
    min-height: 37px;
    font-size: 13px;
}
.type {
    display: inline-block;
    overflow: hidden;
    white-space: nowrap;
    vertical-align: bottom;
    width: 0;
    border-right: 2px solid var(--teal);
}
.step.is-on .type {
    animation:
        typing 1.2s steps(var(--chars)) 0.3s forwards,
        caret 0.8s step-end infinite;
}
.step.is-on .type-2 {
    animation-delay: 1.6s, 0s;
}
@keyframes typing {
    to {
        width: calc(var(--chars) * 1ch);
    }
}
@keyframes caret {
    50% {
        border-color: transparent;
    }
}
.mp-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 12px;
    border-radius: 12px;
    background: #fff;
    font-size: 13px;
    opacity: 0;
    transform: translateY(10px);
}
.mp-row b {
    font-weight: 600;
}
.step.is-on .mp-row {
    animation: bp-rise 0.7s var(--ease-cinema) forwards;
    animation-delay: var(--d);
}
.mp-new {
    padding: 10px 0;
    border-radius: 999px;
    border: 1px dashed #b9cfd1;
    text-align: center;
    color: var(--teal);
    font-weight: 500;
    animation: pulse-border 2.4s ease-in-out infinite;
}
@keyframes pulse-border {
    50% {
        border-color: var(--teal);
        background: rgba(10, 113, 121, 0.05);
    }
}
.mini-sale {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    padding: 18px;
    border-radius: 20px;
    background: #0b2a33;
    color: #fff;
    font-size: 12px;
}
.mini-sale > span:not(.ms-ping) {
    color: rgba(255, 255, 255, 0.7);
}
.mini-sale strong {
    font-size: 26px;
    font-weight: 500;
    letter-spacing: -0.03em;
}
.ms-ping {
    position: absolute;
    right: 18px;
    top: 18px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--lime);
}
.ms-ping::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: var(--lime);
    animation: bp-pulse-ring 1.6s ease-out infinite;
}

/* ——— Cenas pinadas ——— */
.lp-dark--scene :deep(.ck),
.lp-dark--scene :deep(.ph) {
    color: var(--txt);
}
.lp-dark--scene :deep(.ck-lines),
.lp-dark--scene :deep(.ph-lines) {
    font-size: clamp(1.9rem, 4.2vw, 3.1rem);
    min-height: 2.35em;
    margin-bottom: 1.4rem;
}
.install-hint {
    margin: 0.8rem 0 0;
    font-size: 0.86rem;
    color: var(--mut);
    max-width: 26rem;
}

/* ——— 7. Ferramentas ——— */
.tools {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
    margin-top: 2.4rem;
    perspective: 1400px;
}
.tool {
    display: flex;
    gap: 16px;
    padding: 26px;
    border-radius: 24px;
}
.tool-n {
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #e6f3f1;
    color: var(--teal);
    font-size: 13px;
    font-weight: 600;
    transition:
        background-color 0.3s,
        color 0.3s,
        transform 0.5s var(--ease-cinema);
}
.tool:hover .tool-n {
    background: var(--teal);
    color: #fff;
    transform: rotate(-8deg) scale(1.06);
}
.tool b {
    display: block;
    font-size: 1.05rem;
    font-weight: 500;
    margin-bottom: 4px;
}
.tool em {
    display: block;
    font-style: normal;
    font-size: 0.93rem;
    line-height: 1.6;
    color: var(--mut);
}

/* ——— 8. Faixas ——— */
.bands {
    display: grid;
    gap: 0.6rem;
    padding: 1rem 0 2rem;
    overflow: hidden;
    user-select: none;
}
.band {
    display: flex;
    width: max-content;
    will-change: transform;
}
.band-group {
    display: flex;
    align-items: center;
}
.band b {
    font-size: clamp(2.6rem, 7vw, 5.6rem);
    font-weight: 600;
    letter-spacing: -0.04em;
    white-space: nowrap;
    color: var(--ink);
}
.band b.is-outline {
    color: transparent;
    -webkit-text-stroke: 1.5px rgba(10, 113, 121, 0.5);
}
.band img {
    width: clamp(34px, 5vw, 64px);
    height: auto;
    margin: 0 clamp(1rem, 2.5vw, 2rem);
}

/* ——— 9. Dúvidas ——— */
.faq-sec {
    padding-top: clamp(3rem, 8vh, 5rem);
}
.faq-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 40px;
}
.faq-head {
    flex: 1 1 280px;
}
.faq-head .rec-text {
    max-width: 300px;
}
.faq-list {
    flex: 2 1 520px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.faq {
    border-radius: 20px;
    background: #fff;
    border: 1px solid var(--line);
    transition:
        border-color 0.3s,
        box-shadow 0.3s;
}
.faq.is-open {
    border-color: #cfe3e3;
    box-shadow: 0 16px 40px -24px rgba(11, 42, 51, 0.25);
}
.faq-q {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 20px 22px;
    border: 0;
    background: none;
    font-family: inherit;
    font-size: 1rem;
    font-weight: 500;
    color: var(--ink);
    text-align: left;
    cursor: pointer;
}
.faq-ic {
    position: relative;
    flex: none;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #eef5f5;
    transition:
        background-color 0.3s,
        transform 0.5s var(--ease-cinema);
}
.faq-ic i {
    position: absolute;
    left: 50%;
    top: 50%;
    width: 12px;
    height: 2px;
    margin: -1px 0 0 -6px;
    border-radius: 2px;
    background: var(--teal);
    transition:
        transform 0.4s var(--ease-cinema),
        background-color 0.3s;
}
.faq-ic i:last-child {
    transform: rotate(90deg);
}
.faq.is-open .faq-ic {
    background: var(--teal);
    transform: rotate(180deg);
}
.faq.is-open .faq-ic i {
    background: #fff;
}
.faq.is-open .faq-ic i:last-child {
    transform: rotate(0deg);
}
.faq-a {
    display: grid;
    grid-template-rows: 0fr;
    transition: grid-template-rows 0.5s var(--ease-cinema);
}
.faq-a > div {
    overflow: hidden;
}
.faq.is-open .faq-a {
    grid-template-rows: 1fr;
}
.faq-a p {
    margin: 0;
    padding: 0 22px 20px;
    font-size: 0.96rem;
    line-height: 1.65;
    color: var(--mut);
}

/* ——— 10. CTA ——— */
.cta-wrap {
    padding: clamp(5rem, 12vh, 7rem) 0;
}
.cta {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    padding: 64px 40px;
    border-radius: 36px;
    background: linear-gradient(120deg, #e9f6ec 0%, #dcefef 100%);
    text-align: center;
}
.cta-glow {
    position: absolute;
    left: 50%;
    bottom: -60%;
    width: 900px;
    height: 600px;
    margin-left: -450px;
    z-index: -1;
    border-radius: 50%;
    background: radial-gradient(closest-side, rgba(140, 212, 78, 0.45), rgba(13, 141, 149, 0.15) 55%, transparent);
    opacity: 0.6;
}
.cta-icon {
    width: 64px;
    height: 64px;
    border-radius: 18px;
    box-shadow: 0 14px 30px rgba(10, 113, 121, 0.3);
    animation: bp-float 5s ease-in-out infinite;
}
.cta-h {
    margin: 1.4rem 0 0.8rem;
    font-size: clamp(2rem, 5vw, 3.4rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.05;
}
.cta .rec-text {
    max-width: 30rem;
    margin: 0 auto 2rem;
}

/* ——— Rodapé ——— */
.lp-footer {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    background: #072128;
    color: #fff;
    padding: 72px 0 0;
}
.foot-grid {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    gap: 48px;
}
.foot-brand {
    flex: 1 1 260px;
}
.foot-brand img {
    height: 34px;
    width: auto;
}
.foot-brand p {
    max-width: 280px;
    margin: 1rem 0 0;
    font-size: 0.93rem;
    line-height: 1.6;
    color: rgba(255, 255, 255, 0.65);
}
.foot-col {
    flex: 1 1 160px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.foot-col span {
    font-size: 0.75rem;
    font-weight: 500;
    letter-spacing: 0.18em;
    color: var(--lime);
}
.foot-col a,
.foot-col em {
    font-style: normal;
    font-size: 0.93rem;
    color: rgba(255, 255, 255, 0.75);
    transition: color 0.2s;
}
.foot-col a:hover {
    color: #fff;
}
.foot-legal {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 12px;
    margin-top: 56px;
    padding-top: 22px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    font-size: 0.85rem;
    color: rgba(255, 255, 255, 0.55);
}
.foot-legal a {
    color: rgba(255, 255, 255, 0.7);
}
.foot-legal a:hover {
    color: #fff;
}
.lp-drift {
    position: relative;
    overflow: hidden;
    white-space: nowrap;
    text-align: center;
    line-height: 0.8;
    margin-top: 1.5rem;
    user-select: none;
}
.lp-drift span {
    display: inline-block;
    font-size: clamp(5rem, 20vw, 17rem);
    font-weight: 600;
    letter-spacing: -0.05em;
    color: transparent;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.12), rgba(255, 255, 255, 0.02));
    -webkit-background-clip: text;
    background-clip: text;
    will-change: transform;
}
</style>
