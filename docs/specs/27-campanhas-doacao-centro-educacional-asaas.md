# Especificação Técnica 27: Campanhas de Doação do Centro Educacional com Asaas

- **Epic:** [#18](https://github.com/ibnp-guapo/website/issues/18)
- **Issue desta spec:** [#19](https://github.com/ibnp-guapo/website/issues/19)
- **Implementação:** issues [#20](https://github.com/ibnp-guapo/website/issues/20) a [#27](https://github.com/ibnp-guapo/website/issues/27)

> O formulário, a cobrança, o webhook e o limite de pedidos também atendem à campanha de cestas básicas ([Spec 28](28-campanha-cestas-basicas.md)).

## 1. Objetivo & Escopo

### Contexto
A IBNP quer arrecadar, pelo site, o material para terminar as salas do Centro Educacional. A meta é de **R$ 39.596**, só material, **sem** a reserva de 10%.

O doador escolhe doar para um **material** ou para uma **sala**. As duas visões leem a mesma matriz (ambiente × material): doar em uma atualiza a outra. O pagamento é por **PIX, via API do Asaas**, e as barras só sobem quando o dinheiro entra na conta.

O centro **não está em funcionamento**. O site o apresenta apenas como campanha de arrecadação para terminar as salas (ver seção 8).

### Dentro do escopo
1. Matriz canônica da campanha, com quantidades e valores (seção 2).
2. Rateio sequencial das doações (seção 3) e regra de progresso (seção 4).
3. Cobrança PIX pela API do Asaas, com QR Code e copia-e-cola (seção 5).
4. Webhook do Asaas para crédito e estorno (seção 5).
5. Página pública `/centro-educacional`, com doação por material e por sala (seção 6).

### Fora do escopo
- Cartão, boleto e link de pagamento hospedado do Asaas.
- Chave PIX estática do CNPJ nesta campanha. Nas outras páginas ela continua como está.
- Reserva de 10%, contrapiso, massa corrida e tinta do teto.
- Mão de obra, frete, auditório e corredores.
- Login do doador e doação recorrente.
- Apresentar o centro como espaço já em funcionamento.

### Decisões
| Tema | Decisão |
| :--- | :--- |
| Valor que sobe a barra | O que entrou na conta, já sem a tarifa do Asaas (`netValue`) |
| Doação mínima | R$ 10,00 |
| Meta atingida | A página para de gerar novos PIX |
| Sobra | Usada na mesma obra: diferença de preço, frete e outros materiais do Centro Educacional |
| Centavos | O sistema guarda R$ 39.596,17; a página mostra R$ 39.596 |

---

## 2. Matriz Ambiente × Material

Fonte: orçamento de material do Centro Educacional, de 23/12/2026, com o preço das portas revisto em 02/01/2027 (planilha e PDF, fora deste repositório). A porta passou de kit de madeira com pintura para porta de alumínio completa, que não leva esmalte. Os preços são referências da tabela SINAPI de outubro de 2026, média nacional. O preço nas lojas pode ser diferente.

### 2.1 Ordem canônica dos ambientes
1. Hall
2. Recepção
3. Sala maior 1 (fecha a Etapa 1: R$ 12.149,14)
4. Sala maior 2
5. Sala maior 3
6. Sala maior 4
7. Sala menor 1
8. Sala menor 2
9. Sala menor 3

### 2.2 Quantidade por ambiente
A ordem das linhas é só a da planilha. A **ordem canônica dos materiais** vai da menor meta total para a maior (2.3): rejunte, selador, tinta, argamassa, porta de alumínio e porcelanato. O sistema a calcula pelas metas. O Hall não leva porta.

| Material | Unidade | Preço (R$) | Hall | Recepção e cada sala maior | Cada sala menor |
| :--- | :--- | ---: | ---: | ---: | ---: |
| Porcelanato | m² | 57,28 | 26 | 41 | 34 |
| Argamassa | saco de 20 kg | 43,00 | 10 | 16 | 13 |
| Rejunte | kg | 4,11 | 4,5 | 7 | 6 |
| Selador | L | 11,28 | 9 | 11,5 | 10,5 |
| Tinta | L | 31,96 | 12 | 15,5 | 14,5 |
| Porta de alumínio | porta | 1.172,81 | 0 | 1 | 1 |

### 2.3 Meta por célula (R$)
Cada célula é quantidade × preço, arredondada para o centavo (meio centavo sobe).

| Material | Hall | Recepção e cada sala maior | Cada sala menor | Meta do material |
| :--- | ---: | ---: | ---: | ---: |
| Porcelanato | 1.489,28 | 2.348,48 | 1.947,52 | 19.074,24 |
| Argamassa | 430,00 | 688,00 | 559,00 | 5.547,00 |
| Rejunte | 18,50 | 28,77 | 24,66 | 236,33 |
| Selador | 101,52 | 129,72 | 118,44 | 1.105,44 |
| Tinta | 383,52 | 495,38 | 463,42 | 4.250,68 |
| Porta de alumínio | 0,00 | 1.172,81 | 1.172,81 | 9.382,48 |
| **Total** | **2.422,82** | **4.863,16** | **4.285,85** | **39.596,17** |

Conferência: 2.422,82 + 5 × 4.863,16 + 3 × 4.285,85 = **39.596,17**.

- Todo cálculo usa **centavos inteiros** (3.959.617), nunca números de ponto flutuante.
- A página mostra a meta em reais inteiros: **R$ 39.596**.

---

## 3. Rateio Sequencial

"Falta" é a meta da célula menos o que já foi creditado nela.

### 3.1 Doação para um material
1. Credita o material no **primeiro ambiente**, na ordem canônica, em que ele ainda falta.
2. Só passa para o próximo ambiente quando a célula atual está completa.
3. Se o material ficar completo em todos os ambientes, o restante vai para a primeira célula em falta da matriz: primeiro ambiente incompleto, na ordem dos materiais.

### 3.2 Doação para uma sala
1. Credita os materiais que faltam na sala escolhida, na ordem canônica dos materiais.
2. Se a sala ficar completa, o restante vai para a próxima sala incompleta na ordem canônica. Se não houver nenhuma depois dela, volta ao começo da lista.

### 3.3 Sobra
Se a matriz inteira estiver completa, o restante é registrado como **sobra** da campanha e não altera as barras.

### 3.4 Exemplos
Valores já líquidos, com a matriz vazia no início de cada exemplo:

| Doação | Resultado |
| :--- | :--- |
| R$ 98,01 para tinta | Hall/tinta recebe 98,01. Nenhuma outra célula muda |
| R$ 500,00 para tinta | Hall/tinta completa com 383,52. Recepção/tinta recebe 116,48 |
| R$ 1.000,00 para a Sala maior 1 | Rejunte 28,77, selador 129,72 e tinta 495,38 completam. Argamassa recebe 346,13 |
| R$ 5.000,00 para o Hall | Hall completa com 2.422,82. Na Recepção, tudo completa menos o porcelanato, que recebe 62,50 |

As doações creditadas antes da mudança de ordem (dezembro de 2026) têm o rateio refeito na ordem atual. O valor de cada doação não muda. O mesmo vale para a troca das portas (janeiro de 2027): as doações para o esmalte, que saiu do orçamento, passam para a porta. O campo `rateio` do arquivo guarda a versão da regra.

### 3.5 Barras
- **Sala:** soma creditada nas células do ambiente ÷ meta do ambiente.
- **Material:** soma creditada nas células do material ÷ meta do material.
- **Total:** soma de toda a matriz ÷ R$ 39.596,17.
- A porcentagem exibida é arredondada **para baixo**. Só mostra 100% quando a meta foi mesmo atingida.

---

## 4. Regra de Progresso

**`PAYMENT_RECEIVED` é o único evento que credita as barras.** Segundo o Asaas, ele indica valor disponível na conta.

| Situação | Estado da doação | Barras |
| :--- | :--- | :--- |
| Cobrança criada, QR Code exibido | `pendente` | Não mudam |
| `PAYMENT_CONFIRMED` (saldo ainda não disponível) | `pendente` | Não mudam |
| `PAYMENT_RECEIVED` | `recebida` | Sobem pelo `netValue` |
| `PAYMENT_PARTIALLY_REFUNDED` | `estornada_parcial` | Descem pelo valor estornado |
| `PAYMENT_REFUNDED` | `estornada` | Perdem todo o crédito da doação |

- O rateio é calculado **no momento do crédito**, não na criação da cobrança.
- A alocação (quais células receberam quanto) é gravada junto com a doação, para que o estorno desfaça exatamente o mesmo crédito.
- O estorno parcial retira do **fim da alocação para o começo**, no máximo o que foi creditado.
- Um estorno pode abrir falta em uma sala anterior. As próximas doações preenchem essa falta primeiro, pela regra da seção 3.
- Aviso obrigatório na página: *"A barra sobe quando o PIX entra na conta da igreja. Ela mostra o valor recebido, já sem a tarifa do banco."*

---

## 5. Contratos da API Asaas

Conferidos na documentação oficial em 30/12/2026.

### 5.1 Configuração
| Variável | Uso |
| :--- | :--- |
| `ASAAS_API_KEY` | Chave da API, enviada no header `access_token` |
| `ASAAS_API_URL` | Sandbox: `https://api-sandbox.asaas.com/v3`. Produção: `https://api.asaas.com/v3` |
| `ASAAS_WEBHOOK_TOKEN` | Token do webhook. Precisa ser diferente da chave da API |

`ASAAS_API_URL` já inclui o `/v3`. Toda chamada envia também o header `User-Agent` com o nome da aplicação, como nos exemplos da documentação. As três variáveis entram em `.env.example` sem valores, e a chave nunca aparece no HTML, em logs ou no repositório. A conta deve ter uma chave PIX cadastrada: sem ela, o Asaas gera uma chave temporária e o recebimento pode demorar mais.

### 5.2 Customer — `POST /customers`
```json
{
  "name": "Doador do Centro Educacional",
  "cpfCnpj": "<somente dígitos>",
  "email": "<e-mail do doador>"
}
```
A API **exige `name`**. No formulário o nome é opcional: se ficar vazio, o site envia "Doador do Centro Educacional".

### 5.3 Cobrança PIX — `POST /payments`
```json
{
  "customer": "cus_000005219613",
  "billingType": "PIX",
  "value": 50.00,
  "dueDate": "2027-01-15",
  "description": "Doação para o Centro Educacional: tinta",
  "externalReference": "centro-<id da doação>"
}
```
`customer`, `billingType`, `value` e `dueDate` são obrigatórios. O vencimento é o dia seguinte ao da criação, no fuso `America/Sao_Paulo`.

### 5.4 QR Code — `GET /payments/{id}/pixQrCode`
| Campo | Uso na página |
| :--- | :--- |
| `encodedImage` | Imagem do QR Code, em Base64 |
| `payload` | Código copia-e-cola |
| `expirationDate` | Validade do QR Code |

O QR Code é dinâmico e só pode ser pago uma vez. Ele pode continuar válido depois do vencimento, então um PIX pode chegar depois que a meta foi atingida (seção 3.3).

### 5.5 Webhook — `POST /webhooks/asaas`
```json
{
  "id": "evt_...",
  "event": "PAYMENT_RECEIVED",
  "payment": {
    "id": "pay_...",
    "value": 50.00,
    "netValue": 48.01,
    "externalReference": "centro-<id da doação>"
  }
}
```

1. Compara o header `asaas-access-token` com `ASAAS_WEBHOOK_TOKEN` usando `hash_equals`. Se for inválido, ou se a variável estiver vazia, responde **401** e não grava nada.
2. Procura a doação pelo `payment.id`. Se a cobrança não for desta campanha, responde **200** e ignora.
3. Se o `id` do evento já foi processado, responde **200** sem creditar de novo.
4. Aplica a regra da seção 4 e grava doação, progresso e `id` do evento na mesma operação.
5. Responde **200** só depois de gravar. Se a gravação falhar, responde **500** para o Asaas reenviar.

Comportamento do Asaas a considerar:
- Só o código **200** conta como sucesso. `201`, `204` e redirecionamentos contam como falha.
- O mesmo evento pode chegar mais de uma vez.
- Após **15 falhas seguidas** a fila é pausada. Eventos parados há mais de **14 dias** são apagados.
- O webhook deve ser configurado com envio sequencial, para preservar a ordem dos eventos.

---

## 6. Rotas, Persistência & Página

### 6.1 Rotas
| Rota | Função |
| :--- | :--- |
| `GET /centro-educacional` | Página da campanha |
| `POST /centro-educacional/doar` | Valida, cria a cobrança e redireciona (303) para a página do PIX |
| `GET /centro-educacional/pix/{id}` | QR Code e copia-e-cola da doação. Recarregar não cria outra cobrança |
| `POST /webhooks/asaas` | Recebe os eventos do Asaas |

### 6.2 Arquivos
| Arquivo | Conteúdo |
| :--- | :--- |
| `data/centro-educacional/campanha.json` | Matriz canônica da seção 2, versionada |
| `data/centro-educacional/campanha.schema.json` | JSON Schema, no padrão da agenda (Spec 05) |
| `storage/data/doacoes_centro_educacional.json` | Doações, créditos, sobra e eventos processados |

O arquivo de doações já é ignorado pelo Git. A escrita usa `flock(LOCK_EX)`, no padrão de `src/Services/InscricaoCoralService.php`. A chamada ao Asaas acontece **fora** da trava, para não segurar o arquivo enquanto a API responde.

A trava fica em um arquivo próprio (`.lock`), e a gravação usa um arquivo temporário (`.tmp`) trocado de uma vez, para uma queda no meio não corromper os dados.

Doações, créditos e eventos ficam no mesmo arquivo para que uma única gravação mantenha tudo coerente.

### 6.3 Registro da doação
```json
{
  "id": "a1b2c3d4",
  "destino": { "tipo": "material", "id": "tinta" },
  "valor_centavos": 5000,
  "liquido_centavos": 4801,
  "estornado_centavos": 0,
  "asaas_customer_id": "cus_...",
  "asaas_payment_id": "pay_...",
  "estado": "recebida",
  "alocacao": [
    { "ambiente": "hall", "material": "tinta", "centavos": 4801 }
  ],
  "sobra_centavos": 0,
  "criado_em": "2027-01-14T10:00:00-03:00"
}
```

### 6.4 Página
- Meta total e quanto já entrou na conta.
- Duas abas: doar para um material ou doar para uma sala.
- Barras das 9 salas e dos 6 materiais.
- Formulário: valor, destino, e-mail, CPF/CNPJ e nome (opcional).
- Depois de criar a cobrança: QR Code, copia-e-cola e o aviso da seção 4.
- Informa o uso da sobra: *"Se a arrecadação passar da meta, o valor a mais será usado na mesma obra."*
- Ordem: apelo com foto, progresso, formulário, fotos das salas, barras por sala e por material, compartilhamento.
- Fotos "hoje / como vai ficar" em `public/assets/images/centro/`. Toda imagem do projeto leva o aviso de que é ilustrativa.
- O destino já vem sugerido: a primeira sala incompleta na ordem canônica. A pessoa pode trocar.
- Valores prontos: R$ 10, 20, 50, 100 e 1.180 (uma porta), mais o campo para digitar outro. Cada um mostra o que compra pelos preços da matriz, já descontada a tarifa pública de R$ 1,99. Se um preço mudar, revisar `VALORES_SUGERIDOS`.
- O texto deixa claro que o espaço ainda não está aberto.
- A página do PIX é sempre `noindex` e, depois do pagamento, mostra o agradecimento.
- Segue o design system do portal e a WCAG 2.1 AA. As barras têm nome e valor acessíveis.

### 6.5 Estados da página
| Situação | O que a página mostra |
| :--- | :--- |
| `ASAAS_API_KEY` ou `ASAAS_API_URL` vazia | Barras e "As doações abrem em breve", sem formulário, `noindex` |
| `ASAAS_API_URL` diferente da produção | Formulário com aviso de ambiente de teste, `noindex` |
| Produção configurada | Formulário normal, indexável |
| Meta atingida | Agradecimento, sem formulário |
| Arquivo de doações ilegível | Aviso de indisponibilidade, HTTP 503 |
| Limite de pedidos atingido | Formulário com aviso, HTTP 429, sem criar cobrança |

### 6.6 Limite de pedidos de PIX
- Até **20 por visitante** e **100 no site inteiro** por hora. O limite por visitante é folgado porque muitas pessoas podem usar o mesmo Wi-Fi da igreja.
- Só conta o pedido com dados válidos, e a contagem acontece antes de chamar o Asaas.
- O visitante é identificado por `REMOTE_ADDR` com o último item de `X-Forwarded-For`, porque há uma CDN na frente do site.
- Contadores em `storage/data/limite_doacoes.json`, com trava. Se não der para gravar, responde 503.

### 6.7 Onde a campanha aparece
- Chamada na página inicial, logo após a abertura, e em `/acao-social`. As duas mostram a barra total e levam a `/centro-educacional`.
- Sem link nos menus nem no rodapé, por decisão da liderança.
- Se o arquivo de doações estiver ilegível, a chamada aparece sem a barra e a página abre normalmente.
- `/centro-educacional` está no `public/sitemap.xml`. A página do PIX não.
- A chave PIX do CNPJ, usada nas contribuições gerais, não muda.

---

## 7. LGPD

- **Dados pedidos:** e-mail e CPF/CNPJ (obrigatórios) e nome (opcional). Não há login.
- **Finalidade:** identificar o pagador na cobrança PIX. O formulário informa isso e que os dados são enviados ao Asaas.
- **Onde ficam:** nome, e-mail e CPF/CNPJ seguem para o Asaas e **não são gravados pelo site**, nem em logs ou mensagens de erro.
- **No site ficam apenas:** ids do Asaas, destino, valores, alocação, estado e data.
- **Limite de pedidos:** guarda só um código do visitante (HMAC com chave aleatória), nunca o IP. Registros com mais de uma hora são apagados na gravação seguinte.
- **Exposição:** a página pública mostra só totais. Não lista doadores nem doações individuais.

---

## 8. Atualização da Spec 26

A [Spec 26](26-remocao-escola-social.md) só permite publicar projetos em funcionamento. Esta spec cria uma exceção: o Centro Educacional pode aparecer no site **somente como campanha de arrecadação aprovada**.

- **Pode:** "Ajude a terminar as salas do Centro Educacional", "campanha de arrecadação", "material para o acabamento".
- **Não pode:** dizer ou sugerir que o centro já funciona, atende famílias, tem turmas, vagas ou matrículas.

---

## 9. Casos de Borda & Falhas

1. **API do Asaas fora do ar ou com erro:** mensagem clara ao doador, nada é creditado e nenhuma barra muda.
2. **Cobrança criada, mas QR Code indisponível:** a doação fica `pendente` e a página oferece tentar de novo, sem criar outra cobrança.
3. **Valor abaixo de R$ 10,00, CPF/CNPJ ou e-mail inválido:** erro no campo, sem chamar a API.
4. **Destino inexistente ou já completo:** se não existe, erro. Se já está completo, o rateio segue pelas regras da seção 3.
5. **Meta atingida:** o formulário é trocado por um agradecimento e `POST /centro-educacional/doar` recusa novas cobranças.
6. **PIX pago depois da meta:** é registrado como sobra.
7. **Duas doações ao mesmo tempo:** a trava de arquivo faz uma esperar a outra, sem perder crédito.
8. **Estorno que chega antes do recebimento:** a doação fica `estornada`, e um `PAYMENT_RECEIVED` posterior não credita.
9. **Arquivo de doações ilegível:** a operação para com erro. O arquivo nunca é tratado como vazio nem sobrescrito.
10. **Muitos pedidos em pouco tempo:** HTTP 429, sem chamar o Asaas (seção 6.6).

---

## 10. Critérios de Aceite

### Modelo de dados (#20)
- [ ] Dado o JSON canônico, quando as metas são somadas, então o total é 3.959.617 centavos.
- [ ] Dado o Hall, então ele não tem meta de porta.
- [ ] Dado um JSON com ambiente fora de ordem, material desconhecido ou total inconsistente, então a validação falha.

### Motor de progresso (#21)
- [ ] Dados os exemplos da seção 3.4, então cada doação produz exatamente a alocação descrita.
- [ ] Dado Hall/tinta incompleto, quando chega uma doação de tinta menor que a falta, então só as barras do Hall, da tinta e do total sobem.
- [ ] Dado Hall/tinta completo, quando chega uma doação de tinta, então ela é creditada na Recepção.
- [ ] Dada qualquer sequência de doações, então a soma das barras de sala é igual à soma das barras de material.
- [ ] Dada a matriz completa, quando chega uma doação, então o valor vira sobra e as barras não mudam.
- [ ] Dadas duas gravações simultâneas, então os dois créditos aparecem no arquivo.

### Cliente Asaas (#22)
- [ ] Dado o nome vazio, quando a cobrança é criada, então o customer é enviado com "Doador do Centro Educacional".
- [ ] Dada uma doação válida, então a resposta mostra o QR Code e o copia-e-cola.
- [ ] Dada uma falha da API, então nenhuma doação fica como `recebida` e nenhuma barra muda.
- [ ] Dado o HTML da página e o repositório, então a chave da API não aparece em nenhum deles.

### Webhook (#23)
- [ ] Dado um token ausente ou inválido, então a resposta é 401 e nada é gravado.
- [ ] Dado `PAYMENT_CONFIRMED`, então a resposta é 200 e as barras não mudam.
- [ ] Dado `PAYMENT_RECEIVED` com `value` 50,00 e `netValue` 48,01, então as barras sobem 48,01.
- [ ] Dado o mesmo evento enviado duas vezes, então o crédito acontece uma vez só.
- [ ] Dado `PAYMENT_REFUNDED`, então todo o crédito daquela doação é desfeito.
- [ ] Dado `PAYMENT_PARTIALLY_REFUNDED`, então só a parte estornada é desfeita, do fim da alocação para o começo.
- [ ] Dada uma cobrança que não é da campanha, então a resposta é 200 e nada muda.

### Página e divulgação (#24 e #25)
- [ ] Dado `GET /centro-educacional`, então a resposta é 200, com as duas abas, 9 barras de sala e 7 de material.
- [ ] Dada uma doação `pendente`, então as barras da página não mudam.
- [ ] Dados os textos do site, então nenhum diz que o centro já funciona ou atende famílias.
- [ ] Dado o arquivo de doações, então ele não contém nome, e-mail nem CPF/CNPJ.

### Testes e homologação (#26 e #27)
- [ ] Dada a suíte PHPUnit, então ela cobre os critérios acima e passa por inteiro.
- [ ] Dada uma doação no sandbox para um material e outra para uma sala, então as barras só mudam depois de `PAYMENT_RECEIVED`.

---

## 11. A Confirmar na Homologação (#27)

Estes pontos não impedem a implementação:
- Valor mínimo que o Asaas aceita por cobrança. O site usa R$ 10,00.
- Tarifa de PIX do contrato da igreja. A tabela pública indica R$ 1,99 por recebimento. O cálculo não depende disso, pois usa o `netValue` recebido.
- Se o Asaas envia avisos por e-mail ao doador e se eles têm custo. Se for o caso, avaliar `notificationDisabled` no customer.
- Qual campo do evento de estorno parcial traz o valor estornado.

## 12. Referências

- [Cobranças via Pix](https://docs.asaas.com/docs/cobrancas-via-pix)
- [Criar novo cliente](https://docs.asaas.com/reference/criar-novo-cliente)
- [Criar nova cobrança](https://docs.asaas.com/reference/criar-nova-cobranca)
- [Obter QR Code](https://docs.asaas.com/reference/obter-qr-code-para-pagamentos-via-pix)
- [Eventos para cobranças](https://docs.asaas.com/docs/webhook-para-cobrancas)
- [Idempotência em webhooks](https://docs.asaas.com/docs/como-implementar-idempotencia-em-webhooks)
- [Fila pausada](https://docs.asaas.com/docs/fila-pausada)
- [Sandbox](https://docs.asaas.com/docs/sandbox)
