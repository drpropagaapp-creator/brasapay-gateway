<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { gsap } from 'gsap';
import CookieConsentBanner from '@/components/legal/CookieConsentBanner.vue';
import AuroraCanvas from '@/components/landing/AuroraCanvas.vue';
import EmberCanvas from '@/components/landing/EmberCanvas.vue';

/**
 * Telas de acesso do BrasaPay: formulário num cartão branco e, ao lado, um painel
 * escuro animado (aurora, brilhos, celular ao vivo e cartões flutuando com o mouse).
 * - Entrar e telas de senha: painel à direita com o celular de vendas.
 * - Cadastro (wide): painel à esquerda com as etapas do cadastro acendendo.
 */
const props = defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    variant: { type: String, default: 'seller' },
    wide: { type: Boolean, default: false },
    steps: { type: Array, default: () => [] },
    currentStep: { type: Number, default: 1 },
    topLink: { type: Object, default: null },
});

const isSignup = computed(() => props.wide);

/* Pontuação final do título em teal ("Bem-vindo de volta."). */
const titleParts = computed(() => {
    const t = String(props.title || '').trim();
    const m = t.match(/^(.*?)([.!?…]+)$/s);
    return m ? [m[1], m[2]] : [t, '.'];
});

// ——— Painel: paralaxe com o mouse ———
const panel = ref(null);
const mouse = ref({ x: 0, y: 0 });
function onMove(e) {
    const el = panel.value;
    if (!el || e.pointerType !== 'mouse') return;
    const r = el.getBoundingClientRect();
    mouse.value = { x: (e.clientX - r.left) / r.width - 0.5, y: (e.clientY - r.top) / r.height - 0.5 };
    el.style.setProperty('--cx', `${e.clientX - r.left}px`);
    el.style.setProperty('--cy', `${e.clientY - r.top}px`);
}
const par = (d) => ({ transform: `translate3d(${mouse.value.x * d}px, ${mouse.value.y * d}px, 0)` });

// ——— Celular ao vivo (Entrar) ———
const brl = (v) => v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const total = ref(0);
const bars = ref([35, 55, 45, 100, 70]);
const activeBar = ref(3);
const chipSales = [197, 497, 89.9, 1497, 67, 297];
const chipIdx = ref(0);
const chipValue = computed(() => chipSales[chipIdx.value % chipSales.length]);
let liveTimer = 0;

function countTo(value, duration = 1.2) {
    const o = { v: total.value };
    gsap.to(o, { v: value, duration, ease: 'power2.out', onUpdate: () => (total.value = o.v) });
}
function tick() {
    if (document.visibilityState !== 'visible') return;
    chipIdx.value += 1;
    countTo(total.value + chipValue.value, 0.9);
    const next = (activeBar.value + 1) % bars.value.length;
    bars.value = bars.value.map((h, i) => (i === next ? 100 : Math.max(28, Math.round(30 + Math.random() * 50))));
    activeBar.value = next;
}

// ——— Entrada ———
const root = ref(null);
let tl = null;
let prevDark = false;
onMounted(() => {
    // O visual das telas de acesso é sempre claro.
    prevDark = document.documentElement.classList.contains('dark');
    document.documentElement.classList.remove('dark');

    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
        total.value = 4912.4;
        return;
    }
    const q = gsap.utils.selector(root.value);
    tl = gsap
        .timeline({ defaults: { ease: 'power4.out' } })
        .from(q('.au-form-card'), { y: 30, opacity: 0, duration: 0.9 }, 0)
        .from(q('.au-panel'), { y: 30, opacity: 0, scale: 0.98, duration: 1.1 }, 0.08)
        .from(q('.au-reveal'), { y: 24, opacity: 0, filter: 'blur(6px)', duration: 0.8, stagger: 0.07 }, 0.25)
        .from(q('.au-title-word i'), { yPercent: 115, duration: 1, stagger: 0.05 }, 0.2)
        .from(q('.au-panel-copy > *'), { y: 30, opacity: 0, duration: 0.9, stagger: 0.1 }, 0.45)
        .from(q('.au-phone'), { y: 220, rotate: -6, duration: 1.4, ease: 'expo.out' }, 0.6)
        .from(q('.au-step'), { x: -30, opacity: 0, duration: 0.8, stagger: 0.08 }, 0.6)
        .from(q('.au-chip'), { y: 30, opacity: 0, scale: 0.8, duration: 0.9, stagger: 0.15, ease: 'back.out(1.7)' }, 1.1)
        .add(() => countTo(4912.4, 1.6), 0.9);
    liveTimer = setInterval(tick, 3200);
});
onBeforeUnmount(() => {
    clearInterval(liveTimer);
    tl?.kill();
    if (prevDark) document.documentElement.classList.add('dark');
});

