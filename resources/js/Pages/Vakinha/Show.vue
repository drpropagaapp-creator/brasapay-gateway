<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { usePlatformBranding } from '@/composables/usePlatformBranding';
import { copyTextToClipboard } from '@/lib/copyText';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: null });

const props = defineProps({
    campaign: { type: Object, required: true },
    recent_donations: { type: Array, default: () => [] },
    messages: { type: Object, default: () => ({ data: [], links: [], total: 0 }) },
    minimum_charge_brl: { type: Number, default: 0 },
    maximum_charge_brl: { type: Number, default: 0 },
});

const page = usePage();
const { branding, appName } = usePlatformBranding();
const donateOpen = ref(false);
const copied = ref(false);

const logoUrl = computed(() => branding.value?.app_logo || branding.value?.app_logo_icon || '');
const primary = computed(() => branding.value?.theme_primary || 'var(--color-primary, #0050fc)');

const form = useForm({
    amount: props.campaign.suggested_amounts?.[0] || 50,
    name: '',
    email: '',
    cpf: '',
    anonymous: false,
    message: '',
});

const messageList = computed(() => (Array.isArray(props.messages?.data) ? props.messages.data : []));
const messageLinks = computed(() => (Array.isArray(props.messages?.links) ? props.messages.links : []));

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function formatDate(value) {
    if (!value) return '';
    return new Date(value).toLocaleDateString('pt-BR');
}

function selectAmount(value) {
    form.amount = value;
}

function submit() {
    form.post(`/vakinha/${props.campaign.slug}/doar`);
}

function shareText() {
    return `Oi! Vi a Vakinha "${props.campaign.title}" e queria compartilhar. Qualquer ajuda faz diferença.\n\n${props.campaign.public_url}`;
}

function shareWhatsApp() {
    window.open(`https://wa.me/?text=${encodeURIComponent(shareText())}`, '_blank', 'noopener');
}

