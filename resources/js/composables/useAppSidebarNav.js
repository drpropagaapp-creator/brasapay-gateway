import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard,
    CircleDollarSign,
    Wallet,
    Package,
    Users,
    BarChart3,
    Puzzle,
    Cable,
    Settings,
    Plug,
    Wrench,
    FileCode,
    Box,
    Mail,
    CodeXml,
    Store,
    TicketPercent,
    GraduationCap,
    UserPlus,
    Handshake,
    Gift,
    Truck,
    Zap,
    Activity,
    Code2,
    MailCheck,
    Contact,
    Lightbulb,
    Terminal,
    LibraryBig,
    Globe,
    Sparkles,
    MonitorPlay,
    Repeat,
    Send,
    FlaskConical,
    ShieldAlert,
    HeartPulse,
    HeartHandshake,
} from 'lucide-vue-next';
import { useI18n } from '@/composables/useI18n';

const iconMap = {
    Puzzle,
    Plug,
    Wrench,
    Settings,
    FileCode,
    Box,
    LayoutDashboard,
    Package,
    Users,
    BarChart3,
    Mail,
    CodeXml,
    Code2,
};

/** Hover only no desktop — no mobile o primeiro toque vira hover e compete com a navegação. */
export const panelNavPrefetch = 'hover';

export function navPrefetch(isMobile) {
    return isMobile ? false : panelNavPrefetch;
}

