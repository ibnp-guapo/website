# Especificação Técnica 28: Campanha Contínua de Cestas Básicas

## 1. Objetivo

Arrecadar por PIX o dinheiro de **10 cestas básicas de R$ 65** (R$ 650). Ao completar, a igreja compra e doa as cestas, e a campanha recomeça sem data para terminar.

- **Quem recebe:** famílias em vulnerabilidade cadastradas no CRAS de Guapó. Nenhum texto promete cesta a quem pede ajuda (Spec 24).
- **Fora do escopo:** o Natal Sem Fome de dezembro de 2026, já encerrado, com 20 cestas entregues. O que entra pela chave PIX do CNPJ não conta nesta campanha.

O que não estiver aqui segue a [Spec 27](27-campanhas-doacao-centro-educacional-asaas.md): contratos do Asaas (seção 5), registro da doação (6.3), limite de pedidos (6.6), LGPD (7) e falhas (9).

## 2. Dados

`data/cestas-basicas/campanha.json`, conferido no CI por `scripts/validate_cestas_basicas.py`:

- `rodadas`: cestas e preço, com a rodada em que a regra começa a valer (`aPartirDaRodada`).
- `entregas`: data e quantidade de cada entrega já feita, da mais antiga para a mais nova.

**Entrega feita:** acrescentar uma linha em `entregas`. Ela aparece na página.

**Preço novo:** acrescentar uma linha em `rodadas`, a partir da próxima rodada, sem alterar as existentes. Atualizar também os textos com preço em `views/pages/cestas-basicas.blade.php` e `VALORES_SUGERIDOS` em `CestasBasicasController`.

## 3. Contas

1. A barra usa o valor líquido que entrou na conta (`netValue`), como na Spec 27.
2. A rodada é calculada a partir do total recebido. Não há contador separado nem botão para reiniciar.
3. Ao completar uma rodada, o que passou já conta para a próxima. A campanha não tem "meta atingida" nem sobra.
4. Um estorno desconta do total. Se ainda não houve entrega, a rodada pode voltar. Rodada já entregue não reabre: a barra fica em zero até novas doações cobrirem o valor devolvido.

| Total recebido | Rodada | Na barra | Cestas completadas |
| ---: | ---: | ---: | ---: |
| R$ 63,01 (PIX de R$ 65) | 1 | R$ 63,01 | 0 |
| R$ 65,01 (PIX de R$ 67) | 1 | R$ 65,01 | 1 |
| R$ 650,00 | 2 | R$ 0,00 | 10 |
| R$ 660,00 | 2 | R$ 10,00 | 10 |
| R$ 1.365,01 | 3 | R$ 65,01 | 21 |

O botão "1 cesta" custa **R$ 67** para cobrir a tarifa de R$ 1,99 por PIX.

## 4. Rotas e arquivos

| Rota | Função |
| :--- | :--- |
| `GET /cestas-basicas` | Página da campanha |
| `POST /cestas-basicas/doar` | Cria a cobrança e redireciona (303) |
| `GET /cestas-basicas/pix/{id}` | QR Code, copia-e-cola ou agradecimento (`noindex`) |
| `GET /cestas-basicas/pix/{id}/situacao` | JSON `{"pendente": bool}`, sem chamar o Asaas |

- Doações em `storage/data/doacoes_cestas_basicas.json`, só no servidor.
- `externalReference`: `cestas-<id>`.
- O webhook `POST /webhooks/asaas` é o mesmo. O evento é oferecido às duas campanhas, e só a dona da cobrança o aplica. Se o arquivo de uma estiver ilegível e a outra não reconhecer a cobrança, a resposta é de erro, para o Asaas reenviar.
- O limite de pedidos de PIX vale para as duas campanhas somadas.

**Código comum às campanhas:** `CampanhaController`, interface `Rateio`, `DoacaoCampanhaService`, `CobrancaCampanhaService`, `pages/campanha-pix` e os componentes `doacao-valor`, `doacao-dados` e `doacao-script`.

## 5. Onde aparece

- **Ação Social:** destaque logo após a faixa do Centro Educacional, e link no resultado do Natal Sem Fome.
- **Página inicial:** cartão "Cestas Básicas" em Ação Social em Guapó, no lugar do pedido do Natal Sem Fome.
- **Sobre Nós** e `sitemap.xml`.
- Não entra nos menus.

## 6. Conversão no Google Ads

Vale para as duas campanhas de doação. Os textos dos anúncios estão em [campanhas-de-doacao.md](../google-ads/campanhas-de-doacao.md).

- **O que conta:** doação `recebida`, ou seja, PIX que entrou na conta. Gerar o PIX não conta, nem o ambiente de teste.
- **Onde dispara:** no agradecimento de `/pix/{id}`. A página do PIX consulta `situacao` a cada 5 segundos, só quando está à vista e por até 30 minutos, e recarrega ao detectar o pagamento. Quem não volta à página não é contado.
- **O que envia:** valor doado, moeda e o id da doação como `transaction_id`, que evita contagem repetida. Nenhum dado pessoal.
- **Rótulo:** `CampanhaController::CONVERSAO_ADS`. Vazio, nada é enviado.

## 7. Critérios de aceite

- [x] PIX de R$ 67 completa uma cesta, e de R$ 65 não completa.
- [x] Passar de R$ 650 recomeça a contagem com o excedente, e o formulário continua aberto.
- [x] Cada pagamento sobe só a barra da sua campanha, e evento repetido conta uma vez.
- [x] Estorno desconta da rodada atual e não reabre rodada entregue.
- [x] Menus sem link novo, e Natal Sem Fome com o resultado da entrega.
- [ ] Primeira doação real conferida em produção.
