<script setup>
import { ref, computed } from 'vue';
import { useForm, Link, usePage, router } from '@inertiajs/vue3';
import { Eye, EyeOff, UserCog, Store, Mail, Lock, ArrowRight } from 'lucide-vue-next';
import Button from '@/components/ui/Button.vue';
import AuthPageShell from '@/components/auth/AuthPageShell.vue';
import LegalFooterLinks from '@/components/legal/LegalFooterLinks.vue';
import AuthTurnstileField from '@/components/auth/AuthTurnstileField.vue';
import { useAuthFormStyles } from '@/composables/useAuthFormStyles';

const showPassword = ref(false);
const page = usePage();
const flashError = computed(() => page.props.flash?.error ?? null);
const sessionExpired = computed(() => {
    if (typeof window === 'undefined') return false;
    return new URLSearchParams(window.location.search).get('expired') === '1';
});
const demoMode = computed(() => page.props.demo_mode ?? {});

const {
    primary,
    inputClass,
    labelClass,
    linkClass,
    mutedTextClass,
    alertErrorClass,
    submitButtonClass,
    checkboxClass,
    demoDividerClass,
} = useAuthFormStyles();

const props = defineProps({
    login_turnstile: { type: Object, default: () => ({ enabled: false, site_key: '' }) },
});

const turnstileToken = ref('');
const turnstileActive = computed(
    () => Boolean(props.login_turnstile?.enabled && props.login_turnstile?.site_key)
);

const pageTitle = computed(() => 'Bem-vindo de volta.');
const pageSubtitle = computed(() => 'Entre para acompanhar suas vendas, seu saldo e seus saques.');

const form = useForm({
    email: '',
    password: '',
    remember: false,
    turnstile_token: '',
});

function submit() {
    if (turnstileActive.value && !turnstileToken.value) {
        form.setError('turnstile_token', 'Aguarde a verificação de segurança ou recarregue a página.');
        return;
    }
    form.turnstile_token = turnstileToken.value;
    form.transform((data) => ({
        ...data,
        turnstile_token: turnstileToken.value || data.turnstile_token || '',
    })).post('/login', {
        onFinish: () => form.reset('password'),
    });
}

const demoBusy = ref(false);

function loginDemo(role) {
    demoBusy.value = true;
    router.post(role === 'admin' ? '/demo/login/admin' : '/demo/login/seller', {}, {
        onFinish: () => { demoBusy.value = false; },
    });
}
</script>

<template>
    <AuthPageShell
        :title="pageTitle"
        :subtitle="pageSubtitle"
        variant="seller"
        :top-link="page.props.allow_new_infoproducers !== false ? { text: 'Ainda não tem conta?', label: 'Criar conta', href: '/cadastro' } : null"
    >
        <p v-if="flashError" :class="[alertErrorClass, 'mb-5']" role="alert">
            {{ flashError }}
        </p>
        <p v-else-if="sessionExpired" :class="[alertErrorClass, 'mb-5']" role="alert">
            Sessão expirada. Tente entrar novamente.
        </p>

        <form class="flex flex-col gap-[18px]" @submit.prevent="submit">
            <div>
                <label for="email" :class="labelClass">E-mail</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    required
                    :class="inputClass"
                    placeholder="voce@seunegocio.com.br"
                />
                <p v-if="form.errors.email" class="bp-error">{{ form.errors.email }}</p>
            </div>
            <div>
                <label for="password" :class="labelClass">Senha</label>
                <div class="bp-field-pw">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="current-password"
                        required
                        class="bp-input bp-input--pw"
                        placeholder="Sua senha"
                    />
                    <button
                        type="button"
                        class="bp-pw-toggle"
                        :aria-label="showPassword ? 'Ocultar senha' : 'Mostrar senha'"
                        @click="showPassword = !showPassword"
                    >
                        {{ showPassword ? 'Ocultar' : 'Mostrar' }}
                    </button>
                </div>
                <p v-if="form.errors.password" class="bp-error">{{ form.errors.password }}</p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <label for="remember" class="inline-flex cursor-pointer items-center gap-2 text-[#4A6670]">
                    <input id="remember" v-model="form.remember" type="checkbox" :class="checkboxClass" />
                    Manter conectado
                </label>
                <Link href="/esqueci-senha" :class="linkClass">Esqueci minha senha</Link>
            </div>

            <AuthTurnstileField
                :config="login_turnstile"
                v-model="turnstileToken"
                :error="form.errors.turnstile_token"
            />

            <button
                type="submit"
                :class="submitButtonClass"
                :disabled="form.processing || (turnstileActive && !turnstileToken)"
            >
                {{ form.processing ? 'Entrando…' : (turnstileActive && !turnstileToken ? 'Aguardando verificação…' : 'Entrar no painel') }}
                <ArrowRight v-if="!form.processing && !(turnstileActive && !turnstileToken)" class="bp-arrow h-[18px] w-[18px]" />
            </button>
        </form>

        <div class="mt-6 flex items-center gap-3 text-[13px] text-[#6B858C]">
            <span class="h-px flex-1 bg-[#E3ECEC]" />
            ou
            <span class="h-px flex-1 bg-[#E3ECEC]" />
        </div>

        <div class="mt-5 flex items-center gap-3 rounded-[18px] bg-[#F4F8F8] px-4 py-3.5 text-[13px] leading-normal text-[#4A6670]">
            <span class="inline-flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[#E6F3F1] text-[#0A7179]">
                <Lock class="h-[18px] w-[18px]" />
            </span>
            <span><b class="font-medium text-[#0B2A33]">Conta protegida.</b> Ative a verificação em duas etapas no painel para mais segurança.</span>
        </div>

        <div
            v-if="demoMode.enabled"
            class="mt-8 space-y-3 border-t pt-6"
            :class="demoDividerClass"
        >
            <p class="text-center text-xs font-medium uppercase tracking-wide text-[#6B858C]">Demonstração</p>
            <p class="text-center text-xs text-[#6B858C]">Ambiente somente leitura — explore sem alterar dados reais.</p>
            <Button
                type="button"
                variant="outline"
                class="w-full"
                :disabled="demoBusy || !demoMode.admin_label"
                @click="loginDemo('admin')"
            >
                <UserCog class="mr-2 inline h-4 w-4" />
                Entrar como Admin
            </Button>
            <Button
                type="button"
                variant="outline"
                class="w-full"
                :disabled="demoBusy || !demoMode.seller_label"
                @click="loginDemo('seller')"
            >
                <Store class="mr-2 inline h-4 w-4" />
                Entrar como Infoprodutor
            </Button>
        </div>

        <template #footer>
            <LegalFooterLinks class="mt-2" />
        </template>
    </AuthPageShell>
</template>
