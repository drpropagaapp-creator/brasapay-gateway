<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { BadgeCheck, ChevronDown, HeartPulse, RefreshCw, ShieldAlert, Undo2 } from 'lucide-vue-next';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import { usePanelThemeClasses } from '@/composables/usePanelThemeClasses';

defineOptions({ layout: LayoutInfoprodutor });

const { pageClass } = usePanelThemeClasses();

const props = defineProps({
    calculated_at: { type: String, required: true },
    history: { type: Object, required: true },
    recent: { type: Object, required: true },
    recent_versus_history: { type: String, default: 'same' },
});

const howOpen = ref(true);
const refreshing = ref(false);

const levelCopy = {
    healthy: {
        title: 'Sua conta está saudável.',
        tone: 'text-emerald-600 dark:text-emerald-400',
        ring: '#22c55e',
        badge: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    },
    risk: {
        title: 'Sua conta está em risco.',
        tone: 'text-amber-600 dark:text-amber-400',
        ring: '#f59e0b',
        badge: 'bg-amber-500/15 text-amber-800 dark:text-amber-200',
    },
    critical: {
        title: 'Sua conta está crítica.',
        tone: 'text-rose-600 dark:text-rose-400',
        ring: '#f43f5e',
        badge: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    },
};

const historyLevel = computed(() => levelCopy[props.history.level] ?? levelCopy.critical);
const circumference = 2 * Math.PI * 46;
const dashOffset = computed(() => circumference * (1 - Math.min(100, Math.max(0, props.history.score)) / 100));

const cutSentence = computed(() => {
    const gap = props.history.score - 60;
    if (gap > 0) {
        return `Você está ${gap} ${gap === 1 ? 'ponto' : 'pontos'} acima do corte de Saudável (60).`;
    }
    if (gap === 0) {
        return 'Você está no corte de Saudável (60).';
    }
    const below = Math.abs(gap);
    return `Você está ${below} ${below === 1 ? 'ponto' : 'pontos'} abaixo do corte de Saudável (60).`;
});

const recentSentence = computed(() => {
    const relation = {
        same: 'no mesmo nível do histórico',
        above: 'acima do nível do histórico',
        below: 'abaixo do nível do histórico',
    }[props.recent_versus_history] ?? 'no mesmo nível do histórico';
    return `Últimos 60 dias: ${props.recent.score}/100 · ${relation}.`;
});

const calculatedLabel = computed(() => {
    const date = new Date(props.calculated_at);
    if (Number.isNaN(date.getTime())) {
        return 'Atualiza a cada 4 horas.';
    }
    const day = date.toLocaleDateString('pt-BR');
    const time = date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    return `Calculado em ${day} às ${time} · atualiza a cada 4 horas.`;
});

const medNarrative = computed(() => {
    if (props.recent.med.disputes === 0 && props.history.med.disputes === 0) {
        return 'Nenhuma contestação nos últimos 60 dias · nenhuma desde o início da conta.';
    }
    if (props.recent.med.disputes === 0) {
        return 'Nenhuma contestação nos últimos 60 dias.';
    }
    const count = props.recent.med.disputes;
    return `${count} ${count === 1 ? 'contestação' : 'contestações'} nos últimos 60 dias.`;
});

const indicators = computed(() => [
    {
        key: 'med',
        icon: ShieldAlert,
        title: 'MED (contestações de Pix)',
        description: 'De cada 100 vendas Pix pagas, quantas receberam contestação.',
        narrative: medNarrative.value,
        limit: 'Até 1,5% não perde pontos; acima de 8% a nota vai a zero.',
        history: props.history.med,
        recent: props.recent.med,
    },
    {
        key: 'returns',
        icon: Undo2,
        title: 'Devoluções por MED',
        description: 'Das contestações recebidas, quantas terminaram com o dinheiro devolvido ao comprador.',
        narrative: props.history.returns.disputes === 0
            ? 'Nenhuma contestação recebida para medir devolução.'
            : `${props.history.returns.lost} de ${props.history.returns.disputes} contestações devolveram o valor.`,
        limit: 'Até 6% não perde pontos; reduz a nota em até 25%.',
        history: props.history.returns,
        recent: props.recent.returns,
    },
    {
        key: 'conversion',
        icon: BadgeCheck,
        title: 'Conversão',
        description: 'De cada 100 Pix gerados, quantos foram pagos.',
        narrative: props.history.conversion.generated === 0
            ? 'Nenhum Pix gerado ainda. Este indicador não tira pontos.'
            : `${props.history.conversion.paid} pagos de ${props.history.conversion.generated} Pix gerados.`,
        limit: '60% ou mais não perde pontos; reduz a nota em até 20%.',
        history: props.history.conversion,
        recent: props.recent.conversion,
    },
]);

const outside = computed(() => indicators.value.filter((item) => !item.history.within_limit));

function formatPercent(value) {
    return `${Number(value || 0).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}%`;
}