export function useAppSidebarNav() {
    const page = usePage();
    const { t } = useI18n();

    const homeHref = computed(() => (page.props.customer_panel ? '/painel-cliente' : '/dashboard'));

    const appSettings = () => page.props.appSettings ?? {};
    const appName = () => appSettings().app_name || 'Infoprodutor';
    const hasLogoFull = () => !!(appSettings().app_logo || appSettings().app_logo_dark);
    const hasLogoIcon = () => !!(appSettings().app_logo_icon || appSettings().app_logo_icon_dark);

    const pluginNavItems = computed(() => {
        const raw = page.props.pluginNavItems ?? [];
        return raw.map((item) => ({
            name: item.name,
            href: item.href,
            icon: item.icon && iconMap[item.icon] ? iconMap[item.icon] : Puzzle,
        }));
    });

    const perms = computed(() => page.props.auth?.permissions ?? {});
    const canView = (key) => {
        const role = page.props.auth?.user?.role;
        if (role === 'admin' || role === 'infoprodutor') return true;
        return !!perms.value?.[key];
    };

    /**
     * Menu no estilo "poucos itens": cada item é uma página; alguns abrem uma lista logo abaixo.
     * Cada item continua respeitando as permissões da equipe e os itens escondidos pelo white-label.
     */
    const menuItems = computed(() => {
        if (page.props.customer_panel) {
            return [
                { name: t('customer.sidebar.purchases', 'Minhas compras'), href: '/painel-cliente', icon: Package },
                { name: t('customer.sidebar.marketplace', 'Marketplace'), href: '/painel-cliente/marketplace', icon: Store },
                { name: t('customer.sidebar.subscriptions', 'Minhas assinaturas'), href: '/painel-cliente/assinaturas', icon: Repeat },
            ];
        }
        const role = page.props.auth?.user?.role;
        const owner = role === 'admin' || role === 'infoprodutor';
        const api = canView('api_pagamentos.view') && page.props.api_pix_enabled_effective;
        const item = (name, href, icon, extra = {}) => ({ name, href, icon, ...extra });
        const hidden = Array.isArray(page.props.enterprise?.hidden_nav) ? page.props.enterprise.hidden_nav : [];
        const keep = (i) => i && (!i.href || !hidden.includes(i.href));

        /** Item com lista embaixo. Se a página do próprio item não pode ser vista, ele leva para o primeiro da lista. */
        const parent = (key, name, href, icon, children) => {
            const kids = children.filter(keep);
            const own = href && !hidden.includes(href) ? href : null;
            if (!own && !kids.length) return null;
            return { key, name, icon, href: own || kids[0].href, children: own ? kids : kids.slice(1) };
        };

        const items = [
            canView('dashboard.view') && item(t('sidebar.dashboard', 'Dashboard'), '/dashboard', LayoutDashboard),
            parent('produtos', t('sidebar.products_short', 'Produtos'), canView('produtos.view') ? '/produtos' : null, Package, canView('produtos.view') ? [
                item(t('sidebar.member_areas', 'Áreas de membros'), '/areas-de-membros', MonitorPlay),
                item(t('sidebar.students', 'Alunos'), '/produtos/alunos', GraduationCap),
                item(t('sidebar.coupons', 'Cupons'), '/produtos/cupons', TicketPercent),
                item(t('sidebar.library', 'Biblioteca de templates'), '/biblioteca', LibraryBig),
                page.props.physical_products_enabled_effective && item(t('sidebar.shipping', 'Taxas e frete'), '/frete', Truck),
                page.props.telegram_subscribers_menu_visible && item(t('sidebar.telegram_subscribers', 'Assinantes Telegram'), '/produtos/telegram/assinantes', Send),
                page.props.vakinha_enabled_effective && canView('vakinha.view') && item(t('sidebar.vakinha', 'Vakinhas'), '/vakinhas', HeartHandshake),
                page.props.pixgo_enabled_effective && canView('pixgo.view') && item(page.props.pixgo_sidebar_label || 'PixGO', '/pixgo', Zap),
            ] : []),
            canView('produtos.view') && item(t('sidebar.affiliate_showcase', 'Vitrine'), '/produtos/vitrine-afiliacao', Store),
            parent('vendas', t('sidebar.my_sales', 'Minhas vendas'), canView('vendas.view') ? '/vendas' : null, CircleDollarSign, [
                canView('vendas.view') && item(t('sidebar.crm', 'Clientes'), '/crm', Contact),
                canView('integracoes.view') && item(t('sidebar.recovery', 'Recuperação de vendas'), '/recuperacao', MailCheck),
                canView('relatorios.view') && item(t('sidebar.reports', 'Relatórios'), '/relatorios', BarChart3),
                canView('relatorios.view') && item(t('reports.infractions', 'Infrações'), '/relatorios/infracoes', ShieldAlert),
                canView('relatorios.view') && item(t('reports.account_health', 'Saúde da conta'), '/relatorios/saude', HeartPulse),
            ]),
            canView('vendas.view') && item(t('sales.tab_subscriptions', 'Assinaturas'), '/vendas/assinaturas', Repeat),
            parent('afiliados', t('sidebar.affiliates_menu', 'Afiliados'), canView('produtos.view') ? '/afiliados' : null, UserPlus, [
                canView('produtos.view') && item(t('sidebar.coproduction', 'Co-produção'), '/coproducao', Handshake),
            ]),
            canView('financeiro.view') && item(t('sidebar.finance', 'Financeiro'), '/financeiro', Wallet),
            parent('metricas', t('sidebar.metrics_short', 'Métricas'), null, Activity, [
                canView('metrics.view') && item(t('sidebar.metrics', 'Métricas e Tracking'), '/metricas', Activity),
                canView('relatorios.view') && item(t('sidebar.intelligence', 'Inteligência'), '/inteligencia', Lightbulb),
                canView('relatorios.view') && item(t('sidebar.assistant', 'Assistente'), '/assistente', Sparkles),
                canView('produtos.view') && item(t('sidebar.experiments', 'Testes A/B'), '/experimentos', FlaskConical),
            ]),
            parent('integracoes', t('sidebar.integrations', 'Integrações'), null, Cable, [
                canView('integracoes.view') && page.props.seller_integrations_any_visible !== false && item(t('sidebar.apps', 'Apps'), '/integracoes', Cable),
                ...(owner ? pluginNavItems.value : []),
                api && item('API PIX', '/aplicacoes-api', CodeXml, { badge: 'pix-in-out' }),
                api && item(t('sidebar.developers', 'Desenvolvedores'), '/desenvolvedores', Terminal),
                canView('vendas.view') && page.props.api_pix_enabled_effective && item(t('sidebar.api_transactions', 'Transações API'), '/transacoes-api', Code2),
            ]),
        ];

        return items.filter(keep);
    });

    /** Itens da conta: ficam no menu da foto (canto de cima), não no menu lateral. */
    const accountItems = computed(() => {
        if (page.props.customer_panel) return [];
        const role = page.props.auth?.user?.role;
        const hidden = Array.isArray(page.props.enterprise?.hidden_nav) ? page.props.enterprise.hidden_nav : [];
        return [
            (role === 'infoprodutor' || canView('equipe.manage')) && { name: t('sidebar.team', 'Equipe'), href: '/usuarios/equipe', icon: Users },
            page.props.enterprise?.active && { name: t('sidebar.enterprise', 'Marca e domínio'), href: '/marca-e-dominio', icon: Globe },
            page.props.referral_program?.enabled && { name: t('sidebar.referral', 'Indique e Ganhe'), href: '/indique-e-ganhe', icon: Gift },
        ].filter((i) => i && !hidden.includes(i.href));
    });

    /** Menu recolhido em ícones: só os itens principais + instalar app no mobile. */
    const navItems = computed(() => {
        const items = menuItems.value.map(({ children, ...rest }) => rest);
        if (!page.props.customer_panel) {
            items.push({ separator: true }, { pwaInstall: true });
        }

        return items;
    });

    function isActive(href) {
        const url = page.url.split('?')[0];
        if (href === '/painel-cliente') return url === '/painel-cliente';
        if (href === '/frete') return url === '/frete' || url.startsWith('/frete/');
        if (href === '/dashboard') return url === '/dashboard' || url === '/';
        if (href === '/vendas/assinaturas') {
            return url === '/vendas/assinaturas' || url.startsWith('/vendas/assinaturas/');
        }
        if (href === '/vendas') {
            if (url.startsWith('/vendas/assinaturas')) {
                return false;
            }
            return url === '/vendas' || url.startsWith('/vendas/');
        }
        if (href === '/transacoes-api') {
            return url === '/transacoes-api' || url.startsWith('/transacoes-api/');
        }
        if (href === '/produtos/vitrine-afiliacao') {
            return url === '/produtos/vitrine-afiliacao' || url.startsWith('/produtos/vitrine-afiliacao/');
        }
        if (href === '/produtos/cupons') {
            return url.startsWith('/produtos/cupons');
        }
        if (href === '/produtos/alunos') {
            return url.startsWith('/produtos/alunos');
        }
        if (href === '/produtos/telegram/assinantes') {
            return url === '/produtos/telegram/assinantes' || url.startsWith('/produtos/telegram/assinantes/');
        }
        if (href === '/afiliados') {
            return url === '/afiliados' || url.startsWith('/afiliados/');
        }
        if (href === '/coproducao') {
            return url === '/coproducao' || url.startsWith('/coproducao/') || url.startsWith('/produtos/coproducao');
        }
        if (href === '/produtos') {
            if (
                url.startsWith('/produtos/cupons') ||
                url.startsWith('/produtos/alunos') ||
                url.startsWith('/produtos/telegram/') ||
                url.startsWith('/produtos/coproducao') ||
                url.startsWith('/produtos/vitrine-afiliacao') ||
                url.startsWith('/produtos/afiliados') ||
                /\/painel-afiliado/.test(url)
            ) {
                return false;
            }
            return url === '/produtos' || url.startsWith('/produtos/');
        }
        if (href === '/relatorios') {
            return url === '/relatorios';
        }
        if (href === '/aplicacoes-api') {
            return url === '/aplicacoes-api' || url.startsWith('/aplicacoes-api/');
        }
        if (href === '/pixgo') {
            return url === '/pixgo' || url.startsWith('/pixgo/');
        }
        if (href === '/vakinhas') {
            return url === '/vakinhas' || url.startsWith('/vakinhas/');
        }
        return url === href || url.startsWith(href + '/');
    }

    return {
        page,
        homeHref,
        appSettings,
        appName,
        hasLogoFull,
        hasLogoIcon,
        navItems,
        menuItems,
        accountItems,
        isActive,
    };
}
