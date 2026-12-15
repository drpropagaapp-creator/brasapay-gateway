<script setup>
import { Link } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';

defineOptions({ layout: LayoutInfoprodutor });

defineProps({
    platform_name: { type: String, default: 'plataforma' },
});

const sections = [
    {
        title: 'Deixe o formulário aberto',
        body: 'Esta orientação abre em outra janela de propósito. Volte para a disputa e escreva a defesa com esta página ao lado. O prazo da contestação continua correndo enquanto você reúne as provas.',
    },
    {
        title: 'Conte a venda em ordem',
        body: 'Comece pelo que aconteceu, sem pular etapas. Informe a data e o horário da compra, o nome do produto ou serviço, o valor e como o comprador confirmou o que estava pagando antes do Pix. Um relato em sequência é mais fácil de conferir do que um texto solto.',
    },
    {
        title: 'Anexe o que prova a entrega',
        body: 'A defesa precisa de documento, não só de explicação. Sirva termo aceito no checkout, e-mail ou mensagem de confirmação, registro de acesso à área de membros, ou comprovante de envio quando o produto for físico. Na própria disputa, gere também a prova de entrega em PDF.',
    },
    {
        title: 'Mostre o caminho de atendimento',
        body: 'Diga qual canal o comprador tinha para resolver a dúvida com você antes de abrir a contestação. Isso mostra que a venda tinha suporte e que o desacordo podia ser tratado direto, sem acusar a pessoa.',
    },
    {
        title: 'Escreva para quem vai analisar',
        body: 'Use frases curtas e um tom profissional. Não omita o passo da entrega e não use ofensa. Não existe um texto único que sirva para toda contestação: descreva esta venda, com as provas desta venda.',
    },
];
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Disputas MED</p>
            <h1 class="mt-1 text-2xl font-semibold text-zinc-900 dark:text-white">
                Como montar uma boa defesa na {{ platform_name }}
            </h1>
            <p class="mt-3 text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                A contestação pede que você mostre que a venda existiu, que o comprador sabia o que estava pagando e que o produto ou o acesso foi entregue.
                O texto e os anexos vão para a {{ platform_name }}. A equipe usa esse material, junto com o dossiê, para protocolar a defesa na adquirente.
            </p>
        </div>

        <ol class="space-y-4">
            <li
                v-for="(section, index) in sections"
                :key="section.title"
                class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900/60"
            >
                <h2 class="font-medium text-zinc-900 dark:text-white">
                    {{ index + 1 }}. {{ section.title }}
                </h2>
                <p class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ section.body }}</p>
            </li>
        </ol>

        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900/60">
            <h2 class="font-medium text-zinc-900 dark:text-white">O que a {{ platform_name }} faz com a sua defesa</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5 text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                <li>Você não envia a defesa direto ao banco nem à adquirente.</li>
                <li>A {{ platform_name }} lê o texto, os anexos e o dossiê e é quem protocola a contestação.</li>
                <li>O resultado continua na mesma disputa, para você acompanhar.</li>
            </ul>
            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-300">
                Uma boa defesa junta clareza da venda, prova da entrega, canal de atendimento e um texto objetivo. Sem resposta no prazo, a contestação tende a ser perdida.
            </p>
            <Link href="/vendas/disputas" class="mt-4 inline-flex text-sm font-medium text-[var(--color-primary)] hover:underline">
                Voltar para Disputas MED
            </Link>
        </section>
    </div>
</template>
