<script setup>
import LegalPageLayout from '@/Layouts/LegalPageLayout.vue';

defineOptions({ layout: LegalPageLayout });

defineProps({
    title: { type: String, default: 'Excluir sua conta' },
    app_name: { type: String, default: 'BrasaPay' },
    support_email: { type: String, default: '' },
});
</script>

<template>
    <div class="legal-document space-y-5 text-[0.9375rem] leading-relaxed text-[var(--text-secondary)]">
        <h1 class="mb-2 text-3xl font-medium tracking-tight text-[var(--text-primary)]">{{ title }}</h1>

        <p>
            Você pode pedir a exclusão da sua conta {{ app_name }} a qualquer momento, pelo app ou pelo painel na web.
        </p>

        <h2 class="pt-2 text-lg font-medium text-[var(--text-primary)]">Como pedir</h2>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Entre na sua conta (no app {{ app_name }} ou em {{ app_name.toLowerCase() }}.com.br).</li>
            <li>Abra <strong>Meu perfil</strong>.</li>
            <li>No fim da página, toque em <strong>Encerrar minha conta</strong> e confirme com a sua senha.</li>
        </ol>
        <p v-if="support_email">
            Sem acesso à conta? Escreva para
            <a :href="`mailto:${support_email}`" class="text-[var(--color-primary)]">{{ support_email }}</a>
            a partir do e-mail cadastrado, com o assunto "Excluir conta".
        </p>

        <h2 class="pt-2 text-lg font-medium text-[var(--text-primary)]">O que acontece depois</h2>
        <ul class="list-disc space-y-1 pl-5">
            <li>A equipe confere se há saldo a receber, saques em andamento ou disputas abertas, para você não perder dinheiro.</li>
            <li>Com tudo resolvido, a conta é excluída em até 15 dias e você deixa de ter acesso ao painel e ao app.</li>
            <li>Até a exclusão, você pode desistir pelo mesmo lugar (Meu perfil).</li>
        </ul>

        <h2 class="pt-2 text-lg font-medium text-[var(--text-primary)]">O que é apagado e o que fica guardado</h2>
        <ul class="list-disc space-y-1 pl-5">
            <li>São excluídos: seu acesso, seus dados de cadastro e os aparelhos cadastrados para notificações. Seus produtos saem do ar.</li>
            <li>
                Ficam guardados pelo prazo exigido em lei (obrigações fiscais, contábeis e de prevenção à fraude e à lavagem de
                dinheiro): registros de vendas, recebimentos, saques, notas fiscais e documentos de verificação da conta.
            </li>
        </ul>
    </div>
</template>
