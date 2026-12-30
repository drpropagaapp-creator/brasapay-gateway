<?php

namespace App\Services\Mcp;

use App\Models\Coupon;
use App\Models\LandingPageVersion;
use App\Models\Product;
use App\Models\ProductOffer;
use App\Services\SellerActivityLogService;
use App\Support\CheckoutConfigUrlSanitizer;
use App\Support\DemoMode;
use App\Support\HtmlSanitizer;
use App\Support\Landing\LandingBlockSchema;
use App\Support\SafeUrl;
use Illuminate\Support\Facades\DB;

/**
 * Personalização do checkout, da landing page e da página de upsell pelo MCP: o mesmo que o
 * vendedor edita no Builder. Só chaves conhecidas entram; pagamento, gateways, pixels e entrega
 * ficam de fora, e tudo passa pelos mesmos sanitizadores do painel.
 */
class McpCheckoutService
{
    public const WRITE_TOOLS = [
        'checkout.upload_images',
        'checkout.update_config',
        'checkout.set_landing',
        'checkout.edit_landing_block',
        'checkout.set_upsell_page',
    ];

    private const TEMPLATES = ['original', 'focus', 'landing'];

    private const MAX_REVIEWS = 60;

    private const MAX_UPSELL_HTML = 300000;

    /** Roteiro de página de venda: sem ele, a IA entrega uma tabela de preços parada. */
    private const UPSELL_DESIGN = 'HTML da página inteira. Faça uma página de venda, não um cartão com preço. '
        .'Ordem: topo de tela cheia com foto forte, título que liga a compra feita à próxima etapa e botão que rola até a oferta; o problema em poucas linhas; o que a pessoa recebe, mostrado e não só dito; a oferta em destaque; como funciona; quem entrega; dúvidas; botão final. '
        .'Preço só depois do desejo, nunca no topo. Com várias opções, deixe a pessoa escolher num seletor e mostre um preço e um botão por vez. '
        .'Visual: cores da marca, uma fonte de título e uma de texto do Google Fonts, muito respiro, texto de 16px ou mais. '
        .'Movimento com CSS e <script> embutido: entrada do título, seções que surgem ao rolar (IntersectionObserver), brilho no botão, barra fixa com botão no celular; respeite prefers-reduced-motion e só esconda o que o script vai revelar. localStorage não funciona aqui. '
        .'Dados reais: data-upsell-price="0" recebe o preço cobrado da oferta 0; data-upsell-timer recebe o tempo real até o link expirar (não invente cronômetro nem escassez); no script, window.UPSELL traz { offers: [{ index, name, price, price_formatted }], expires_in }. '
        .'Edição pelo painel: o vendedor edita textos e imagens do HTML em campos, então escreva os textos no HTML e as fotos em <img>. Textos que o script monta vão em <script type="application/json" data-textos>{"Planos":[{"Nome":"..."}]}</script>, com chaves em português, e o script os lê dali. Elemento com data-excluido foi excluído pelo vendedor: mantenha assim. '
        .'Antes de salvar, mostre ao vendedor e confira em 375px de largura, sem rolagem lateral.';

    private const REAL_CONTENT = 'Use só depoimentos, nomes e números reais informados pelo vendedor; nunca invente.';

    /** Fontes aceitas (as mesmas de resources/js/lib/landingFonts.js); vazio usa a padrão. */
    private const FONTS = ['', 'Playfair Display', 'Cormorant Garamond', 'DM Serif Display', 'Lora', 'DM Sans', 'Montserrat', 'Poppins', 'Inter', 'Raleway', 'Oswald', 'Bebas Neue'];

    /** Cor que, enviada sozinha, já liga as cores próprias da seção. */
    private const COLOR_SWITCH = ['appearance' => ['primary_color'], 'timer' => ['background_color', 'text_color', 'time_color'], 'sales_notification' => ['background_color', 'text_color']];

    /** seção => campo => regra */
    private const SECTIONS = [
        'appearance' => [
            'custom_enabled' => ['bool'], 'background_color' => ['color'], 'primary_color' => ['color'], 'order_bump_color' => ['color'],
            'button_color' => ['color'], 'font' => ['enum', self::FONTS],
            'banners' => ['banners'], 'side_banners' => ['banners'],
        ],
        'summary' => ['previous_price' => ['price'], 'discount_text' => ['text', 120], 'show_description' => ['bool']],
        'timer' => [
            'enabled' => ['bool'], 'text' => ['text', 160], 'minutes' => ['int', 1, 999],
            'custom_enabled' => ['bool'], 'background_color' => ['color'], 'text_color' => ['color'], 'time_color' => ['color'],
            'font' => ['enum', self::FONTS], 'font_size' => ['enum', ['small', 'medium', 'large']], 'sticky' => ['bool'],
        ],
        'sales_notification' => [
            'enabled' => ['bool'], 'title' => ['text', 120], 'names' => ['multiline', 5000],
            'product_label' => ['text', 160], 'display_seconds' => ['int', 1, 60], 'interval_seconds' => ['int', 1, 600],
            'custom_enabled' => ['bool'], 'background_color' => ['color'], 'text_color' => ['color'],
        ],
        'customer_fields' => ['name' => ['bool'], 'cpf' => ['bool'], 'phone' => ['bool'], 'coupon' => ['bool']],
        'back_redirect' => ['enabled' => ['bool'], 'url' => ['url']],
        'seo' => ['title' => ['text', 200], 'description' => ['text', 500], 'og_image' => ['url'], 'favicon' => ['url']],
        'support_button' => [
            'enabled' => ['bool'], 'text' => ['text', 60], 'url' => ['url'], 'color' => ['color'],
            'icon' => ['enum', ['whatsapp', 'message-circle', 'headset', 'help-circle']],
            'position' => ['enum', ['bottom-right', 'bottom-left', 'top-right', 'top-left']],
        ],
        'exit_popup' => [
            'enabled' => ['bool'], 'title' => ['text', 200], 'description' => ['multiline', 600], 'image' => ['url'],
            'button_accept' => ['text', 80], 'button_decline' => ['text', 80], 'frequency_per_session' => ['int', 1, 10],
        ],
    ];