const titleWords = computed(() => titleParts.value[0].split(' '));
</script>

<template>
    <div ref="root" class="bp-root au" :class="{ 'au--signup': isSignup }">
        <!-- Formulário -->
        <section class="au-form-card">
            <header class="au-top">
                <Link href="/" class="au-logo" aria-label="BrasaPay — início">
                    <img src="/images/brasapay/logo-preta.png" alt="BrasaPay" />
                </Link>
                <p v-if="topLink" class="au-top-link">
                    {{ topLink.text }}
                    <Link :href="topLink.href" class="bp-link">{{ topLink.label }}</Link>
                </p>
            </header>

            <div class="au-body">
                <div class="au-inner">
                    <p v-if="variant === 'platform'" class="au-kicker au-reveal">Painel da plataforma</p>
                    <h1 v-if="title" class="au-title" :aria-label="title">
                        <span v-for="(w, i) in titleWords" :key="i" class="au-title-word" aria-hidden="true"><i>{{ w }}<span v-if="i === titleWords.length - 1" class="au-dot">{{ titleParts[1] }}</span></i></span>
                    </h1>
                    <p v-if="subtitle" class="au-subtitle au-reveal">{{ subtitle }}</p>
                    <div class="au-form au-reveal">
                        <slot />
                    </div>
                </div>
            </div>

            <footer v-if="$slots.footer" class="au-footer">
                <slot name="footer" />
            </footer>
        </section>

        <!-- Painel animado -->
        <aside ref="panel" class="au-panel" aria-hidden="true" @pointermove="onMove">
            <AuroraCanvas class="au-aurora" />
            <EmberCanvas :density="26" />
            <i class="au-glow"></i>
            <i class="au-cursor"></i>
            <i class="au-ring au-ring-1"></i>
            <i class="au-ring au-ring-2"></i>

            <div class="au-panel-copy">
                <p class="au-panel-kicker">{{ isSignup ? 'CRIAR CONTA' : 'PAINEL BRASAPAY' }}</p>
                <h2 v-if="isSignup">Sua conta pronta<br />para <span>vender hoje.</span></h2>
                <p v-if="isSignup" class="au-panel-sub">Abra grátis e comece a receber por Pix, cartão e boleto.</p>
                <h2 v-else>Pagamentos em movimento,<br /><span>do checkout ao saque.</span></h2>
            </div>

            <!-- Cadastro: etapas que acendem -->
            <ol v-if="isSignup" class="au-steps" :style="{ '--fill': steps.length > 1 ? (currentStep - 1) / (steps.length - 1) : 0 }">
                <li
                    v-for="(s, i) in steps"
                    :key="s.title"
                    class="au-step"
                    :class="{ 'is-done': i + 1 < currentStep, 'is-on': i + 1 === currentStep }"
                >
                    <span class="au-step-n">
                        <svg v-if="i + 1 < currentStep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    <span class="au-step-txt"><b>{{ s.title }}</b><em>{{ s.text }}</em></span>
                </li>
            </ol>

            <!-- Celular ao vivo -->
            <div class="au-stage" :class="{ 'au-stage--signup': isSignup }">
                <div class="au-phone-wrap" :style="par(14)">
                    <div class="au-phone">
                        <div class="au-screen">
                            <span class="au-notch"></span>
                            <template v-if="!isSignup">
                                <span class="au-s-label">Vendas da semana</span>
                                <strong class="au-s-total"><sup>R$</sup>{{ brl(total) }}</strong>
                                <div class="au-bars">
                                    <i v-for="(h, i) in bars" :key="i" :class="{ 'is-on': i === activeBar }" :style="{ height: `${h}%` }"></i>
                                </div>
                                <div class="au-s-row"><span>Ticket médio</span><b>R$ 186,90</b></div>
                                <div class="au-s-row"><span>Conversão</span><b>4,8%</b></div>
                            </template>
                            <template v-else>
                                <span class="au-s-label">Sua primeira venda</span>
                                <div class="au-ck">
                                    <div class="au-ck-row"><span>Curso Completo</span><b>R$ 297,00</b></div>
                                    <div class="au-ck-tabs"><span class="is-on">Pix</span><span>Cartão</span><span>Boleto</span></div>
                                    <div class="au-ck-pay"><span class="a">Pagar R$ 297,00</span><span class="b">✓ Aprovado</span></div>
                                </div>
                                <div class="au-s-row"><span>Saldo disponível</span><b>R$ 297,00</b></div>
                                <div class="au-s-row"><span>Saque</span><b class="au-lime">Pix na hora</b></div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="au-chip au-chip-a" :style="par(34)">
                    <span class="au-chip-ic">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                    </span>
                    <span class="au-chip-txt">
                        <b>Venda aprovada</b>
                        <Transition name="au-num" mode="out-in"><em :key="chipIdx">+R$ {{ brl(chipValue) }}</em></Transition>
                    </span>
                </div>
                <div class="au-chip au-chip-b" :style="par(48)">
                    <span class="au-chip-ic">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7" /></svg>
                    </span>
                    <span class="au-chip-txt"><b>Saque enviado</b><em>Para sua conta</em></span>
                </div>
            </div>
        </aside>

        <CookieConsentBanner />
    </div>