function refresh() {
    refreshing.value = true;
    router.get('/relatorios/saude', { refresh: 1 }, {
        preserveScroll: true,
        onFinish: () => {
            refreshing.value = false;
        },
    });
}

const results = [
    {
        level: 'healthy',
        title: 'Conta saudável',
        range: 'Nota 60 a 100',
        text: 'Está redondo, segue o jogo.',
        dot: 'bg-emerald-500',
    },
    {
        level: 'risk',
        title: 'Risco',
        range: 'Nota 40 a 59',
        text: 'Queremos entrar junto: nosso time olha sua operação com você e monta um plano para subir a nota.',
        dot: 'bg-amber-500',
    },
    {
        level: 'critical',
        title: 'Crítico',
        range: 'Nota 0 a 39',
        text: 'Fale com a gente hoje. Quanto antes olharmos junto, mais rápido você volta para o verde.',
        dot: 'bg-rose-500',
    },
];
</script>

<template>
    <div :class="pageClass">
        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-950 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h1 class="text-lg font-semibold text-zinc-900 dark:text-white">Saúde da conta</h1>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        Sua nota de 0 a 100, calculada sobre o histórico completo da conta.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-zinc-200 text-zinc-500 transition hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-900"
                    aria-label="Atualizar nota"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw class="h-4 w-4" :class="refreshing ? 'animate-spin' : ''" aria-hidden="true" />
                </button>
            </div>

            <div class="mt-6 flex flex-col gap-6 lg:flex-row lg:items-center">
                <div class="flex items-center gap-4">
                    <div class="relative h-28 w-28 shrink-0">
                        <svg viewBox="0 0 120 120" class="h-full w-full" aria-hidden="true">
                            <circle cx="60" cy="60" r="46" fill="none" stroke="currentColor" stroke-width="10" class="text-zinc-200 dark:text-zinc-800" />
                            <circle
                                cx="60"
                                cy="60"
                                r="46"
                                fill="none"
                                :stroke="historyLevel.ring"
                                stroke-width="10"
                                stroke-linecap="round"
                                :stroke-dasharray="circumference"
                                :stroke-dashoffset="dashOffset"
                                transform="rotate(-90 60 60)"
                            />
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ history.score }}</span>
                            <span class="text-xs text-zinc-500">/100</span>
                        </div>
                    </div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Nota da conta</p>
                </div>

                <div class="min-w-0 flex-1">
                    <p class="text-xl font-semibold" :class="historyLevel.tone">{{ historyLevel.title }}</p>
                    <div class="relative mt-4">
                        <div class="flex justify-between text-[11px] font-semibold uppercase tracking-wide text-zinc-500">
                            <span>Crítico</span>
                            <span>Risco</span>
                            <span>Saudável</span>
                        </div>
                        <div class="relative mt-2 h-2 overflow-visible rounded-full bg-gradient-to-r from-rose-500 via-amber-400 to-emerald-500">
                            <span
                                class="absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-zinc-900 shadow dark:border-zinc-950 dark:bg-white"
                                :style="{ left: `${history.score}%` }"
                            />
                        </div>
                    </div>
                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300">{{ cutSentence }}</p>
                    <div
                        class="mt-3 rounded-xl border px-4 py-3 text-sm"
                        :class="history.all_within_limit
                            ? 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-100'
                            : 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100'"
                    >
                        <p class="font-medium">
                            {{ history.all_within_limit ? 'Nenhum indicador fora do limite.' : `${outside.length} ${outside.length === 1 ? 'indicador fora' : 'indicadores fora'} do limite.` }}
                        </p>
                        <p class="mt-0.5 text-sm opacity-90">
                            {{ history.all_within_limit ? 'É só manter o ritmo.' : outside.map((item) => item.title).join(' · ') }}
                        </p>
                    </div>
                    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ recentSentence }}</p>
                </div>
            </div>
            <p class="mt-4 text-xs text-zinc-500">{{ calculatedLabel }}</p>
        </section>

        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-950 sm:p-6">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Seus indicadores</h2>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Cada indicador tem um limite. Enquanto você estiver dentro dele, não perde pontos.
            </p>
            <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                <article v-for="item in indicators" :key="item.key" class="py-4 first:pt-2">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 gap-3">
                            <component :is="item.icon" class="mt-0.5 h-5 w-5 shrink-0 text-zinc-500" aria-hidden="true" />
                            <div class="min-w-0">
                                <h3 class="font-medium text-zinc-900 dark:text-white">{{ item.title }}</h3>
                                <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ item.description }}</p>
                            </div>
                        </div>
                        <span
                            class="rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-wide"
                            :class="item.history.within_limit
                                ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                : 'bg-rose-500/15 text-rose-700 dark:text-rose-300'"
                        >
                            {{ item.history.within_limit ? 'Dentro do limite' : 'Fora do limite' }}
                        </span>
                    </div>
                    <p class="mt-3 text-sm text-zinc-700 dark:text-zinc-300">{{ item.narrative }}</p>
                    <div class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                        <p>
                            <span class="text-zinc-500">Histórico completo</span>
                            <span class="ml-2 font-semibold tabular-nums" :class="item.history.within_limit ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                {{ formatPercent(item.history.rate) }}
                            </span>
                        </p>
                        <p>
                            <span class="text-zinc-500">Últimos 60 dias</span>
                            <span class="ml-2 font-semibold tabular-nums" :class="item.recent.within_limit ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                {{ formatPercent(item.recent.rate) }}
                            </span>
                        </p>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500">{{ item.limit }}</p>
                </article>
            </div>
        </section>

        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-950 sm:p-6">
            <button type="button" class="flex w-full items-center justify-between gap-3 text-left" @click="howOpen = !howOpen">
                <span>
                    <span class="flex items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                        <HeartPulse class="h-4 w-4" aria-hidden="true" />
                        Como é calculada a saúde da sua conta
                    </span>
                    <span class="mt-1 block text-sm text-zinc-500">As duas notas usam o mesmo cálculo — só muda o período analisado.</span>
                </span>
                <span class="inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-zinc-500">
                    {{ howOpen ? 'Minimizar' : 'Expandir' }}
                    <ChevronDown class="h-4 w-4 transition" :class="howOpen ? 'rotate-180' : ''" aria-hidden="true" />
                </span>
            </button>

            <div v-show="howOpen" class="mt-5 space-y-4">
                <p class="text-sm text-zinc-700 dark:text-zinc-300">
                    Sua conta começa com 100 pontos. Três coisas podem derrubar essa nota:
                </p>
                <div class="grid gap-3 lg:grid-cols-3">
                    <article class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                        <p class="text-xs font-semibold uppercase tracking-wide text-rose-600 dark:text-rose-400">1 · MED (contestações de Pix)</p>
                        <p class="mt-1 text-xs font-medium text-zinc-500">É o que mais pesa</p>
                        <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">De cada 100 vendas pagas, quantas receberam contestação.</p>
                        <ul class="mt-3 space-y-1 text-sm">
                            <li class="text-emerald-700 dark:text-emerald-300">Até 1,5% — não perde nada</li>
                            <li class="text-amber-700 dark:text-amber-300">Entre 1,5% e 8% — perde pontos aos poucos</li>
                            <li class="text-rose-700 dark:text-rose-300">Acima de 8% — nota vai a zero</li>
                        </ul>
                    </article>
                    <article class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-600 dark:text-amber-400">2 · Devoluções por MED</p>
                        <p class="mt-1 text-xs font-medium text-zinc-500">Reduz sua nota em até 25%</p>
                        <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">Das contestações que você recebeu, quantas terminaram com o dinheiro devolvido ao comprador.</p>
                        <ul class="mt-3 space-y-1 text-sm">
                            <li class="text-emerald-700 dark:text-emerald-300">Até 6% — não perde nada</li>
                            <li class="text-amber-700 dark:text-amber-300">Entre 6% e 30% — perde aos poucos</li>
                            <li class="text-rose-700 dark:text-rose-300">Acima de 30% — perde os 25 pontos</li>
                        </ul>
                    </article>
                    <article class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-600 dark:text-emerald-400">3 · Conversão</p>
                        <p class="mt-1 text-xs font-medium text-zinc-500">Reduz sua nota em até 20%</p>
                        <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">De cada 100 Pix gerados, quantos foram pagos.</p>
                        <ul class="mt-3 space-y-1 text-sm">
                            <li class="text-emerald-700 dark:text-emerald-300">60% ou mais — não perde nada</li>
                            <li class="text-amber-700 dark:text-amber-300">Abaixo disso — perde aos poucos, até 20 pontos em 0%</li>
                        </ul>
                    </article>
                </div>

                <div>
                    <p class="text-sm font-medium text-zinc-900 dark:text-white">Resultado</p>
                    <div class="mt-3 grid gap-3 lg:grid-cols-3">
                        <article
                            v-for="result in results"
                            :key="result.level"
                            class="rounded-xl border p-4"
                            :class="history.level === result.level
                                ? 'border-zinc-900 bg-zinc-50 dark:border-white dark:bg-zinc-900'
                                : 'border-zinc-200 dark:border-zinc-800'"
                        >
                            <p class="flex items-center gap-2 font-medium text-zinc-900 dark:text-white">
                                <span class="h-2.5 w-2.5 rounded-full" :class="result.dot" />
                                {{ result.title }}
                            </p>
                            <p class="mt-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ result.range }}</p>
                            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">{{ result.text }}</p>
                        </article>
                    </div>
                </div>
                <p class="text-xs text-zinc-500">
                    Você vê duas notas: uma do histórico completo da conta e outra só dos últimos 60 dias.
                </p>
            </div>
        </section>
    </div>
</template>