function shareFacebook() {
    window.open(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(props.campaign.public_url)}`, '_blank', 'noopener');
}

async function copyLink() {
    copied.value = await copyTextToClipboard(props.campaign.public_url);
    if (copied.value) setTimeout(() => { copied.value = false; }, 2000);
}

const descriptionIsHtml = computed(() => /<\/?[a-z][\s\S]*>/i.test(props.campaign.description || ''));
</script>

<template>
    <Head>
        <title>{{ campaign.title }}</title>
        <meta property="og:title" :content="campaign.title" />
        <meta v-if="campaign.image_url" property="og:image" :content="campaign.image_url" />
    </Head>
    <div class="min-h-screen bg-zinc-50 text-zinc-900">
        <header class="border-b border-zinc-200 bg-white">
            <div class="mx-auto flex h-16 max-w-5xl items-center justify-between px-4">
                <div class="flex items-center gap-3">
                    <img v-if="logoUrl" :src="logoUrl" :alt="appName" class="h-9 max-w-[180px] object-contain" />
                    <span v-else class="text-lg font-semibold">{{ appName }}</span>
                </div>
                <span class="text-sm text-zinc-500">Vakinha</span>
            </div>
        </header>

        <main class="mx-auto max-w-5xl space-y-6 px-4 py-8 pb-28 lg:pb-8">
        <div class="grid gap-6 lg:grid-cols-[1.4fr_0.8fr]">
            <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm">
                <img v-if="campaign.image_url" :src="campaign.image_url" :alt="campaign.title" class="max-h-[420px] w-full object-cover" />
                <div class="space-y-4 p-6">
                    <p class="text-sm text-zinc-500">Organizada por {{ campaign.organizer_name }} · {{ formatDate(campaign.created_at) }}</p>
                    <h1 class="text-2xl font-semibold leading-tight sm:text-3xl">{{ campaign.title }}</h1>
                    <div v-if="descriptionIsHtml" class="prose prose-zinc max-w-none text-sm leading-relaxed" v-html="campaign.description" />
                    <p v-else class="whitespace-pre-wrap text-sm leading-relaxed text-zinc-700">{{ campaign.description }}</p>
                </div>
            </section>

            <aside class="space-y-4">
                <div class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-zinc-500">Arrecadado</p>
                    <p class="mt-1 text-3xl font-semibold" :style="{ color: primary }">{{ formatBRL(campaign.raised_amount) }}</p>
                    <p v-if="campaign.goal_amount" class="mt-1 text-sm text-zinc-500">de {{ formatBRL(campaign.goal_amount) }}</p>
                    <div v-if="campaign.progress_percent != null" class="mt-3 h-2 overflow-hidden rounded-full bg-zinc-100">
                        <div class="h-full rounded-full" :style="{ width: `${campaign.progress_percent}%`, background: primary }" />
                    </div>
                    <p class="mt-3 text-sm text-zinc-500">{{ campaign.donations_count }} {{ campaign.donations_count === 1 ? 'doação' : 'doações' }}</p>
                    <p v-if="campaign.ends_at" class="mt-1 text-sm text-zinc-500">Prazo: {{ formatDate(campaign.ends_at) }}</p>
                    <p v-if="!campaign.can_donate" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        Esta Vakinha não está recebendo doações ({{ campaign.status_label }}).
                    </p>
                    <button
                        v-if="campaign.can_donate"
                        type="button"
                        class="mt-4 w-full rounded-xl px-4 py-3 text-sm font-semibold text-white"
                        :style="{ background: primary }"
                        @click="donateOpen = true"
                    >
                        Doar agora
                    </button>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button type="button" class="rounded-xl border border-zinc-200 px-3 py-2 text-sm" @click="shareWhatsApp">WhatsApp</button>
                        <button type="button" class="rounded-xl border border-zinc-200 px-3 py-2 text-sm" @click="copyLink">{{ copied ? 'Copiado' : 'Copiar link' }}</button>
                    </div>
                    <button type="button" class="mt-2 w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm" @click="shareFacebook">
                        Compartilhar no Facebook
                    </button>
                </div>

                <div class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
                    <h2 class="font-semibold">Apoiadores recentes</h2>
                    <p v-if="!recent_donations.length" class="mt-3 text-sm text-zinc-500">Seja a primeira pessoa a doar.</p>
                    <ul v-else class="mt-3 space-y-3">
                        <li v-for="(item, idx) in recent_donations" :key="idx" class="flex items-center justify-between text-sm">
                            <span>{{ item.name }}</span>
                            <span class="font-medium">{{ formatBRL(item.amount) }}</span>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>

        <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Mensagens</h2>
                <p class="text-sm text-zinc-500">{{ messages.total || 0 }}</p>
            </div>
            <p v-if="!messageList.length" class="mt-3 text-sm text-zinc-500">As mensagens de quem doar aparecem aqui depois do pagamento.</p>
            <ul v-else class="mt-4 space-y-4">
                <li v-for="item in messageList" :key="item.id" class="rounded-xl border border-zinc-100 p-4">
                    <div class="flex items-start justify-between gap-3 text-sm">
                        <p class="font-medium">{{ item.name }}</p>
                        <p class="shrink-0 text-zinc-500">{{ formatBRL(item.amount) }} · {{ formatDate(item.created_at) }}</p>
                    </div>
                    <p class="mt-2 whitespace-pre-wrap text-sm leading-relaxed text-zinc-700">{{ item.body }}</p>
                    <div v-if="item.reply" class="mt-3 rounded-xl bg-zinc-50 px-3 py-2">
                        <p class="text-xs font-medium text-zinc-500">{{ item.reply.author }} · organizador</p>
                        <p class="mt-1 whitespace-pre-wrap text-sm text-zinc-700">{{ item.reply.body }}</p>
                    </div>
                </li>
            </ul>
            <div v-if="messageLinks.length > 3" class="mt-4 flex flex-wrap gap-1">
                <Link
                    v-for="(link, index) in messageLinks"
                    :key="index"
                    :href="link.url || '#'"
                    class="rounded-lg px-3 py-1.5 text-sm"
                    :class="link.active ? 'text-white' : link.url ? 'text-zinc-600 hover:bg-zinc-100' : 'pointer-events-none text-zinc-300'"
                    :style="link.active ? { background: primary } : {}"
                    v-text="htmlToText(link.label)"
                />
            </div>
        </section>
        </main>

        <div
            v-if="campaign.can_donate"
            class="fixed inset-x-0 bottom-0 z-30 border-t border-zinc-200 bg-white/95 p-3 backdrop-blur lg:hidden"
        >
            <div class="mx-auto flex max-w-5xl items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-zinc-500">Arrecadado</p>
                    <p class="truncate text-sm font-semibold" :style="{ color: primary }">{{ formatBRL(campaign.raised_amount) }}</p>
                </div>
                <button
                    type="button"
                    class="rounded-xl px-4 py-3 text-sm font-semibold text-white"
                    :style="{ background: primary }"
                    @click="donateOpen = true"
                >
                    Doar agora
                </button>
            </div>
        </div>

        <div v-if="donateOpen" class="fixed inset-0 z-40 flex items-end justify-center bg-black/40 p-4 sm:items-center">
            <form class="max-h-[90vh] w-full max-w-md space-y-4 overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" @submit.prevent="submit">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold">Fazer uma doação</h2>
                    <button type="button" class="text-sm text-zinc-500" @click="donateOpen = false">Fechar</button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="value in campaign.suggested_amounts"
                        :key="value"
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-sm"
                        :class="Number(form.amount) === Number(value) ? 'border-transparent text-white' : 'border-zinc-200'"
                        :style="Number(form.amount) === Number(value) ? { background: primary } : {}"
                        @click="selectAmount(value)"
                    >
                        {{ formatBRL(value) }}
                    </button>
                </div>
                <div>
                    <label class="text-sm font-medium">Outro valor</label>
                    <input v-model="form.amount" type="number" min="0.01" step="0.01" required class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2" />
                    <p v-if="form.errors.amount" class="mt-1 text-sm text-red-600">{{ form.errors.amount }}</p>
                </div>
                <div>
                    <label class="text-sm font-medium">Nome</label>
                    <input v-model="form.name" required class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2" />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label class="text-sm font-medium">E-mail</label>
                    <input v-model="form.email" type="email" required class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2" />
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
                </div>
                <div v-if="campaign.require_cpf !== false">
                    <label class="text-sm font-medium">CPF</label>
                    <input v-model="form.cpf" required class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2" />
                    <p v-if="form.errors.cpf" class="mt-1 text-sm text-red-600">{{ form.errors.cpf }}</p>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.anonymous" type="checkbox" />
                    Aparecer como anônimo
                </label>
                <div>
                    <label class="text-sm font-medium">Mensagem (opcional)</label>
                    <textarea v-model="form.message" maxlength="280" rows="3" placeholder="Deixe um recado para quem acompanha esta Vakinha" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2" />
                    <p class="mt-1 text-xs text-zinc-500">{{ form.message.length }}/280</p>
                    <p v-if="form.errors.message" class="mt-1 text-sm text-red-600">{{ form.errors.message }}</p>
                </div>
                <p v-if="page.props.flash?.error" class="text-sm text-red-600">{{ page.props.flash.error }}</p>
                <button type="submit" class="w-full rounded-xl px-4 py-3 text-sm font-semibold text-white" :style="{ background: primary }" :disabled="form.processing">
                    Gerar PIX
                </button>
            </form>
        </div>
    </div>
</template>