    /** Campos da landing por seções (modelo simples, sem blocos). */
    private const LANDING_FIELDS = [
        'headline' => ['text', 200], 'subheadline' => ['text', 500], 'cta_text' => ['text', 80],
        'hero_image' => ['url'], 'images' => ['urls'], 'benefits_title' => ['text', 120],
        'benefits' => ['multiline', 4000], 'custom_html' => ['raw', 30000], 'show_reviews' => ['bool'],
        'sections' => ['sections'],
    ];

    public function __construct(
        private readonly McpFileIntake $files,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function toolDefinitions(): array
    {
        $productId = ['type' => 'string', 'description' => 'ID do produto deste tenant.'];
        $string = ['type' => 'string'];
        $bool = ['type' => 'boolean'];
        $color = ['type' => 'string', 'description' => 'Cor hexadecimal, ex.: #22C55E'];
        $font = ['type' => 'string', 'enum' => self::FONTS, 'description' => 'Fonte; vazio usa a padrão.'];
        $imageUrl = ['type' => 'string', 'description' => 'URL da imagem. Suba antes com checkout.upload_images. Vazio remove.'];
        $banners = [
            'type' => 'array',
            'description' => 'Lista completa (substitui a atual).',
            'items' => [
                'type' => 'object',
                'properties' => ['image' => $imageUrl, 'link' => $string, 'open_in_new_tab' => $bool],
                'required' => ['image'],
            ],
        ];
        $reviews = [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'author' => $string,
                    'description' => ['type' => 'string', 'description' => 'Texto do depoimento.'],
                    'stars' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                    'photo' => ['type' => 'string', 'description' => 'URL da foto da pessoa.'],
                    'testimonial_image' => ['type' => 'string', 'description' => 'URL do print do depoimento.'],
                    'verified_badge' => ['type' => 'boolean', 'description' => 'Só quando a compra foi mesmo verificada.'],
                ],
                'required' => ['author'],
            ],
        ];
        $block = [
            'type' => 'object',
            'description' => 'Bloco {type, props, style}. Tipos e props em checkout.get_config (landing_block_types). '
                .'Para um visual próprio, use blocos html com css: animação só com CSS (@keyframes, animation-timeline: view()), sem script; botão que leva ao pagamento é <a href="#checkout-purchase-area">. '
                .'Fontes carregadas ao citar em font-family: Playfair Display, Cormorant Garamond, DM Serif Display, Lora, DM Sans, Montserrat, Poppins, Inter, Raleway, Oswald, Bebas Neue.',
            'properties' => [
                'id' => ['type' => 'string', 'description' => 'Mantenha o id de blocos que já existem.'],
                'type' => ['type' => 'string', 'enum' => LandingBlockSchema::types()],
                'props' => ['type' => 'object'],
                'style' => ['type' => 'object', 'description' => 'align, width (narrow|normal|wide|full|screen; screen vai de ponta a ponta da tela, sem margem), pad_y, bg, text, radius, font_scale, hide_mobile, hide_desktop.'],
            ],
        ];

