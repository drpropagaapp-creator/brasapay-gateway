# App da BrasaPay: Google Play e App Store

O app é uma casca nativa (Capacitor, mesmo modelo do app EVIA) que abre o painel do seller em produção:
`https://brasapay.com.br/dashboard`. Tudo o que o seller vê no painel web aparece no app na hora, sem enviar
versão nova às lojas. O app não vende nada: checkout e área de membros abrem no navegador do celular.

- Identificador nas duas lojas: `br.com.brasapay.app` (não muda depois do primeiro envio).
- Conta: a mesma conta Apple Developer e a mesma conta Google Play Console do app EVIA (Team ID `5BGK7Q9KNJ`).
- Versão: `mobile/version.json`. O número do build vem do GitHub Actions.

## O que já está pronto no código

- **Casca Android e iPhone** (`mobile/android`, `mobile/ios`): ícone, abertura escura com a marca, página "sem
  conexão", botão voltar do Android, sem backup da sessão, só iPhone em retrato.
- **Avisos de venda no celular** (push nativo): Android pelo Firebase (FCM); iPhone direto pela Apple (APNs, chave
  .p8). Os avisos que já existem no painel (venda aprovada, Pix e boleto gerados, campanhas) chegam no app. O app
  pede a permissão na primeira vez que o seller entra. Sair da conta desliga o aparelho.
- **Encerrar minha conta** em Meu perfil (exigência das duas lojas): vira um pedido; a equipe confere saldo, saques e
  disputas e conclui em Plataforma → Usuários (aparece a etiqueta "Pediu encerramento").
- **Páginas públicas**: `/excluir-conta` (link pedido pelo Google Play), `/ajuda` (URL de suporte da App Store),
  `/politica-privacidade` (já existia).
- **Links que abrem o app**: `/.well-known/assetlinks.json` e `/.well-known/apple-app-site-association`.
- **Compilação na nuvem** (GitHub Actions, sem precisar de Mac):
  - `App Android`: gera o APK de teste e, com a chave de envio, o pacote AAB do Google Play.
  - `App iPhone (TestFlight)`: compila, assina e envia ao TestFlight.
- **Admin**: Plataforma → App → Push → cartão "App nas lojas" (status do Android e do iPhone, aparelhos e a chave .p8).

## O que o dono faz (uma vez)

### Firebase (avisos no Android)
1. No Firebase Console, no projeto do push do painel (ou num projeto novo), adicionar um app **Android** com o pacote
   `br.com.brasapay.app` e baixar o `google-services.json`.
2. No GitHub do repositório: Settings → Secrets and variables → Actions → segredo `GOOGLE_SERVICES_JSON` com o
   conteúdo do arquivo.
3. Em Plataforma → App → Push → "App nas lojas": enviar a **service account JSON** do mesmo projeto Firebase.

### Apple
1. Certificates, IDs & Profiles → Identifiers: registrar `br.com.brasapay.app` (o fluxo do GitHub liga sozinho
   "Push Notifications" e "Associated Domains").
2. App Store Connect → Apps → novo app: BrasaPay, iOS, pt-BR, identificador `br.com.brasapay.app`.
3. Keys → nova chave com **Apple Push Notifications service (APNs)**: anotar o Key ID e baixar o .p8. Colar em
   Plataforma → App → Push → "App nas lojas" (Key ID, Team ID `5BGK7Q9KNJ` e o arquivo .p8).
4. Segredos do GitHub `ASC_KEY_ID`, `ASC_ISSUER_ID`, `ASC_PRIVATE_KEY`: a chave da App Store Connect API (pode ser a
   mesma usada no repositório do EVIA).

### Google Play
1. Criar a **chave de envio** (uma vez, no computador do dono):
   `keytool -genkeypair -v -keystore brasapay-envio.jks -alias brasapay -keyalg RSA -keysize 2048 -validity 10000`
   Guardar o arquivo e a senha em lugar seguro (sem ela não dá para atualizar o app).
2. Segredos do GitHub: `ANDROID_KEYSTORE_BASE64` (o .jks em base64), `ANDROID_KEYSTORE_PASSWORD`,
   `ANDROID_KEY_ALIAS` (`brasapay`), `ANDROID_KEY_PASSWORD`.
