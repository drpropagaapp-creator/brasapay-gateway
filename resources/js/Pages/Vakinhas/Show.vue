<script setup>
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import { copyTextToClipboard } from '@/lib/copyText';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaign: { type: Object, required: true },
    report: { type: Object, required: true },
    donations: { type: Object, required: true },
    messages: { type: Object, default: () => ({ data: [], links: [], total: 0 }) },
});

const page = usePage();
const copied = ref(false);
const replyForm = useForm({ body: '' });
const replyingId = ref(null);
const drafts = reactive({});
const paginationLinks = computed(() => (Array.isArray(props.donations?.links) ? props.donations.links : []));
const messageList = computed(() => (Array.isArray(props.messages?.data) ? props.messages.data : []));
const messageLinks = computed(() => (Array.isArray(props.messages?.links) ? props.messages.links : []));
const activeTab = computed(() => {
    const query = String(page.url || '').split('?')[1] || '';
    return new URLSearchParams(query).get('aba') === 'mensagens' ? 'mensagens' : 'doadores';
});
const descriptionIsHtml = computed(() => /<\/?[a-z][\s\S]*>/i.test(props.campaign.description || ''));

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('pt-BR');
}

async function copyLink() {
    copied.value = await copyTextToClipboard(props.campaign.public_url);
    if (copied.value) setTimeout(() => { copied.value = false; }, 2000);
}

function setStatus(status) {
    router.post(`/vakinhas/${props.campaign.id}/status`, { status }, { preserveScroll: true });
}

function downloadFile(url) {
    window.location.href = url;
}

function openPublicPage() {
    window.open(props.campaign.public_url, '_blank', 'noopener,noreferrer');
}

function setTab(tab) {
    router.get(`/vakinhas/${props.campaign.id}`, tab === 'mensagens' ? { aba: 'mensagens' } : {}, { preserveScroll: true });
}

function sendReply(message) {
    replyingId.value = message.id;
    replyForm.body = drafts[message.id] || '';
    replyForm.post(`/vakinhas/${props.campaign.id}/mensagens/${message.id}/resposta`, {
        preserveScroll: true,
        onSuccess: () => {
            drafts[message.id] = '';
            replyForm.reset();
        },
    });
}

function removeMessage(message) {
    if (!window.confirm('Apagar esta mensagem da página pública?')) return;
    router.delete(`/vakinhas/${props.campaign.id}/mensagens/${message.id}`, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <AuroraPageHeader :title="campaign.title" :subtitle="campaign.status_label" />
            <div class="flex flex-wrap gap-2">
                <Button type="button" variant="secondary" @click="downloadFile(`/vakinhas/${campaign.id}/doadores.csv`)">Exportar doadores</Button>
                <Button type="button" @click="downloadFile(`/vakinhas/${campaign.id}/relatorio.csv`)">Exportar relatório</Button>
            </div>
        </div>

        <p
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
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
                <div class="flex flex-col gap-2">
                    <Button type="button" class="w-full" @click="router.visit(`/vakinhas/${campaign.id}/compartilhar`)">Compartilhar</Button>
                    <Button type="button" variant="secondary" @click="copyLink">{{ copied ? 'Link copiado' : 'Copiar link público' }}</Button>
                    <Button type="button" variant="secondary" class="w-full" @click="openPublicPage">Abrir página</Button>
                    <Button type="button" variant="secondary" class="w-full" @click="router.visit(`/vakinhas/${campaign.id}/editar`)">Editar</Button>
                    <Button v-if="campaign.status === 'active'" type="button" variant="secondary" @click="setStatus('paused')">Pausar</Button>
                    <Button v-if="campaign.status === 'paused'" type="button" variant="secondary" @click="setStatus('active')">Reativar</Button>
                    <Button v-if="campaign.status !== 'closed'" type="button" variant="secondary" @click="setStatus('closed')">Encerrar</Button>
                    <Link href="/vakinhas" class="text-center text-sm text-zinc-500 hover:underline">Voltar</Link>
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

        <div class="flex gap-2">
            <button
                type="button"
                class="rounded-xl px-4 py-2 text-sm font-medium"
                :class="activeTab === 'doadores'
                    ? 'bg-[var(--color-primary)] text-white'
                    : 'border border-zinc-200 bg-white text-zinc-700 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200'"
                @click="setTab('doadores')"
            >
                Doadores
            </button>
            <button
                type="button"
                class="rounded-xl px-4 py-2 text-sm font-medium"
                :class="activeTab === 'mensagens'
                    ? 'bg-[var(--color-primary)] text-white'
                    : 'border border-zinc-200 bg-white text-zinc-700 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200'"
                @click="setTab('mensagens')"
            >
                Mensagens recebidas
            </button>
        </div>

        <section v-if="activeTab === 'mensagens'" class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Mensagens recebidas</h2>
                <p class="text-sm text-zinc-500">{{ messages.total ?? 0 }} mensagem(ns)</p>
            </div>
            <p v-if="!messageList.length" class="mt-3 text-sm text-zinc-500">Nenhuma mensagem publicada ainda.</p>
            <ul v-else class="mt-4 space-y-4">
                <li v-for="item in messageList" :key="item.id" class="rounded-xl border border-zinc-100 p-4 dark:border-zinc-800">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-medium">{{ item.name }}</p>
                            <p class="text-xs text-zinc-500">
                                {{ formatBRL(item.amount) }} · {{ formatDate(item.created_at) }}
                                <span v-if="item.anonymous"> · anônima na página pública</span>
                            </p>
                        </div>
                        <Button type="button" variant="secondary" @click="removeMessage(item)">Apagar</Button>
                    </div>
                    <p class="mt-3 whitespace-pre-wrap text-sm">{{ item.body }}</p>
                    <div v-if="item.reply_body" class="mt-3 rounded-xl bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800">
                        <p class="text-xs font-medium text-zinc-500">Sua resposta · {{ formatDate(item.replied_at) }}</p>
                        <p class="mt-1 whitespace-pre-wrap">{{ item.reply_body }}</p>
                    </div>
                    <form v-else class="mt-3 space-y-2" @submit.prevent="sendReply(item)">
                        <textarea v-model="drafts[item.id]" maxlength="280" rows="3" placeholder="Agradeça como criador da Vakinha" class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950" />
                        <p v-if="replyingId === item.id && replyForm.errors.body" class="text-sm text-red-600">{{ replyForm.errors.body }}</p>
                        <Button type="submit" :disabled="replyForm.processing">Responder</Button>
                    </form>
                </li>
            </ul>
            <div v-if="messageLinks.length > 3" class="mt-4 flex flex-wrap gap-1">
                <Link
                    v-for="(link, index) in messageLinks"
                    :key="index"
                    :href="link.url || '#'"
                    class="rounded-lg px-3 py-1.5 text-sm"
                    :class="link.active ? 'bg-[var(--color-primary)] text-white' : link.url ? 'text-zinc-600 hover:bg-zinc-100' : 'pointer-events-none text-zinc-300'"
                    v-text="htmlToText(link.label)"
                />
            </div>
        </section>

        <section v-else class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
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
