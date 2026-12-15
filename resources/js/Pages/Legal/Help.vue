<script setup>
import LegalPageLayout from '@/Layouts/LegalPageLayout.vue';

defineOptions({ layout: LegalPageLayout });

defineProps({
    title: { type: String, default: 'Ajuda' },
    app_name: { type: String, default: 'BrasaPay' },
    support_email: { type: String, default: '' },
});

</script>

<template>
    <div class="legal-document space-y-5 text-[0.9375rem] leading-relaxed text-[var(--text-secondary)]">
        <h1 class="mb-2 text-3xl font-medium tracking-tight text-[var(--text-primary)]">{{ title }}</h1>

        <p>
            O {{ app_name }} é a plataforma de pagamentos para quem vende produtos digitais: no app você acompanha vendas,
            saldo e saques e recebe um aviso a cada venda aprovada.
        </p>

        <h2 class="pt-2 text-lg font-medium text-[var(--text-primary)]">Fale com a gente</h2>
        <ul class="list-disc space-y-1 pl-5">
            <li v-if="support_email">
                E-mail: <a :href="`mailto:${support_email}`" class="text-[var(--color-primary)]">{{ support_email }}</a>
            </li>
            <li>Dentro do painel: botão de suporte no canto da tela.</li>
        </ul>

        <h2 class="pt-2 text-lg font-medium text-[var(--text-primary)]">Perguntas comuns</h2>
        <p><strong>Não recebo o aviso de venda no celular.</strong> Confira se as notificações do app {{ app_name }} estão permitidas nas configurações do celular e, em Meu perfil, as preferências de notificação.</p>
        <p><strong>Esqueci a senha.</strong> Na tela de entrada, toque em "Esqueci minha senha".</p>
        <p>
            <strong>Quero excluir minha conta.</strong>
            Meu perfil → Encerrar minha conta. Veja os detalhes em <a href="/excluir-conta" class="text-[var(--color-primary)]">Excluir sua conta</a>.
        </p>

        <p class="pt-2 text-sm">
            <a href="/politica-privacidade" class="text-[var(--color-primary)]">Política de Privacidade</a>
            ·
            <a href="/termos-de-uso" class="text-[var(--color-primary)]">Termos de Uso</a>
        </p>
    </div>
</template>
