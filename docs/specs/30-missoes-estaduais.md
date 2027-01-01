# Especificação Técnica 30: Campanha Anual de Missões Estaduais

## 1. Objetivo

Arrecadar por PIX a oferta anual da IBNP para **Missões Estaduais**: sustento dos missionários em Goiás e plantação de igrejas, com a CBN-GO. Em 2027, a meta é **R$ 1.800 até 9 de maio**, segundo domingo de maio.

- **Fora do escopo:** Missões Mundiais, que é outra campanha.
- **Repasse:** o dinheiro entra na conta Asaas da igreja, e a igreja repassa à CBN-GO. O site não faz o repasse.

O que não estiver aqui segue as Specs [27](27-campanhas-doacao-centro-educacional-asaas.md) e [28](28-campanha-cestas-basicas.md).

## 2. Dados

`data/missoes-estaduais/campanha.json`, conferido no CI por `scripts/validate_missoes_estaduais.py`: ano, meta, prazo, cidades e `ofertasForaDoSite`.

- **Oferta do culto ou da chave PIX da igreja:** acrescentar uma linha em `ofertasForaDoSite`, com data e valor em centavos, sem nome. Não lançar o que entrou pela página, para não contar duas vezes.
- **Ano novo:** trocar `ano`, `metaCentavos` e `prazo`, e esvaziar `ofertasForaDoSite`. Cada ano grava em `storage/data/doacoes_missoes_estaduais_<ano>.json`, e a barra começa do zero. O webhook continua aceitando estorno e pagamento atrasado dos anos anteriores.
- **Cidades:** só o nome. Relatórios financeiros da convenção são internos: valores por missão, saldos, dívidas e nomes de pessoas não entram no site nem no repositório.

## 3. Regras

1. A barra soma o líquido das doações do site (`netValue`) e as ofertas de fora.
2. Passar da meta não fecha a campanha. Tudo vai para Missões Estaduais.
3. O último dia vale inteiro, no horário de Brasília. Depois dele, a página mostra o total, e o servidor recusa novas cobranças.
4. PIX gerado antes do prazo e pago depois conta normalmente.
5. Estorno desconta da barra, e evento repetido conta uma vez.

## 4. Rotas

`/missoes-estaduais`, `/missoes-estaduais/doar`, `/missoes-estaduais/pix/{id}` e `/missoes-estaduais/pix/{id}/situacao`, no mesmo padrão da Spec 28. `externalReference`: `missoes-<id>`. O limite de pedidos de PIX e a conversão "Doação" são os das outras campanhas.

## 5. Onde aparece

- **Ação Social:** destaque depois das cestas básicas. Sai sozinho depois do prazo ou se os dados estiverem ilegíveis.
- **`sitemap.xml`.** Não entra na página inicial nem nos menus.

## 6. Critérios de aceite

- [x] Barra com doações do site e ofertas de fora.
- [x] Meta ultrapassada mantém o formulário aberto.
- [x] Prazo respeitado na página e no servidor.
- [x] Cada pagamento sobe só a barra da sua campanha.
- [ ] Lista de cidades confirmada com a regional.
- [ ] Primeira oferta real conferida em produção.