3. Play Console → Criar app: BrasaPay, app, gratuito.
4. Depois do primeiro envio: Play Console → Configuração → Integridade do app → copiar as impressões **SHA-256** da
   chave de envio e da chave de assinatura do app. No servidor, `.env`:
   `BRASAPAY_APP_ANDROID_SHA256=AA:BB:...,CC:DD:...` (é o que faz os links do painel abrirem o app).

### Servidor (`.env`)
- E-mail de suporte em /ajuda e /excluir-conta: vem do e-mail de contato de privacidade (Plataforma → Configurações → "LGPD e documentos legais"). O `.env` do servidor não chega ao container.
- `BRASAPAY_APP_ANDROID_SHA256=` (passo 4 acima).

### Conta de revisão
Um seller de demonstração (ativo, com algumas vendas de exemplo), criado em produção **só com o ok do dono**.
Os revisores das duas lojas entram com ele.

## Gerar as versões
- Android: GitHub → Actions → **App Android** → Run workflow. Baixar o APK de teste (instala direto no celular) ou o
  AAB (Play Console → Testar e lançar → Produção → Criar versão).
- iPhone: criar a marca `app-ios-1` (ou Actions → **App iPhone (TestFlight)** → Run workflow). Em uns 30 minutos o
  build aparece no TestFlight.

## Textos das lojas

**Nome:** BrasaPay  
**Subtítulo (App Store, 30):** Suas vendas na palma da mão  
**Descrição curta (Play, 80):** Acompanhe vendas, saldo e saques e receba um aviso a cada venda aprovada.  
**Categoria:** Negócios (Apple: Negócios / secundária Finanças)  
**Descrição:**

> O app da BrasaPay é para quem vende produtos digitais com a BrasaPay.
>
> • Aviso no celular a cada venda aprovada, Pix e boleto gerados.
> • Vendas, clientes e reembolsos na palma da mão.
> • Saldo disponível, saldo a liberar e saques.
> • Relatórios e métricas do seu negócio.
> • Tudo o que você já usa no painel web, no mesmo login.
>
> O app é para sellers com conta na BrasaPay. Não há compras dentro do app.

**Notas para a revisão (em inglês):**

> BrasaPay is a payment gateway for Brazilian digital-product sellers. This app is the seller dashboard: sales, balance,
> withdrawals and a push notification for each approved sale. Please sign in with the demo account above. The app
> does not sell anything and has no in-app purchases: buyers pay on the seller's web checkout, outside the app.
> Account deletion: Meu perfil > Encerrar minha conta (also at https://brasapay.com.br/excluir-conta).
> Support: https://brasapay.com.br/ajuda

**Google Play → Conteúdo do app:**
- Política de privacidade: `https://brasapay.com.br/politica-privacidade`
- Excluir conta: `https://brasapay.com.br/excluir-conta`
- Anúncios: não. Público-alvo: 18+. Compras no app: não.
- Recursos financeiros: o app mostra dados de um serviço de **processamento de pagamentos** da própria empresa
  (vendas, saldo e saques do seller). Pode pedir documento da empresa.
- Segurança dos dados: nome, e-mail, telefone, IDs do usuário, histórico de compras (vendas do seller), outras
  informações financeiras (saldo, chave Pix para saque), IDs do aparelho (só para os avisos). Tudo criptografado em
  trânsito; sem compartilhamento; exclusão pelo app e pela página /excluir-conta.

**App Store → Privacidade:** mesmos dados, "vinculados à identidade: sim", "usados para rastreamento: não".

## Riscos conhecidos na revisão
- Apple 4.2 ("site embrulhado"): o push de venda, a abertura nativa e o voltar nativo são o que diferencia. Se recusar,
  o próximo passo é uma tela nativa de resumo de vendas.
- Apple 5.1.1(ix): app de serviço financeiro precisa ser enviado pela empresa que presta o serviço. O vendedor que
  aparece na loja é o da conta Apple (a mesma do EVIA). Se a Apple questionar, a resposta é o contrato/CNPJ da BrasaPay.
- O texto de /excluir-conta promete conclusão em até 15 dias: confirmar se o prazo serve.