</template>

<style scoped>
.au {
    min-height: 100vh;
    padding: 16px;
    display: flex;
    gap: 16px;
}
.au--signup {
    flex-direction: row-reverse;
}

/* ——— Cartão do formulário ——— */
.au-form-card {
    flex: 1 1 520px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    padding: 28px 32px;
    border-radius: 32px;
    border: 1px solid var(--bp-line);
    background: #fff;
    min-height: calc(100vh - 32px);
}
.au--signup .au-form-card {
    flex-basis: 620px;
}
.au-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.au-logo img {
    height: 30px;
    width: auto;
    display: block;
}
.au-top-link {
    margin: 0;
    font-size: 14px;
    color: var(--bp-ink-3);
}
.au-body {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 0;
}
.au-inner {
    width: 100%;
    max-width: 400px;
}
.au--signup .au-inner {
    max-width: 480px;
}
/* Cadastro: conteúdo preso ao topo, para o título não pular quando a etapa muda de tamanho. */
.au--signup .au-body {
    align-items: flex-start;
    padding-top: clamp(28px, 7vh, 72px);
}
.au-kicker {
    margin: 0 0 12px;
    font-size: 13px;
    font-weight: 500;
    color: var(--bp-teal);
}
.au-title {
    margin: 0;
    font-size: clamp(32px, 4vw, 40px);
    font-weight: 600;
    line-height: 1.08;
    letter-spacing: -0.045em;
}
.au-title-word {
    display: inline-block;
    overflow: hidden;
    padding-bottom: 0.08em;
    margin-bottom: -0.08em;
    margin-right: 0.22em;
}
.au-title-word:last-child {
    margin-right: 0;
}
.au-title-word i {
    display: inline-block;
    font-style: normal;
}
.au-dot {
    color: var(--bp-teal);
}
.au-subtitle {
    margin: 10px 0 0;
    font-size: 15px;
    line-height: 1.6;
    color: var(--bp-ink-3);
}
.au-form {
    margin-top: 28px;
}
.au-footer {
    font-size: 13px;
    color: var(--bp-ink-4);
}

