<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import { MonitorPlay, Plus, PencilRuler, ExternalLink, Settings2, BookOpen, Users, PlayCircle, AlertTriangle } from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

/** Atalho para as áreas de membros do seller: abre direto no editor de conteúdo. */
const props = defineProps({
    areas: { type: Array, default: () => [] },
    can_create: { type: Boolean, default: false },
});

const num = (v) => new Intl.NumberFormat('pt-BR').format(Number(v) || 0);
const date = (iso) => (iso ? new Date(iso).toLocaleDateString('pt-BR') : '—');

/* Resumo do topo, somado das áreas que já vêm na página. */
const summary = computed(() => {
    const list = props.areas || [];
    const sum = (k) => list.reduce((acc, a) => acc + (Number(a[k]) || 0), 0);
    return [
        { key: 'areas', label: 'Áreas', value: num(list.length), hint: `${list.filter((a) => a.is_active).length} à venda`, icon: MonitorPlay, tone: 'text-[var(--color-primary)]' },
        { key: 'students', label: 'Alunos', value: num(sum('students')), hint: 'com acesso liberado', icon: Users, tone: 'text-sky-600 dark:text-sky-400' },
        { key: 'lessons', label: 'Aulas', value: num(sum('lessons')), hint: `${num(sum('modules'))} módulos`, icon: PlayCircle, tone: 'text-emerald-600 dark:text-emerald-400' },
        { key: 'empty', label: 'Sem aulas', value: num(list.filter((a) => !a.lessons).length), hint: 'precisam de conteúdo', icon: AlertTriangle, tone: 'text-amber-500' },
    ];
});
</script>

<template>
    <div class="space-y-4 sm:space-y-6">
        <div class="flex items-center justify-between gap-3 rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">Áreas de membros</h1>
                <p class="mt-1 hidden max-w-xl text-sm text-zinc-600 sm:block dark:text-zinc-400">Monte o conteúdo dos seus cursos: seções, módulos e aulas. Quem compra o produto ganha acesso automaticamente.</p>
            </div>
            <Link v-if="can_create" href="/produtos/create" class="pn-btn pn-btn--primary pn-btn--sm !w-auto shrink-0" data-testid="members-new">
                <Plus class="h-4 w-4" /> <span class="sm:hidden">Nova</span><span class="hidden sm:inline">Nova área de membros</span>
            </Link>
        </div>

        <div v-if="areas.length" class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4" data-testid="members-summary">
            <div v-for="s in summary" :key="s.key" class="flex flex-col gap-1 rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:p-4 dark:border-zinc-700 dark:bg-zinc-900/70">
                <span class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    <component :is="s.icon" class="h-4 w-4 shrink-0" :class="s.tone" aria-hidden="true" />
                    {{ s.label }}
                </span>
                <span class="text-xl font-semibold tabular-nums text-zinc-900 sm:text-2xl dark:text-white">{{ s.value }}</span>
                <span class="hidden text-[11px] text-zinc-500 sm:block dark:text-zinc-400">{{ s.hint }}</span>
            </div>
        </div>

        <div v-if="!areas.length" class="flex flex-col items-center gap-3 rounded-2xl border border-zinc-200 bg-white p-10 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900/60">
            <BookOpen class="h-9 w-9 text-zinc-400" />
            <p class="text-sm font-medium text-zinc-900 dark:text-white">Você ainda não tem área de membros.</p>
            <p class="max-w-md text-xs text-zinc-500 dark:text-zinc-400">Crie um produto do tipo "Área de membros" e depois monte as aulas aqui. Produtos com link externo ou entregáveis por e-mail não usam esta área.</p>
            <Link v-if="can_create" href="/produtos/create" class="pn-btn pn-btn--primary pn-btn--sm !w-auto"><Plus class="h-4 w-4" /> Criar área de membros</Link>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3">
            <article v-for="a in areas" :key="a.id" class="flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70" data-testid="members-card">
                <div class="relative aspect-[16/6] bg-zinc-100 sm:aspect-[16/7] dark:bg-zinc-800">
                    <img v-if="a.image_url" :src="a.image_url" :alt="a.name" class="h-full w-full object-cover" loading="lazy" />
                    <div v-else class="flex h-full items-center justify-center"><MonitorPlay class="h-10 w-10 text-zinc-400" /></div>
                    <span class="absolute left-3 top-3 rounded-full px-2.5 py-0.5 text-[11px] font-medium shadow-sm"
                        :class="a.is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/70 dark:text-emerald-200' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-200'">{{ a.is_active ? 'À venda' : 'Desativado' }}</span>
                </div>
                <div class="flex flex-1 flex-col gap-3 p-4 sm:gap-4 sm:p-5">
                    <div>
                        <h2 class="line-clamp-2 text-base font-semibold text-zinc-900 dark:text-white">{{ a.name }}</h2>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Atualizado em {{ date(a.updated_at) }}</p>
                    </div>
                    <dl class="grid grid-cols-4 divide-x divide-zinc-200 rounded-xl border border-zinc-200 text-center dark:divide-zinc-700 dark:border-zinc-700">
                        <div v-for="m in [['Seções', a.sections], ['Módulos', a.modules], ['Aulas', a.lessons], ['Alunos', a.students]]" :key="m[0]" class="px-1 py-2">
                            <dd class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-white">{{ num(m[1]) }}</dd>
                            <dt class="text-[10.5px] text-zinc-500 dark:text-zinc-400">{{ m[0] }}</dt>
                        </div>
                    </dl>
                    <p v-if="!a.lessons" class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                        <AlertTriangle class="h-3.5 w-3.5 shrink-0" /> Sem aulas ainda: quem comprar vai encontrar a área vazia.
                    </p>
                    <div class="mt-auto flex flex-wrap gap-2">
                        <a :href="`/produtos/${a.id}/member-builder`" class="pn-btn pn-btn--primary pn-btn--sm !w-auto flex-1 basis-full"><PencilRuler class="h-3.5 w-3.5" /> Editar conteúdo</a>
                        <a v-if="a.url" :href="a.url" target="_blank" rel="noopener" class="pn-btn pn-btn--secondary pn-btn--sm !w-auto flex-1"><ExternalLink class="h-3.5 w-3.5" /> Ver como aluno</a>
                        <Link :href="`/produtos/${a.id}/edit`" class="pn-btn pn-btn--ghost pn-btn--sm !w-auto flex-1"><Settings2 class="h-3.5 w-3.5" /> Produto</Link>
                    </div>
                </div>
            </article>
        </div>
    </div>
</template>
