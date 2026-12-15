<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useForm, Link, usePage } from '@inertiajs/vue3';
import AuthPageShell from '@/components/auth/AuthPageShell.vue';
import { Mail } from 'lucide-vue-next';

const props = defineProps({
    email: { type: String, required: true },
    resend_available_in_seconds: { type: Number, default: 0 },
    resend_cooldown_seconds: { type: Number, default: 60 },
});

const page = usePage();

const resendForm = useForm({});
const countdown = ref(Math.max(0, Number(props.resend_available_in_seconds) || 0));
let countdownTimer = null;

const canResend = computed(() => countdown.value <= 0 && !resendForm.processing);

const resendButtonLabel = computed(() => {
    if (resendForm.processing) {
        return 'Enviando…';
    }
    if (countdown.value > 0) {
        return `Reenviar em ${countdown.value}s`;
    }
    return 'Reenviar e-mail de confirmação';
});

function startCountdown(seconds) {
    countdown.value = Math.max(0, Number(seconds) || 0);
    if (countdownTimer) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
    if (countdown.value <= 0) {
        return;
    }
    countdownTimer = setInterval(() => {
        if (countdown.value > 0) {
            countdown.value -= 1;
        }
        if (countdown.value <= 0 && countdownTimer) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }, 1000);
}

function submitResend() {
    if (!canResend.value) {
        return;
    }
    resendForm.post('/email/verificacao/reenviar', {
        preserveScroll: true,
        onSuccess: () => {
            startCountdown(props.resend_cooldown_seconds);
        },
    });
}

onMounted(() => {
    startCountdown(props.resend_available_in_seconds);
});

onBeforeUnmount(() => {
    if (countdownTimer) {
        clearInterval(countdownTimer);
    }
});

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
</script>

<template>
    <AuthPageShell
        title="Confirme seu e-mail."
        subtitle="Falta pouco: sua conta já foi criada. Agora é só confirmar o e-mail para liberar o acesso."
        variant="seller"
    >
        <div class="ve-card">
            <div class="ve-icon" aria-hidden="true">
                <i class="ve-ping"></i>
                <Mail class="h-7 w-7" />
            </div>
            <p class="ve-small">Enviamos um link de confirmação para</p>
            <p class="ve-email">{{ email }}</p>
            <ol class="ve-steps">
                <li><span>1</span><div>Abra a sua caixa de entrada (veja também o spam e as promoções).</div></li>
                <li><span>2</span><div>Clique no botão <b>Confirmar e-mail</b>.</div></li>
                <li><span>3</span><div>Pronto: você entra direto no seu painel.</div></li>
            </ol>
        </div>

        <p v-if="flashSuccess" class="bp-alert bp-alert--info mt-5" role="status">{{ flashSuccess }}</p>
        <p v-if="flashError" class="bp-alert mt-5" role="alert">{{ flashError }}</p>

        <form class="mt-6 flex flex-col gap-3" @submit.prevent="submitResend">
            <button type="submit" class="bp-btn bp-btn--ghost bp-btn--block" :disabled="!canResend">
                {{ resendButtonLabel }}
            </button>
            <p class="bp-hint text-center">
                Por segurança, aguarde {{ resend_cooldown_seconds }} segundos entre cada reenvio. Máximo de 5 pedidos por hora.
            </p>
        </form>

        <p class="mt-5 text-center text-sm text-[#4A6670]">
            E-mail errado?
            <Link href="/logout" method="post" as="button" class="bp-link">Sair e usar outro e-mail</Link>
        </p>
    </AuthPageShell>
</template>

<style scoped>
.ve-card {
    padding: 28px 24px 22px;
    border-radius: 28px;
    background: var(--bp-bg);
    border: 1px solid var(--bp-line);
    text-align: center;
}
.ve-icon {
    position: relative;
    width: 64px;
    height: 64px;
    margin: 0 auto 16px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--bp-teal);
    color: #fff;
    box-shadow: 0 14px 30px rgba(10, 113, 121, 0.3);
    animation: bp-float 5s ease-in-out infinite;
}
.ve-ping {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    border: 2px solid var(--bp-teal);
    animation: bp-pulse-ring 2.4s ease-out infinite;
}
.ve-small {
    margin: 0;
    font-size: 14px;
    color: var(--bp-ink-3);
}
.ve-email {
    margin: 4px 0 0;
    font-size: 17px;
    font-weight: 600;
    color: var(--bp-ink);
    word-break: break-all;
}
.ve-steps {
    list-style: none;
    margin: 20px 0 0;
    padding: 16px 0 0;
    border-top: 1px solid var(--bp-line);
    display: grid;
    gap: 10px;
    text-align: left;
    font-size: 14px;
    color: var(--bp-ink-3);
}
.ve-steps li {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}
.ve-steps span {
    flex: none;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 12px;
    font-weight: 600;
    background: #fff;
    color: var(--bp-teal);
    border: 1px solid var(--bp-line-2);
}
.ve-steps b {
    font-weight: 500;
    color: var(--bp-ink);
}
</style>
