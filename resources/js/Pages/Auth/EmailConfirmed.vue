<script setup>
import { Link } from '@inertiajs/vue3';
import AuthPageShell from '@/components/auth/AuthPageShell.vue';
import { CheckCircle2 } from 'lucide-vue-next';

/**
 * "E-mail confirmado" para quem abriu o link fora do app (sem o app instalado, ou o leitor de e-mail abriu no
 * navegador). Com o app instalado, o link já abre direto no app (Universal Links / App Links).
 */
defineProps({
    app_store_url: { type: String, default: '' },
    play_store_url: { type: String, default: '' },
});
</script>

<template>
    <AuthPageShell
        title="E-mail confirmado!"
        subtitle="Sua conta está pronta. Baixe o app da BrasaPay para acompanhar suas vendas pelo celular."
        variant="seller"
    >
        <div class="ec-card">
            <div class="ec-icon" aria-hidden="true">
                <CheckCircle2 class="h-8 w-8" />
            </div>
            <p class="ec-title">Tudo certo com o seu e-mail.</p>
            <p class="ec-text">Abra o app e entre com o seu e-mail e senha. O próximo passo é enviar seus documentos.</p>

            <div class="ec-stores">
                <a v-if="app_store_url" :href="app_store_url" class="bp-btn bp-btn--primary bp-btn--block" rel="noopener">
                    Baixar na App Store (iPhone)
                </a>
                <a v-if="play_store_url" :href="play_store_url" class="bp-btn bp-btn--primary bp-btn--block" rel="noopener">
                    Baixar no Google Play (Android)
                </a>
            </div>
        </div>

        <p class="mt-6 text-center text-sm text-[#4A6670]">
            Já tem o app? Abra o app da BrasaPay e entre com o seu e-mail e senha.
        </p>
        <p class="mt-3 text-center text-sm text-[#4A6670]">
            Prefere o computador?
            <Link href="/login" class="bp-link">Entrar pelo navegador</Link>
        </p>
    </AuthPageShell>
</template>

<style scoped>
.ec-card {
    padding: 28px 24px 24px;
    border-radius: 28px;
    background: var(--bp-bg);
    border: 1px solid var(--bp-line);
    text-align: center;
}
.ec-icon {
    width: 64px;
    height: 64px;
    margin: 0 auto 16px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--bp-teal);
    color: #fff;
    box-shadow: 0 14px 30px rgba(10, 113, 121, 0.3);
}
.ec-title {
    font-weight: 600;
    color: var(--bp-ink, #0b2a33);
}
.ec-text {
    margin-top: 6px;
    font-size: 0.9rem;
    color: #4a6670;
}
.ec-stores {
    margin-top: 20px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
</style>
