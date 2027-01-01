# Especificação Técnica 30: Campanhas Anuais de Missões Estaduais e Mundiais

## 1. Objetivo

Arrecadar por PIX as duas ofertas anuais de missões da IBNP.

| | Missões Estaduais | Missões Mundiais |
| :--- | :--- | :--- |
| **Página** | `/missoes-estaduais` | `/missoes-mundiais` |
| **Parceira** | CBN-GO | JAMI, agência missionária da CBN |
| **Destino** | Missionários em Goiás e plantação de igrejas | Missionários e projetos em outros países |
| **Meta de 2027** | R$ 1.800 | R$ 2.600 |
| **Prazo** | Segundo domingo de maio (09/05/2027) | Segundo domingo de setembro (12/09/2027) |

**Repasse:** o dinheiro entra na conta Asaas da igreja, e a igreja repassa à parceira. O site não faz o repasse.

O que não estiver aqui segue as Specs [27](27-campanhas-doacao-centro-educacional-asaas.md) e [28](28-campanha-cestas-basicas.md).

## 2. Dados

`data/missoes-estaduais/campanha.json` e `data/missoes-mundiais/campanha.json`, conferidos no CI por `scripts/validate_missoes.py`: ano, meta, prazo, lugares e `ofertasForaDoSite`.

- **Oferta do culto ou da chave PIX da igreja:** acrescentar uma linha em `ofertasForaDoSite`, com data e valor em centavos, sem nome. Não lançar o que entrou pela página, para não contar duas vezes.
- **Ano novo:** trocar `ano`, `metaCentavos`, `prazo` e `destaqueDesde`, e esvaziar `ofertasForaDoSite`. Cada ano grava em `storage/data/doacoes_missoes_<tipo>_<ano>.json`, e a barra começa do zero. O webhook continua aceitando estorno e pagamento atrasado dos anos anteriores.
- **Cidades:** só o nome. Relatórios financeiros da convenção são internos: valores por missão, saldos, dívidas e nomes de pessoas não entram no site nem no repositório.
- **Países:** os que têm missionários na lista pública de [jami.com.br/missionarios](https://jami.com.br/missionarios/), consultada em 01/01/2027, sem o Brasil. Nomes de missionários ficam só no site da JAMI.

## 3. Regras

1. A barra soma o líquido das doações do site (`netValue`) e as ofertas de fora.
2. Passar da meta não fecha a campanha. Tudo vai para a mesma campanha.
3. O último dia vale inteiro, no horário de Brasília. Depois dele, a página mostra o total, e o servidor recusa novas cobranças.
4. PIX gerado antes do prazo e pago depois conta normalmente.
5. Estorno desconta da barra, e evento repetido conta uma vez.

## 4. Rotas e código

`/<página>`, `/<página>/doar`, `/<página>/pix/{id}` e `/<página>/pix/{id}/situacao`, no mesmo padrão da Spec 28. `externalReference`: `missoes-<id>` nas estaduais e `mundiais-<id>` nas mundiais. O limite de pedidos de PIX e a conversão "Doação" são os das outras campanhas.

As duas usam `RateioMissoes`, `MissoesController` e `views/layouts/missoes.blade.php`. Cada página só traz os seus textos.

## 5. Onde aparece

- **Ação Social:** um destaque por vez. O de Missões Estaduais vai até 9 de maio, e o de Missões Mundiais entra em 10 de maio (`destaqueDesde`) e sai depois de 12 de setembro. As duas páginas recebem ofertas desde já.
- **`sitemap.xml`.** Não entram na página inicial nem nos menus.

## 6. Critérios de aceite

- [x] Barra com doações do site e ofertas de fora.
- [x] Meta ultrapassada mantém o formulário aberto.
- [x] Prazo respeitado na página e no servidor.
- [x] Cada pagamento sobe só a barra da sua campanha.
- [x] Destaques se revezam em Ação Social.
- [ ] Lista de cidades confirmada com a regional.
- [ ] Primeira oferta real conferida em produção, em cada campanha.
