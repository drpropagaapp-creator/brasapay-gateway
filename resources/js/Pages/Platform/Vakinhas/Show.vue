<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LayoutPlatform from '@/Layouts/LayoutPlatform.vue';
import Button from '@/components/ui/Button.vue';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: LayoutPlatform });

const props = defineProps({
    campaign: { type: Object, required: true },
    report: { type: Object, required: true },
    donations: { type: Object, required: true },
});

const page = usePage();
const paginationLinks = computed(() => (Array.isArray(props.donations?.links) ? props.donations.links : []));
const descriptionIsHtml = computed(() => /<\/?[a-z][\s\S]*>/i.test(props.campaign.description || ''));

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('pt-BR');
}

function setStatus(next) {
    router.post(`/plataforma/vakinhas/${props.campaign.id}/status`, { status: next }, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <Link href="/plataforma/vakinhas" class="text-sm text-zinc-500 hover:underline">Voltar para Vakinhas</Link>
                <h1 class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-white">{{ campaign.title }}</h1>
                <p class="mt-1 text-sm text-zinc-500">{{ campaign.status_label }} · {{ campaign.seller_name }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a :href="`/plataforma/vakinhas/${campaign.id}/doadores.csv`">
                    <Button type="button" variant="secondary">Exportar doadores</Button>
                </a>
                <a :href="`/plataforma/vakinhas/${campaign.id}/relatorio.csv`">
                    <Button type="button">Exportar relatório</Button>
                </a>
            </div>
        </div>

        <p
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
        >
            {{ page.props.flash.success }}
        </p>

        <section class="grid gap-4 lg:grid-cols-3">
            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
                <img v-if="campaign.image_url" :src="campaign.image_url" :alt="campaign.title" class="max-h-72 w-full object-cover" />
                <div class="space-y-3 p-5">
                    <div v-if="descriptionIsHtml" class="prose prose-zinc max-w-none text-sm leading-relaxed dark:prose-invert" v-html="campaign.description" />
                    <p v-else class="whitespace-pre-wrap text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ campaign.description }}</p>
                    <a :href="campaign.public_url" target="_blank" rel="noopener noreferrer" class="text-sm text-[var(--color-primary)] hover:underline">{{ campaign.public_url }}</a>
                    <p class="text-xs text-zinc-500">
                        CPF do doador: {{ campaign.require_cpf ? 'obrigatório' : 'opcional' }}
                        <span v-if="campaign.ends_at"> · prazo {{ formatDate(campaign.ends_at) }}</span>
                    </p>
                </div>
            </div>
            <div class="space-y-4">
                <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <p class="text-xs uppercase tracking-wide text-zinc-500">Infoprodutor</p>
                    <Link v-if="campaign.seller_id" :href="`/plataforma/usuarios/${campaign.seller_id}`" class="mt-1 block font-medium hover:underline">
                        {{ campaign.seller_name }}
                    </Link>
                    <p class="text-sm text-zinc-500">{{ campaign.seller_email }}</p>
                    <p class="mt-2 text-xs text-zinc-500">{{ campaign.seller_enabled ? 'Vakinha liberada para o seller' : 'Vakinha bloqueada para o seller' }}</p>
                </div>
                <div class="flex flex-col gap-2">
                    <Button v-if="campaign.status !== 'paused'" type="button" variant="secondary" @click="setStatus('paused')">Pausar</Button>
                    <Button v-if="campaign.status !== 'active'" type="button" variant="secondary" @click="setStatus('active')">Reativar</Button>
                    <Button v-if="campaign.status !== 'closed'" type="button" variant="secondary" @click="setStatus('closed')">Encerrar</Button>
                </div>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Arrecadado</p>
                <p class="mt-2 text-2xl font-semibold">{{ formatBRL(report.raised_amount) }}</p>
                <p class="mt-1 text-xs text-zinc-500">
                    {{ report.paid_count }} paga(s)
                    <span v-if="campaign.goal_amount"> · meta {{ formatBRL(campaign.goal_amount) }}</span>
                </p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Doações não pagas</p>
                <p class="mt-2 text-2xl font-semibold">{{ formatBRL(report.pending_amount) }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ report.pending_count }} gerada(s) e ainda não paga(s)</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Efetividade</p>
                <p class="mt-2 text-2xl font-semibold">{{ report.effectiveness }}%</p>
                <p class="mt-1 text-xs text-zinc-500">{{ report.paid_count }} pagas de {{ report.generated_count }} geradas</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Reembolsos</p>
                <p class="mt-2 text-2xl font-semibold">{{ formatBRL(report.refunded_amount) }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ report.refunded_count }} · {{ report.unique_donors }} doador(es) único(s)</p>
            </div>
        </section>

        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Doadores</h2>
                <p class="text-sm text-zinc-500">{{ donations.total ?? 0 }} registro(s)</p>
            </div>
            <p v-if="!(donations.data || []).length" class="mt-3 text-sm text-zinc-500">Nenhuma doação ainda.</p>
            <div v-else class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase text-zinc-500">
                        <tr>
                            <th class="py-2 pr-4">Nome</th>
                            <th class="py-2 pr-4">E-mail</th>
                            <th class="py-2 pr-4">CPF</th>
                            <th class="py-2 pr-4">Valor</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Anônima</th>
                            <th class="py-2">Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in donations.data" :key="item.id" class="border-t border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-4">{{ item.name }}</td>
                            <td class="py-2 pr-4">{{ item.email || '—' }}</td>
                            <td class="py-2 pr-4">{{ item.cpf || '—' }}</td>
                            <td class="py-2 pr-4">{{ formatBRL(item.amount) }}</td>
                            <td class="py-2 pr-4">{{ item.status_label }}</td>
                            <td class="py-2 pr-4">{{ item.anonymous ? 'Sim' : 'Não' }}</td>
                            <td class="py-2">{{ formatDate(item.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="paginationLinks.length > 3" class="mt-4 flex flex-wrap gap-1">
                <Link
                    v-for="(link, index) in paginationLinks"
                    :key="index"
                    :href="link.url || '#'"
                    class="rounded-lg px-3 py-1.5 text-sm"
                    :class="link.active ? 'bg-[var(--color-primary)] text-white' : link.url ? 'text-zinc-600 hover:bg-zinc-100' : 'pointer-events-none text-zinc-300'"
                    v-text="htmlToText(link.label)"
                />
            </div>
        </section>
    </div>
</template>
