<script setup>
import PnBanner from '@/components/paynext/PnBanner.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { ShieldAlert, X } from 'lucide-vue-next';

const page = usePage();

const kycStatus = computed(() => page.props.auth?.user?.kyc_status ?? null);
const kycOnboardingState = computed(() => page.props.auth?.user?.kyc_onboarding_state ?? null);

/** Aviso enquanto conta não estiver operacionalmente aprovada. */
const show = computed(() => Boolean(page.props.auth?.user?.needs_kyc_attention));

const message = computed(() => {
    if (kycOnboardingState.value === 'pending_basic_approval') {
        return 'Confirme seu e-mail para começar a vender.';
    }
    if (kycOnboardingState.value === 'kyc_for_withdrawal') {
        if (kycStatus.value === 'pending_review') {
            return 'Seus documentos estão em análise. Assim que forem aprovados, os saques são liberados.';
        }
        if (kycStatus.value === 'rejected') {
            return 'A verificação dos seus documentos não passou. Envie de novo para liberar os saques.';
        }
        return 'Você precisa enviar seus documentos para liberar os saques. É rápido: foto do documento e uma selfie.';
    }
    if (kycOnboardingState.value === 'awaiting_review' || kycStatus.value === 'pending_review') {
        return 'Seus documentos estão em análise. O painel completo, vendas e saques serão liberados após aprovação da plataforma.';
    }
    if (kycOnboardingState.value === 'needs_document_upgrade') {
        return 'Sua conta foi criada antes da verificação atual. Envie os documentos na aba Seus dados para liberar o saque depois da aprovação.';
    }
    if (kycStatus.value === 'rejected') {
        return 'Sua verificação precisa de ajustes. Reenvie os documentos na aba Seus dados (Financeiro).';
    }
    if (kycOnboardingState.value === 'pending_account') {
        return 'Sua conta ainda não foi aprovada pela plataforma. Envie os documentos ou aguarde a análise.';
    }
    return 'Complete a verificação de identidade (KYC) para acessar o painel do infoprodutor.';
});

const financeiroKycHref = '/financeiro?tab=seus-dados';

/**
 * Pop-up de boas-vindas pedindo os documentos (fundo borrado, botão e X).
 * Aparece uma vez por sessão; fechado, fica só a faixa no topo.
 */
const MODAL_KEY = 'bp_kyc_modal_dismissed';
const modalOpen = ref(false);

const needsAction = computed(() => {
    if (!show.value || kycStatus.value === 'pending_review') {
        return false;
    }
    return ['needs_upload', 'needs_document_upgrade', 'kyc_for_withdrawal', 'pending_account'].includes(kycOnboardingState.value)
        || kycStatus.value === 'rejected';
});

const modalTitle = computed(() =>
    kycStatus.value === 'rejected' ? 'Reenvie seus documentos' : 'Falta só enviar seus documentos'
);

function readDismissed() {
    try {
        return window.sessionStorage.getItem(MODAL_KEY) === '1';
    } catch {
        return false;
    }
}

function closeModal() {
    modalOpen.value = false;
    try {
        window.sessionStorage.setItem(MODAL_KEY, '1');
    } catch {
        /* sem sessionStorage: fecha só nesta tela */
    }
}

onMounted(() => {
    if (needsAction.value && !readDismissed()) {
        modalOpen.value = true;
    }
});
</script>

<template>
    <PnBanner v-if="show" tone="warning" :icon="ShieldAlert" :title="message">
        <template #actions>
            <Link :href="financeiroKycHref" class="pn-btn pn-btn--primary pn-btn--sm pn-keep-shape no-underline hover:no-underline">
                {{ kycStatus === 'pending_review' ? 'Ver status' : 'Enviar documentos' }}
            </Link>
        </template>
    </PnBanner>

    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="modalOpen"
                class="fixed inset-0 z-[9990] flex items-center justify-center bg-zinc-900/40 p-5 backdrop-blur-md"
                role="dialog"
                aria-modal="true"
                aria-labelledby="bp-kyc-modal-title"
                @click.self="closeModal"
            >
                <div class="relative w-full max-w-sm rounded-3xl bg-white p-6 text-center shadow-2xl dark:bg-zinc-900">
                    <button
                        type="button"
                        class="absolute right-3 top-3 inline-flex h-10 w-10 items-center justify-center rounded-full text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        aria-label="Fechar"
                        @click="closeModal"
                    >
                        <X class="h-5 w-5" />
                    </button>
                    <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                        <ShieldAlert class="h-7 w-7" />
                    </div>
                    <h2 id="bp-kyc-modal-title" class="text-lg font-semibold text-zinc-900 dark:text-white">{{ modalTitle }}</h2>
                    <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">{{ message }}</p>
                    <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">Você vai precisar de uma foto do seu documento e de uma selfie. Leva poucos minutos.</p>
                    <Link
                        :href="financeiroKycHref"
                        class="pn-btn pn-btn--primary pn-keep-shape mt-5 w-full justify-center no-underline hover:no-underline"
                        @click="closeModal"
                    >
                        Enviar documentos
                    </Link>
                    <button type="button" class="mt-3 w-full py-2 text-sm font-medium text-zinc-500 hover:text-zinc-700 dark:text-zinc-400" @click="closeModal">
                        Agora não
                    </button>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