/* ——— Painel escuro ——— */
.au-panel {
    position: relative;
    flex: 1 1 520px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 48px;
    border-radius: 32px;
    overflow: hidden;
    isolation: isolate;
    color: #fff;
    background: #0b2a33;
    min-height: calc(100vh - 32px);
    position: sticky;
    top: 16px;
    max-height: calc(100vh - 32px);
}
.au--signup .au-panel {
    flex-basis: 440px;
}
@media (max-width: 1023px) {
    .au-panel {
        display: none;
    }
    .au {
        padding: 10px;
    }
    .au-form-card {
        padding: 22px 20px;
        border-radius: 26px;
    }
}
.au-aurora {
    opacity: 0.55;
}
.au-glow {
    position: absolute;
    left: -20%;
    right: -20%;
    bottom: -320px;
    height: 640px;
    border-radius: 50%;
    background: radial-gradient(closest-side, rgba(13, 141, 149, 0.75), rgba(140, 212, 78, 0.18) 60%, rgba(11, 42, 51, 0));
    z-index: -1;
    animation: bp-breathe 6s ease-in-out infinite;
}
.au-cursor {
    position: absolute;
    left: var(--cx, 60%);
    top: var(--cy, 70%);
    width: 420px;
    height: 420px;
    margin: -210px 0 0 -210px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(140, 212, 78, 0.16), transparent 65%);
    pointer-events: none;
    transition:
        left 0.3s ease,
        top 0.3s ease;
}
.au-ring {
    position: absolute;
    left: 50%;
    top: 58%;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.08);
    pointer-events: none;
}
.au-ring-1 {
    width: 600px;
    height: 600px;
    margin: -300px 0 0 -300px;
}
.au-ring-2 {
    width: 420px;
    height: 420px;
    margin: -210px 0 0 -210px;
    border-style: dashed;
    border-color: rgba(140, 212, 78, 0.18);
    animation: bp-spin 60s linear infinite;
}
.au-panel-copy {
    position: relative;
}
.au-panel-kicker {
    margin: 0;
    font-size: 13px;
    font-weight: 500;
    letter-spacing: 0.12em;
    color: var(--bp-lime);
}
.au-panel-copy h2 {
    margin: 12px 0 0;
    max-width: 440px;
    font-size: clamp(28px, 2.6vw, 36px);
    font-weight: 600;
    line-height: 1.1;
    letter-spacing: -0.04em;
}
.au-panel-copy h2 span {
    background: linear-gradient(95deg, #8cd44e, #6fd3a6 55%, #4fc3c9);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

/* Etapas do cadastro */
.au-steps {
    position: relative;
    list-style: none;
    margin: 32px 0 0;
    padding: 0;
    display: grid;
    gap: 18px;
}
.au-steps::before,
.au-steps::after {
    content: '';
    position: absolute;
    left: 17px;
    top: 18px;
    bottom: 18px;
    width: 2px;
    border-radius: 2px;
    background: rgba(255, 255, 255, 0.12);
}
.au-steps::after {
    background: linear-gradient(180deg, var(--bp-lime), #4fc3c9);
    transform-origin: top;
    transform: scaleY(var(--fill));
    transition: transform 0.8s var(--bp-ease);
}
.au-step {
    position: relative;
    z-index: 1;
    display: flex;
    gap: 14px;
    align-items: center;
}
.au-step-n {
    flex: none;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 14px;
    font-weight: 600;
    background: #123842;
    color: rgba(255, 255, 255, 0.6);
    border: 1px solid rgba(255, 255, 255, 0.12);
    transition:
        background-color 0.5s ease,
        color 0.5s ease,
        transform 0.6s var(--bp-ease),
        box-shadow 0.5s ease;
}
.au-step-n svg {
    width: 16px;
    height: 16px;
}
.au-step.is-done .au-step-n {
    background: var(--bp-lime);
    color: var(--bp-ink);
    border-color: transparent;
}
.au-step.is-on .au-step-n {
    background: #fff;
    color: var(--bp-ink);
    border-color: transparent;
    transform: scale(1.1);
    box-shadow: 0 0 0 6px rgba(140, 212, 78, 0.18);
}
.au-step-txt b {
    display: block;
    font-size: 15px;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.65);
    transition: color 0.4s;
}
.au-step-txt em {
    font-style: normal;
    font-size: 13px;
    color: rgba(255, 255, 255, 0.45);
}
.au-step.is-on .au-step-txt b,
.au-step.is-done .au-step-txt b {
    color: #fff;
}

/* Palco do celular */
.au-stage {
    position: relative;
    flex: 1;
    min-height: 380px;
    max-height: 600px;
    margin: 0 -48px -48px;
}
.au-panel-sub {
    margin: 12px 0 0;
    max-width: 380px;
    font-size: 15px;
    line-height: 1.6;
    color: rgba(255, 255, 255, 0.7);
}
.au-stage--signup {
    min-height: 280px;
}
.au-phone-wrap {
    position: absolute;
    left: 50%;
    bottom: -60px;
    width: 260px;
    margin-left: -130px;
    transition: transform 0.6s var(--bp-ease);
}
.au-stage--signup .au-phone-wrap {
    bottom: -170px;
    width: 230px;
    margin-left: -115px;
}
.au-phone {
    height: 470px;
    border-radius: 42px;
    background: #123842;
    padding: 10px;
    box-shadow:
        0 40px 80px -20px rgba(0, 0, 0, 0.6),
        inset 0 0 0 1px rgba(255, 255, 255, 0.08);
    animation: bp-float 7s ease-in-out infinite;
}
.au-screen {
    height: 100%;
    border-radius: 33px;
    background: #fff;
    padding: 18px;
    color: var(--bp-ink);
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.au-notch {
    width: 76px;
    height: 20px;
    border-radius: 999px;
    background: var(--bp-ink);
    margin: 0 auto 2px;
    flex: none;
}
.au-s-label {
    font-size: 11px;
    color: var(--bp-ink-4);
}
.au-s-total {
    font-size: 28px;
    font-weight: 500;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
    margin-top: -6px;
}
.au-s-total sup {
    font-size: 13px;
    margin-right: 4px;
    vertical-align: 0.7em;
    color: var(--bp-ink-4);
}
.au-bars {
    display: flex;
    align-items: flex-end;
    gap: 6px;
    height: 90px;
}
.au-bars i {
    flex: 1;
    border-radius: 6px;
    background: #e6eeee;
    transition:
        height 0.9s var(--bp-ease),
        background-color 0.5s ease;
}
.au-bars i.is-on {
    background: var(--bp-teal);
}
.au-s-row {
    display: flex;
    justify-content: space-between;
    font-size: 11.5px;
}
.au-s-row span {
    color: var(--bp-ink-4);
}
.au-s-row b {
    font-weight: 500;
}
.au-lime {
    color: var(--bp-green-ink);
}
.au-ck {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px;
    border-radius: 16px;
    background: var(--bp-bg);
}
.au-ck-row {
    display: flex;
    justify-content: space-between;
    font-size: 11.5px;
}
.au-ck-row b {
    font-weight: 600;
}
.au-ck-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 4px;
    font-size: 10.5px;
    text-align: center;
}
.au-ck-tabs span {
    padding: 6px 0;
    border-radius: 9px;
    background: #fff;
}
.au-ck-tabs span.is-on {
    background: var(--bp-ink);
    color: #fff;
}
.au-ck-pay {
    display: grid;
    place-items: center;
    padding: 9px 0;
    border-radius: 999px;
    background: var(--bp-teal);
    color: #fff;
    font-size: 11.5px;
    font-weight: 500;
    animation: au-press 4s var(--bp-ease) infinite;
}
.au-ck-pay .a,
.au-ck-pay .b {
    grid-area: 1 / 1;
}
.au-ck-pay .a {
    animation: au-a 4s ease infinite;
}
.au-ck-pay .b {
    opacity: 0;
    animation: au-b 4s ease infinite;
}
@keyframes au-press {
    0%,
    38% {
        transform: scale(1);
    }
    44% {
        transform: scale(0.95);
    }
    52%,
    88% {
        transform: scale(1);
        background: #2f8f3a;
    }
}
@keyframes au-a {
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
@keyframes au-b {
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

/* Cartões flutuando */
.au-chip {
    position: absolute;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px 12px 12px;
    border-radius: 16px;
    font-size: 12px;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.3);
    transition: transform 0.6s var(--bp-ease);
}
.au-chip-a {
    left: 7%;
    bottom: 290px;
    background: #fff;
    color: var(--bp-ink);
}
.au-chip-b {
    right: 7%;
    bottom: 180px;
    background: var(--bp-lime);
    color: var(--bp-ink);
}
/* No cadastro o painel é mais estreito: os cartões ficam nas bordas, sem cobrir a tela do celular. */
.au-stage--signup .au-chip {
    padding: 10px 14px 10px 10px;
    font-size: 11.5px;
}
.au-stage--signup .au-chip-ic {
    width: 28px;
    height: 28px;
}
.au-stage--signup .au-chip-a {
    left: 4%;
    bottom: 236px;
}
.au-stage--signup .au-chip-b {
    left: auto;
    right: 4%;
    bottom: 120px;
}
@media (max-width: 1360px) {
    .au-stage--signup .au-chip-a {
        bottom: 262px;
        left: 3%;
    }
    .au-stage--signup .au-chip-b {
        bottom: 34px;
        right: 3%;
    }
}
.au-chip-ic {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    flex: none;
}
.au-chip-ic svg {
    width: 16px;
    height: 16px;
}
.au-chip-a .au-chip-ic {
    background: var(--bp-green-soft);
    color: var(--bp-green-ink);
}
.au-chip-b .au-chip-ic {
    background: var(--bp-ink);
    color: var(--bp-lime);
}
.au-chip-txt b {
    display: block;
    font-weight: 500;
}
.au-chip-txt em {
    display: block;
    font-style: normal;
    color: var(--bp-ink-4);
}
.au-chip-a .au-chip-txt em {
    color: var(--bp-green-ink);
    font-weight: 500;
}
.au-chip-b .au-chip-txt em {
    color: rgba(11, 42, 51, 0.7);
}
.au-num-enter-active,
.au-num-leave-active {
    transition:
        transform 0.35s var(--bp-ease),
        opacity 0.25s ease;
}
.au-num-enter-from {
    opacity: 0;
    transform: translateY(8px);
}
.au-num-leave-to {
    opacity: 0;
    transform: translateY(-8px);
}

/* Telas baixas: no cadastro, o painel mostra só as etapas (o celular cobriria a lista). */
@media (max-height: 880px) {
    .au-stage--signup {
        display: none;
    }
    .au--signup .au-panel {
        justify-content: flex-start;
    }
    .au--signup .au-steps {
        margin-top: 44px;
        gap: 22px;
    }
}
@media (max-height: 760px) {
    .au-stage {
        min-height: 300px;
    }
    .au-steps {
        gap: 12px;
        margin-top: 22px;
    }
}
</style>