        return [
            $this->tool('checkout.get_config', 'Mostra tudo o que dá para personalizar no checkout de um produto: modelo, cores, banners, cronômetro, depoimentos, pop-up, landing page (blocos) e página de upsell. Leia antes de alterar.', [
                'type' => 'object',
                'properties' => [
                    'product_id' => $productId,
                    'include_upsell_html' => ['type' => 'boolean', 'description' => 'Traz o HTML atual da página de upsell. Padrão: false.'],
                ],
                'required' => ['product_id'],
                'additionalProperties' => false,
            ]),
            $this->tool('checkout.upload_images', 'Guarda imagens no storage da plataforma e devolve as URLs para usar no checkout, na landing page e na página de upsell. Aceita anexos da conversa (images) ou links públicos https (image_urls). JPG, PNG, WebP ou GIF até 5 MB, 10 por vez.', [
                'type' => 'object',
                'properties' => [
                    'product_id' => $productId,
                    'images' => McpFileIntake::fileListSchema('Imagens anexadas na conversa.'),
                    'image_urls' => McpFileIntake::linkListSchema('Links públicos https das imagens.'),
                ],
                'required' => ['product_id'],
                'additionalProperties' => false,
            ], ['images']),
            $this->tool('checkout.update_config', 'Personaliza o checkout do produto e vai ao ar na hora: modelo, cores, banners, cronômetro, vídeo, depoimentos, notificação de venda, botão de suporte, pop-up de saída, SEO e campos do comprador. Envie só o que muda. '.self::REAL_CONTENT, [
                'type' => 'object',
                'properties' => [
                    'product_id' => $productId,
                    'template' => ['type' => 'string', 'enum' => self::TEMPLATES, 'description' => 'original (padrão), focus (coluna única) ou landing (página de vendas + checkout).'],
                    'appearance' => $this->object(['custom_enabled' => ['type' => 'boolean', 'description' => 'true aplica estas cores no checkout; false usa o visual padrão.'], 'background_color' => $color, 'primary_color' => $color, 'button_color' => $color, 'order_bump_color' => $color, 'font' => $font, 'banners' => $banners, 'side_banners' => $banners]),
                    'summary' => $this->object(['previous_price' => ['type' => ['number', 'null'], 'description' => 'Preço "de" riscado.'], 'discount_text' => $string, 'show_description' => $bool]),
                    'timer' => $this->object(['enabled' => $bool, 'text' => $string, 'minutes' => ['type' => 'integer'], 'custom_enabled' => ['type' => 'boolean', 'description' => 'true usa as cores abaixo; false acompanha as cores do checkout.'], 'background_color' => $color, 'text_color' => $color, 'time_color' => $color, 'font' => $font, 'font_size' => ['type' => 'string', 'enum' => ['small', 'medium', 'large']], 'sticky' => $bool]),
                    'youtube_url' => $string,
                    'youtube_position' => ['type' => 'string', 'enum' => ['top', 'bottom']],
                    'vturb_embed' => ['type' => 'string', 'description' => 'Código do player VTurb (converteai.net).'],
                    'video_iframe_url' => ['type' => 'string', 'description' => 'Player próprio de um endereço liberado.'],
                    'reviews' => ['description' => 'Depoimentos: lista completa (substitui a atual).'] + $reviews,
                    'add_reviews' => ['description' => 'Depoimentos para acrescentar aos atuais.'] + $reviews,
                    'sales_notification' => $this->object(['enabled' => $bool, 'title' => $string, 'names' => ['type' => 'string', 'description' => 'Nomes reais de compradores, um por linha.'], 'product_label' => $string, 'display_seconds' => ['type' => 'integer'], 'interval_seconds' => ['type' => 'integer'], 'custom_enabled' => $bool, 'background_color' => $color, 'text_color' => $color]),
                    'customer_fields' => $this->object(['name' => $bool, 'cpf' => $bool, 'phone' => $bool, 'coupon' => $bool]),
                    'support_button' => $this->object(['enabled' => $bool, 'text' => $string, 'url' => $string, 'color' => $color, 'icon' => ['type' => 'string', 'enum' => self::SECTIONS['support_button']['icon'][1]], 'position' => ['type' => 'string', 'enum' => self::SECTIONS['support_button']['position'][1]]]),
                    'exit_popup' => $this->object(['enabled' => $bool, 'title' => $string, 'description' => $string, 'image' => $imageUrl, 'button_accept' => $string, 'button_decline' => $string, 'coupon_code' => ['type' => 'string', 'description' => 'Cupom desta conta que vale para o produto. Vazio remove.'], 'frequency_per_session' => ['type' => 'integer']]),
                    'seo' => $this->object(['title' => $string, 'description' => $string, 'og_image' => $imageUrl, 'favicon' => $imageUrl]),
                    'back_redirect' => $this->object(['enabled' => $bool, 'url' => $string]),
                    'redirect_after_purchase' => ['type' => 'string', 'description' => 'Página para onde o comprador vai depois de pagar. Vazio usa a padrão.'],
                ],
                'required' => ['product_id'],
                'additionalProperties' => false,
            ]),
            $this->tool('checkout.set_landing', 'Monta a landing page do checkout (página de vendas com o pagamento junto). Com blocks, a página inteira é montada por blocos: hero, benefícios, depoimentos, FAQ, planos, garantia, bônus, galeria, vídeo, contador, HTML com CSS próprio. Inclua um bloco {"type":"checkout"} onde o pagamento deve aparecer. Vai ao ar na hora, a não ser com publish=false. A versão anterior fica guardada no Builder. '.self::REAL_CONTENT, [
                'type' => 'object',
                'properties' => [
                    'product_id' => $productId,
                    'publish' => ['type' => 'boolean', 'description' => 'Padrão true: troca o modelo do checkout para landing. false só salva o conteúdo.'],
                    'blocks' => ['type' => 'array', 'description' => 'Página completa, na ordem (substitui os blocos atuais).', 'items' => $block],
                    'mode' => ['type' => 'string', 'enum' => ['blocks', 'sections']],
                    'headline' => $string,
                    'subheadline' => $string,
                    'cta_text' => $string,
                    'hero_image' => $imageUrl,
                    'images' => ['type' => 'array', 'items' => $string],
                    'benefits_title' => $string,
                    'benefits' => ['type' => 'string', 'description' => 'Um benefício por linha.'],
                    'custom_html' => $string,
                    'show_reviews' => $bool,
                    'sections' => ['type' => 'array', 'description' => 'Ordem e visibilidade no modo sections: [{id, visible}].', 'items' => ['type' => 'object']],
                ],
                'required' => ['product_id'],
                'additionalProperties' => false,
            ]),
            $this->tool('checkout.edit_landing_block', 'Mexe em um bloco da landing sem reenviar a página toda: add, update, remove ou move. Em update, props e style enviados substituem só esses campos; append_items acrescenta itens à lista do bloco (ex.: mais um depoimento ou pergunta). '.self::REAL_CONTENT, [
                'type' => 'object',
                'properties' => [
                    'product_id' => $productId,
                    'action' => ['type' => 'string', 'enum' => ['add', 'update', 'remove', 'move']],
                    'block_id' => ['type' => 'string', 'description' => 'Obrigatório em update, remove e move.'],
                    'type' => ['type' => 'string', 'enum' => LandingBlockSchema::types()],
                    'props' => ['type' => 'object'],
                    'style' => ['type' => 'object'],
                    'append_items' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Posição na página, começando em 0. Sem ela, add entra no fim.'],
                ],
                'required' => ['product_id', 'action'],
                'additionalProperties' => false,
            ]),
            $this->tool('checkout.set_upsell_page', 'Cria a página de upsell do produto com design próprio (custom_html), no estilo landing page, ou ajusta a página padrão. A oferta e a ativação ficam em catalog.set_upsell. '
                .'custom_html: documento HTML completo com CSS dentro de <style>, responsivo para celular, imagens de checkout.upload_images. Fontes só do Google Fonts; scripts externos não carregam. '
                .'Obrigatório: um botão com data-upsell="aceitar" e outro com data-upsell="recusar" (com mais de uma oferta, data-upsell-offer="0", "1"...). '
                .'O preço mostrado na página tem de ser igual ao da oferta. '.self::REAL_CONTENT, [
                    'type' => 'object',
                    'properties' => [
                        'product_id' => $productId,
                        'custom_html' => ['type' => 'string', 'description' => self::UPSELL_DESIGN],
                        'replace_existing' => ['type' => 'boolean', 'description' => 'Confirme com o vendedor antes de usar: apaga a página personalizada atual.'],
                        'remove_custom_html' => ['type' => 'boolean', 'description' => 'Volta para a página padrão. Também exige replace_existing.'],
                        'headline' => $string,
                        'subheadline' => $string,
                        'body_text' => $string,
                        'hero_image' => $imageUrl,
                        'hero_video_url' => ['type' => 'string', 'description' => 'Link do YouTube.'],
                        'show_product_just_bought' => $bool,
                        'button_accept' => $string,
                        'button_decline' => $string,
                    ],
                    'required' => ['product_id'],
                    'additionalProperties' => false,
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function call(string $name, array $arguments, int $tenantId): array
    {
        if (in_array($name, self::WRITE_TOOLS, true) && DemoMode::isEnabled()) {
            throw new McpCatalogException('Escrita MCP bloqueada no modo demonstração.', 'demo');
        }

        return match ($name) {
            'checkout.get_config' => $this->getConfig($tenantId, $arguments),
            'checkout.upload_images' => $this->uploadImages($tenantId, $arguments),
            'checkout.update_config' => $this->updateConfig($tenantId, $arguments),
            'checkout.set_landing' => $this->setLanding($tenantId, $arguments),
            'checkout.edit_landing_block' => $this->editLandingBlock($tenantId, $arguments),
            'checkout.set_upsell_page' => $this->setUpsellPage($tenantId, $arguments),
            default => throw new McpCatalogException('Ferramenta indisponível neste servidor.', 'unknown_tool'),
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function getConfig(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $config = array_replace_recursive(Product::defaultCheckoutConfig(), $this->stored($product));

        $out = $this->summary($product);
        $out['template'] = $config['template'] ?? 'original';
        foreach (array_keys(self::SECTIONS) as $section) {
            $out[$section] = $config[$section] ?? [];
        }
        foreach (['youtube_url', 'youtube_position', 'vturb_embed', 'video_iframe_url', 'redirect_after_purchase', 'reviews', 'landing'] as $key) {
            $out[$key] = $config[$key] ?? null;
        }

        $upsell = is_array($config['upsell'] ?? null) ? $config['upsell'] : [];
        $page = is_array($upsell['page'] ?? null) ? $upsell['page'] : [];
        $html = is_string($page['custom_html'] ?? null) ? trim($page['custom_html']) : '';
        unset($page['custom_html']);
        $out['upsell'] = [
            'enabled' => (bool) ($upsell['enabled'] ?? false),
            'has_custom_page' => $html !== '',
            'page' => $page,
            'appearance' => $upsell['appearance'] ?? [],
            'offers' => $this->upsellOffers($product, $upsell),
        ];
        if (($raw['include_upsell_html'] ?? false) === true) {
            $out['upsell']['custom_html'] = $html;
        }
        $out['landing_block_types'] = LandingBlockSchema::describe();

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function uploadImages(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $refs = $this->files->references($raw['images'] ?? null, $raw['image_urls'] ?? null);
        if ($refs === []) {
            throw new McpCatalogException('Anexe pelo menos uma imagem ou informe um link em image_urls.', 'validation');
        }
        $stored = $this->files->storeImages($refs, 'checkout/'.$product->id, $tenantId, McpFileIntake::CHECKOUT_IMAGE_MAX_KB);

        return [
            'op' => 'upload_images',
            'product_id' => (string) $product->id,
            'images' => array_map(static fn (array $f): array => ['url' => $f['url'], 'name' => $f['name']], $stored),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function updateConfig(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $patch = [];
        foreach (self::SECTIONS as $section => $fields) {
            if (! array_key_exists($section, $raw)) {
                continue;
            }
            $input = $raw[$section];
            if (! is_array($input)) {
                throw new McpCatalogException($section.' precisa ser um objeto.', 'validation');
            }
            if ($section === 'exit_popup' && array_key_exists('coupon_code', $input)) {
                $patch[$section]['coupon_id'] = $this->couponId($product, (string) $input['coupon_code']);
                unset($input['coupon_code']);
            }
            $patch[$section] = array_merge($patch[$section] ?? [], $this->fields($fields, $input, $section));
            if (array_intersect(self::COLOR_SWITCH[$section] ?? [], array_keys($input)) !== []) {
                $patch[$section] += ['custom_enabled' => true];
            }
        }

        $scalars = $this->fields([
            'template' => ['enum', self::TEMPLATES],
            'youtube_url' => ['url'],
            'youtube_position' => ['enum', ['top', 'bottom']],
            'vturb_embed' => ['raw', 6000],
            'video_iframe_url' => ['raw', 6000],
        ], array_intersect_key($raw, array_flip(['template', 'youtube_url', 'youtube_position', 'vturb_embed', 'video_iframe_url'])), '');
        if (array_key_exists('redirect_after_purchase', $raw)) {
            $given = trim((string) $raw['redirect_after_purchase']);
            $scalars['redirect_after_purchase'] = $given === '' ? '' : (SafeUrl::normalizeCheckoutRedirect($given)
                ?? throw new McpCatalogException('redirect_after_purchase precisa ser um link https.', 'validation'));
        }

        $newReviews = array_key_exists('reviews', $raw) ? $this->reviews($raw['reviews']) : null;
        $extraReviews = $this->reviews($raw['add_reviews'] ?? []);
        if ($patch === [] && $scalars === [] && $newReviews === null && $extraReviews === []) {
            throw new McpCatalogException('Informe pelo menos um campo para alterar.', 'validation');
        }

        $changed = array_merge(array_keys($patch), array_keys($scalars), $newReviews !== null || $extraReviews !== [] ? ['reviews'] : []);
        $product = $this->save($product, 'update_config', function (array $config) use ($patch, $scalars, $newReviews, $extraReviews): array {
            $defaults = Product::defaultCheckoutConfig();
            foreach ($patch as $section => $values) {
                $current = is_array($config[$section] ?? null) ? $config[$section] : [];
                $config[$section] = array_replace($defaults[$section] ?? [], $current, $values);
            }
            $config = array_replace($config, $scalars);
            if ($newReviews !== null || $extraReviews !== []) {
                $current = is_array($config['reviews'] ?? null) ? array_values($config['reviews']) : [];
                $config['reviews'] = array_merge($newReviews ?? $current, $extraReviews);
                if (count($config['reviews']) > self::MAX_REVIEWS) {
                    throw new McpCatalogException('São no máximo '.self::MAX_REVIEWS.' depoimentos.', 'validation');
                }
            }

            return $config;
        }, function (array $config) use ($scalars): void {
            // Estes dois só aceitam players liberados; o sanitizador zera o resto em silêncio.
            foreach (['vturb_embed' => 'código do VTurb (converteai.net)', 'video_iframe_url' => 'endereço de player liberado'] as $key => $label) {
                if (($scalars[$key] ?? '') !== '' && ($config[$key] ?? '') === '') {
                    throw new McpCatalogException($key.' não foi aceito: use um '.$label.'.', 'validation');
                }
            }
        });

        return ['op' => 'update_config', 'alterado' => $changed] + $this->summary($product);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function setLanding(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $publish = ($raw['publish'] ?? true) !== false;
        $patch = $this->fields(self::LANDING_FIELDS, array_intersect_key($raw, self::LANDING_FIELDS), 'landing');
        if (array_key_exists('blocks', $raw)) {
            $patch['blocks'] = $this->blocks($raw['blocks']);
            $patch['mode'] = 'blocks';
        }
        if (array_key_exists('mode', $raw)) {
            $patch += $this->fields(['mode' => ['enum', ['blocks', 'sections']]], ['mode' => $raw['mode']], 'landing');
        }
        if ($patch === [] && ! array_key_exists('publish', $raw)) {
            throw new McpCatalogException('Informe os blocos ou os textos da landing.', 'validation');
        }

        $product = $this->save($product, 'set_landing', function (array $config) use ($patch, $publish): array {
            $config['landing'] = array_replace($this->landing($config), $patch);
            if (($config['landing']['mode'] ?? 'sections') === 'blocks' && empty($config['landing']['blocks'])) {
                throw new McpCatalogException('Envie os blocos da página em blocks.', 'validation');
            }
            if ($publish) {
                $config['template'] = 'landing';
            }

            return $config;
        });

        return ['op' => 'set_landing'] + $this->landingResult($product);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function editLandingBlock(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $action = (string) ($raw['action'] ?? '');
        if (! in_array($action, ['add', 'update', 'remove', 'move'], true)) {
            throw new McpCatalogException('action deve ser add, update, remove ou move.', 'validation');
        }

        $product = $this->save($product, 'edit_landing_block', function (array $config) use ($raw, $action): array {
            $landing = $this->landing($config);
            $blocks = is_array($landing['blocks'] ?? null) ? array_values($landing['blocks']) : [];
            if (($landing['mode'] ?? 'sections') !== 'blocks') {
                throw new McpCatalogException('Esta landing ainda não é montada por blocos. Use checkout.set_landing com blocks para criar a página.', 'validation');
            }
            $position = isset($raw['position']) ? max(0, (int) $raw['position']) : null;

            if ($action === 'add') {
                $new = $this->blocks([array_intersect_key($raw, array_flip(['type', 'props', 'style']))]);
                array_splice($blocks, $position ?? count($blocks), 0, $new);
            } else {
                $index = array_search((string) ($raw['block_id'] ?? ''), array_column($blocks, 'id'), true);
                if ($index === false) {
                    throw new McpCatalogException('Bloco não encontrado. Veja os ids em checkout.get_config.', 'not_found');
                }
                $block = $blocks[$index];
                if ($action === 'remove') {
                    array_splice($blocks, $index, 1);
                } elseif ($action === 'move') {
                    if ($position === null) {
                        throw new McpCatalogException('Informe position para mover o bloco.', 'validation');
                    }
                    array_splice($blocks, $index, 1);
                    array_splice($blocks, $position, 0, [$block]);
                } else {
                    foreach (['props', 'style'] as $part) {
                        if (is_array($raw[$part] ?? null)) {
                            $block[$part] = array_replace(is_array($block[$part] ?? null) ? $block[$part] : [], $raw[$part]);
                        }
                    }
                    if (is_array($raw['append_items'] ?? null) && $raw['append_items'] !== []) {
                        if (! array_key_exists('items', $block['props'] ?? [])) {
                            throw new McpCatalogException('Este bloco não tem lista de itens.', 'validation');
                        }
                        $block['props']['items'] = array_merge(array_values((array) $block['props']['items']), array_values($raw['append_items']));
                    }
                    $blocks[$index] = $this->blocks([$block])[0];
                }
            }

            $landing['blocks'] = $this->blocks($blocks);
            $config['landing'] = $landing;

            return $config;
        });

        return ['op' => 'edit_landing_block', 'action' => $action] + $this->landingResult($product);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function setUpsellPage(int $tenantId, array $raw): array
    {
        $product = $this->product($tenantId, $raw);
        $page = $this->fields([
            'headline' => ['text', 255], 'subheadline' => ['text', 255], 'body_text' => ['multiline', 5000],
            'hero_image' => ['url'], 'hero_video_url' => ['url'], 'show_product_just_bought' => ['bool'],
        ], array_intersect_key($raw, array_flip(['headline', 'subheadline', 'body_text', 'hero_image', 'hero_video_url', 'show_product_just_bought'])), 'upsell');
        $appearance = $this->fields([
            'button_accept' => ['text', 120], 'button_decline' => ['text', 120],
        ], array_intersect_key($raw, array_flip(['button_accept', 'button_decline'])), 'upsell');
        foreach (['headline' => 'title', 'subheadline' => 'subtitle'] as $from => $to) {
            if (array_key_exists($from, $page)) {
                $appearance[$to] = $page[$from];
            }
        }

        $warnings = [];
        if (($raw['remove_custom_html'] ?? false) === true) {
            $page['custom_html'] = null;
        } elseif (array_key_exists('custom_html', $raw)) {
            $page['custom_html'] = $this->upsellHtml($raw['custom_html'], $warnings);
        }
        if ($page === [] && $appearance === []) {
            throw new McpCatalogException('Informe custom_html ou algum texto da página.', 'validation');
        }

        $replace = ($raw['replace_existing'] ?? false) === true;
        $product = $this->save($product, 'set_upsell_page', function (array $config) use ($page, $appearance, $replace): array {
            $upsell = array_replace_recursive(
                Product::defaultCheckoutConfig()['upsell'],
                is_array($config['upsell'] ?? null) ? $config['upsell'] : []
            );
            $current = is_string($upsell['page']['custom_html'] ?? null) ? trim($upsell['page']['custom_html']) : '';
            if ($current !== '' && array_key_exists('custom_html', $page) && $page['custom_html'] !== $current && ! $replace) {
                throw new McpCatalogException(
                    'Este produto já tem uma página de upsell personalizada, e ela não fica guardada depois de trocada. Mostre a mudança ao vendedor, leia a atual com checkout.get_config (include_upsell_html) e, com o ok dele, repita com replace_existing=true.',
                    'needs_confirmation'
                );
            }
            $upsell['page'] = array_replace($upsell['page'], $page);
            $upsell['appearance'] = array_replace($upsell['appearance'], $appearance);
            $config['upsell'] = $upsell;

            return $config;
        }, null, SellerActivityLogService::PRODUCT_UPSELL_UPDATED);

        $upsell = $product->checkout_config['upsell'];
        $enabled = (bool) ($upsell['enabled'] ?? false);
        $offers = $this->upsellOffers($product, $upsell);
        if (! $enabled || $offers === []) {
            $warnings[] = 'A página foi salva, mas o upsell ainda não aparece para o comprador: escolha a oferta e ative com catalog.set_upsell.';
        }

        return [
            'op' => 'set_upsell_page',
            'product_id' => (string) $product->id,
            'upsell_ativo' => $enabled,
            'pagina_personalizada' => trim((string) ($upsell['page']['custom_html'] ?? '')) !== '',
            'ofertas' => $offers,
            'avisos' => $warnings,
            'sugestoes' => is_string($page['custom_html'] ?? null) ? $this->upsellSuggestions($page['custom_html']) : [],
        ];
    }

    /**
     * O que costuma separar uma página de venda de uma tabela de preços. Não impede de salvar.
     *
     * @return list<string>
     */
    private function upsellSuggestions(string $html): array
    {
        $out = [];
        if (! preg_match('/@keyframes|\btransition\s*:/i', $html)) {
            $out[] = 'A página não tem nenhum movimento. Anime a entrada do título e faça as seções surgirem ao rolar.';
        }
        if (! preg_match('/fonts\.googleapis\.com/i', $html)) {
            $out[] = 'A página usa fonte padrão do sistema. Escolha no Google Fonts uma fonte de título que combine com a marca.';
        }
        if (! preg_match('/<img\b|background(?:-image)?\s*:[^;}]*url\(/i', $html)) {
            $out[] = 'A página não tem imagem. Use uma foto forte no topo (checkout.upload_images).';
        }

        return $out;
    }

    /**
     * O HTML roda isolado no navegador do comprador (iframe sem acesso à sessão), por isso não é
     * sanitizado, igual ao painel. O que se exige aqui é que a página tenha as duas saídas.
     *
     * @param  list<string>  $warnings
     */
    private function upsellHtml(mixed $value, array &$warnings): string
    {
        $html = is_string($value) ? trim($value) : '';
        if ($html === '') {
            throw new McpCatalogException('custom_html está vazio. Para voltar à página padrão, use remove_custom_html.', 'validation');
        }
        if (mb_strlen($html) > self::MAX_UPSELL_HTML) {
            throw new McpCatalogException('A página passou de '.self::MAX_UPSELL_HTML.' caracteres. Use imagens por URL, não embutidas no HTML.', 'validation');
        }
        foreach (['aceitar|accept' => 'aceitar', 'recusar|decline' => 'recusar'] as $pattern => $label) {
            if (! preg_match('/\bdata-upsell\s*=\s*["\']?(?:'.$pattern.')\b/i', $html)) {
                throw new McpCatalogException('Falta um botão com data-upsell="'.$label.'". Sem ele o comprador fica preso na página.', 'validation');
            }
        }
        if (preg_match('/<script\b[^>]*\bsrc\s*=/i', $html)) {
            $warnings[] = 'Scripts externos não carregam nesta página; use só CSS e script dentro do próprio HTML.';
        }
        if (! preg_match('/<meta\b[^>]*viewport/i', $html)) {
            $warnings[] = 'Falta a meta viewport: sem ela a página pode ficar pequena no celular.';
        }

        return $html;
    }

    /**
     * Relê o produto com trava, aplica a mudança, passa pelo sanitizador do painel e grava.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @param  (callable(array<string, mixed>): void)|null  $verify
     */
    private function save(
        Product $product,
        string $op,
        callable $change,
        ?callable $verify = null,
        string $action = SellerActivityLogService::PRODUCT_CHECKOUT_UPDATED,
    ): Product {
        $product = DB::transaction(function () use ($product, $change, $verify): Product {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $stored = $this->stored($locked);
            $before = is_array($stored['landing'] ?? null) ? $stored['landing'] : null;

            $config = CheckoutConfigUrlSanitizer::sanitize($change($stored !== [] ? $stored : Product::defaultCheckoutConfig()));
            if ($verify !== null) {
                $verify($config);
            }

            $after = is_array($config['landing'] ?? null) ? $config['landing'] : null;
            // Página anterior à existência do histórico: guarda antes de trocar, para dar para voltar.
            if ($before !== null && $before !== $after && ! LandingPageVersion::query()
                ->where('product_id', (string) $locked->id)->where('scope', 'product')->exists()) {
                LandingPageVersion::recordIfChanged($locked, 'product', null, null, $before, null);
            }
            LandingPageVersion::recordIfChanged($locked, 'product', null, $before, $after, null);
            $locked->update(['checkout_config' => $config]);

            return $locked;
        });

        SellerActivityLogService::record(
            actor: null,
            action: $action,
            targetType: $product::class,
            targetId: $product->id,
            metadata: ['name' => $product->name, 'mcp' => $op],
            tenantId: (int) $product->tenant_id,
            source: 'mcp',
        );

        return $product;
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function fields(array $rules, array $input, string $section): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            $label = $section !== '' ? $section.'.'.$key : (string) $key;
            if (! isset($rules[$key])) {
                throw new McpCatalogException('Campo desconhecido: '.$label.'.', 'validation');
            }
            $out[$key] = $this->value($rules[$key], $value, $label);
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $rule
     */
    private function value(array $rule, mixed $value, string $label): mixed
    {
        $text = is_scalar($value) ? (string) $value : '';
        $invalid = static fn (string $why): McpCatalogException => new McpCatalogException($label.' '.$why, 'validation');

        return match ($rule[0]) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'text' => HtmlSanitizer::plainText($text, (int) $rule[1]),
            'multiline' => HtmlSanitizer::plainTextMultiline($text, (int) $rule[1]),
            'raw' => mb_strlen($text) <= (int) $rule[1] ? $text : throw $invalid('passou de '.$rule[1].' caracteres.'),
            'int' => is_numeric($value) && (int) $value >= $rule[1] && (int) $value <= $rule[2]
                ? (int) $value : throw $invalid('precisa ser um número de '.$rule[1].' a '.$rule[2].'.'),
            'price' => $value === null || $value === '' ? null
                : (is_numeric($value) && (float) $value >= 0 && (float) $value < 10000000 ? round((float) $value, 2) : throw $invalid('precisa ser um preço válido.')),
            'enum' => in_array($value, $rule[1], true) ? $value : throw $invalid('deve ser: '.implode(', ', $rule[1]).'.'),
            'color' => preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $text) ? $text : throw $invalid('precisa ser uma cor como #22C55E.'),
            'url' => $this->url($text, $label),
            'urls' => is_array($value)
                ? array_values(array_filter(array_map(fn ($v): string => $this->url(is_string($v) ? $v : '', $label), array_slice($value, 0, 30))))
                : throw $invalid('precisa ser uma lista de links.'),
            'banners' => $this->banners($value, $label),
            'sections' => is_array($value) ? array_values($value) : throw $invalid('precisa ser uma lista.'),
            default => throw $invalid('não é aceito.'),
        };
    }

    private function url(string $value, string $label): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        return SafeUrl::normalizeHttpUrl($value) ?? throw new McpCatalogException($label.' precisa ser um link http(s).', 'validation');
    }

    /**
     * @return list<array{image: string, link: string, open_in_new_tab: bool}>
     */
    private function banners(mixed $value, string $label): array
    {
        if (! is_array($value) || count($value) > 20) {
            throw new McpCatalogException($label.' precisa ser uma lista com até 20 imagens.', 'validation');
        }
        $out = [];
        foreach (array_values($value) as $row) {
            $row = is_array($row) ? $row : ['image' => $row];
            $image = $this->url(is_string($row['image'] ?? null) ? $row['image'] : '', $label);
            if ($image === '') {
                throw new McpCatalogException($label.': cada item precisa de image.', 'validation');
            }
            $out[] = [
                'image' => $image,
                'link' => $this->url(is_string($row['link'] ?? null) ? $row['link'] : '', $label),
                'open_in_new_tab' => (bool) ($row['open_in_new_tab'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reviews(mixed $value): array
    {
        if (! is_array($value) || count($value) > self::MAX_REVIEWS) {
            throw new McpCatalogException('reviews precisa ser uma lista com até '.self::MAX_REVIEWS.' depoimentos.', 'validation');
        }
        $out = [];
        foreach (array_values($value) as $row) {
            $author = HtmlSanitizer::plainText(is_array($row) && is_scalar($row['author'] ?? null) ? (string) $row['author'] : '', 120);
            if ($author === '') {
                throw new McpCatalogException('Cada depoimento precisa do nome da pessoa (author).', 'validation');
            }
            $out[] = [
                'photo' => $this->url(is_string($row['photo'] ?? null) ? $row['photo'] : '', 'reviews.photo'),
                'author' => $author,
                'description' => HtmlSanitizer::plainTextMultiline(is_scalar($row['description'] ?? null) ? (string) $row['description'] : '', 2000),
                'stars' => max(1, min(5, (int) ($row['stars'] ?? 5))),
                'verified_badge' => (bool) ($row['verified_badge'] ?? false),
                'testimonial_image' => $this->url(is_string($row['testimonial_image'] ?? null) ? $row['testimonial_image'] : '', 'reviews.testimonial_image'),
            ];
        }

        return $out;
    }

    /**
     * O schema ignora em silêncio o que não conhece; aqui o erro volta para a IA corrigir.
     *
     * @return list<array<string, mixed>>
     */
    private function blocks(mixed $value): array
    {
        if (! is_array($value) || $value === []) {
            throw new McpCatalogException('blocks precisa ter pelo menos um bloco.', 'validation');
        }
        if (count($value) > LandingBlockSchema::MAX_BLOCKS) {
            throw new McpCatalogException('São no máximo '.LandingBlockSchema::MAX_BLOCKS.' blocos por página.', 'validation');
        }
        $checkouts = 0;
        foreach ($value as $block) {
            $type = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : '';
            if (! in_array($type, LandingBlockSchema::types(), true)) {
                throw new McpCatalogException('Tipo de bloco desconhecido: "'.HtmlSanitizer::plainText($type, 40).'". Use: '.implode(', ', LandingBlockSchema::types()).'.', 'validation');
            }
            $checkouts += $type === 'checkout' ? 1 : 0;
            if (is_array($block['props']['items'] ?? null) && count($block['props']['items']) > LandingBlockSchema::MAX_ITEMS) {
                throw new McpCatalogException('Um bloco aceita no máximo '.LandingBlockSchema::MAX_ITEMS.' itens.', 'validation');
            }
        }
        if ($checkouts > 1) {
            throw new McpCatalogException('A página só pode ter um bloco checkout.', 'validation');
        }

        return LandingBlockSchema::sanitize($value);
    }

    private function couponId(Product $product, string $code): ?int
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $coupon = Coupon::query()->forTenant((int) $product->tenant_id)
            ->whereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower($code)])
            ->first();
        if ($coupon === null || ! $coupon->appliesToProduct($product)) {
            throw new McpCatalogException('Cupom não encontrado para este produto.', 'not_found');
        }

        return (int) $coupon->id;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function landing(array $config): array
    {
        return array_replace(
            Product::defaultCheckoutConfig()['landing'],
            is_array($config['landing'] ?? null) ? $config['landing'] : []
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function landingResult(Product $product): array
    {
        $config = $product->checkout_config;
        $landing = $config['landing'];

        return $this->summary($product) + [
            'no_ar' => ($config['template'] ?? 'original') === 'landing',
            'mode' => $landing['mode'] ?? 'sections',
            'blocks' => array_map(static fn (array $b): array => [
                'id' => $b['id'],
                'type' => $b['type'],
                'title' => $b['props']['title'] ?? $b['props']['text'] ?? null,
            ], is_array($landing['blocks'] ?? null) ? $landing['blocks'] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Product $product): array
    {
        $out = [
            'product_id' => (string) $product->id,
            'name' => $product->name,
            'checkout_url' => $product->checkout_slug ? url('/c/'.$product->checkout_slug) : null,
        ];
        $custom = ProductOffer::query()->where('product_id', $product->id)->get(['id', 'name', 'checkout_config'])
            ->filter(static fn (ProductOffer $o): bool => is_array($o->checkout_config) && $o->checkout_config !== [])
            ->pluck('name')->all();
        if ($custom !== []) {
            $out['ofertas_com_checkout_proprio'] = $custom;
            $out['aviso'] = 'Estas ofertas têm checkout próprio e só mudam pelo painel.';
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $upsell
     * @return list<array<string, mixed>>
     */
    private function upsellOffers(Product $product, array $upsell): array
    {
        $out = [];
        foreach (is_array($upsell['products'] ?? null) ? $upsell['products'] : [] as $index => $row) {
            $target = Product::query()->forTenant((int) $product->tenant_id)->whereKey((string) ($row['product_id'] ?? ''))->first();
            if ($target === null) {
                continue;
            }
            $offer = ! empty($row['product_offer_id'])
                ? ProductOffer::query()->where('product_id', $target->id)->whereKey((int) $row['product_offer_id'])->first()
                : null;
            $out[] = [
                'data_upsell_offer' => $index,
                'name' => ($row['title_override'] ?? null) ?: ($offer?->name ?? $target->name),
                'price' => (float) ($offer?->price ?? $target->price),
                'currency' => $offer?->currency ?? $target->currency ?? 'BRL',
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(Product $product): array
    {
        return is_array($product->checkout_config) ? $product->checkout_config : [];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function product(int $tenantId, array $raw): Product
    {
        $id = trim((string) ($raw['product_id'] ?? ''));
        if ($id === '') {
            throw new McpCatalogException('product_id é obrigatório.', 'validation');
        }

        return Product::query()->forTenant($tenantId)->whereKey($id)->first()
            ?? throw new McpCatalogException('Produto não encontrado neste catálogo.', 'not_found');
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $fileParams
     * @return array<string, mixed>
     */
    private function tool(string $name, string $description, array $schema, array $fileParams = []): array
    {
        $tool = ['name' => $name, 'description' => $description, 'inputSchema' => $schema];
        if ($fileParams !== []) {
            $tool['_meta'] = ['openai/fileParams' => $fileParams];
        }

        return $tool;
    }
}
