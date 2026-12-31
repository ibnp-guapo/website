# Especificação Técnica 29: Adoção Missionária do Centro Educacional

## 1. Objetivo

Levantar **metade da parcela mensal do consórcio do prédio** (parcela perto de R$ 6.000, meta de R$ 3.000 por mês) com **doações mensais** de igrejas e de pessoas, em `/adocao-missionaria`.

A decisão do consórcio é da assembleia de 19/02/2017 (ata nº 140): 180 parcelas, a primeira de R$ 3.277,78, com reajuste anual, para "um novo templo e salas de aula".

O que não estiver aqui segue a [Spec 27](27-campanhas-doacao-centro-educacional-asaas.md): webhook (5.5), limite de pedidos (6.6), LGPD (7) e falhas (9).

## 2. Regras do texto

- A história é contada com transparência: a parcela subiu e hoje menos pessoas contribuem.
- A página não diz que a parcela paga só o Centro Educacional. O prédio inclui o templo.
- Quem votou em 2017 recebe agradecimento e convite. Nunca cobrança, nome ou motivo de saída.
- A ata não é publicada: tem nomes, assinaturas e dados do contrato. A liderança a apresenta às igrejas que pedirem.
- Só igrejas aparecem com nome, e só com autorização por escrito. Pessoas entram apenas na contagem.

## 3. Dados

`data/adocao-missionaria/campanha.json`, conferido no CI por `scripts/validate_adocao_missionaria.py`:

| Campo | Uso |
| :--- | :--- |
| `parcelaCentavos` | Parcela atual. Atualizar a cada reajuste anual |
| `metaPercentual` | Parte da parcela que a adoção busca |
| `terminoPrevisto` | Ano previsto da última parcela |
| `pixAutomatico` | `true` só depois que o Asaas liberar o Pix Automático na conta |
| `igrejas` | `nome` e `cidade` ("Goiânia, GO") das igrejas que autorizaram |

As adoções ficam em `storage/data/adocoes_missionarias.json`, só com identificadores do Asaas, valores e datas.

## 4. Formas de pagamento

| Forma | Asaas | Próximos meses |
| :--- | :--- | :--- |
| Cartão | `POST /checkouts`, `RECURRENT`, `MONTHLY` | Cobrados sozinhos |
| Pix Automático | `POST /pix/automatic/authorizations`, `paymentCreationMode: SUBSCRIPTION` | Debitados sozinhos, se o banco confirmar a autorização |
| PIX ou boleto mensal | `POST /subscriptions`, `billingType: UNDEFINED` | O Asaas envia a cobrança, e a pessoa paga |

- O cartão é digitado na página do Asaas. O site não recebe o número.
- Valor mínimo: R$ 20 por mês.
- Cada adoção cria um cliente próprio no Asaas. O webhook reconhece a adoção por ele e, como reforço, pela referência externa, pelo Checkout ou pela assinatura.
- Voltar do Checkout não conta como pagamento. Só o webhook conta.
- Cancelamento: a igreja encerra a assinatura no painel do Asaas quando a pessoa pede.

## 5. Contas da barra

1. Uma adoção é ativa se teve um mês aprovado nos últimos 40 dias.
2. A barra soma o **último mês** de cada adoção ativa, pelo valor líquido (`netValue`).
3. `PAYMENT_CONFIRMED` já conta, porque no cartão o dinheiro leva cerca de 32 dias para cair. O `PAYMENT_RECEIVED` da mesma cobrança não soma de novo nem renova o prazo.
4. Estorno retira o mês. Contestação no cartão (`PAYMENT_CHARGEBACK_REQUESTED`) também, até uma nova aprovação.
5. A página continua aberta depois da meta.

## 6. Configuração no Asaas

- **Chave da API** com permissão para clientes, assinaturas, Checkout e Pix Automático.
- **Webhook** com `PAYMENT_CONFIRMED`, `PAYMENT_RECEIVED`, `PAYMENT_REFUNDED`, `PAYMENT_PARTIALLY_REFUNDED` e `PAYMENT_CHARGEBACK_REQUESTED`.
- **Pix Automático** liberado na conta, antes de ligar `pixAutomatico`.

## 7. Critérios de aceite

- [x] As três formas criam a doação mensal, e uma falha do Asaas não mexe na barra.
- [x] O segundo mês substitui o primeiro na mesma adoção, e quem para de pagar sai em 40 dias.
- [x] Pagamento de adoção não muda as outras campanhas, e o contrário também.
- [x] Nenhum dado pessoal no site, nenhum dado da ata além dos números da seção 1.
- [ ] Uma adoção real de R$ 20 em cada forma, conferida no Asaas e encerrada depois, antes de divulgar às igrejas.
