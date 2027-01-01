# IBN da Paz de Guapó — Website Oficial

Portal oficial da **Igreja Batista Nacional da Paz de Guapó** (IBNP Guapó), fundada em 14 de janeiro de 1999 no município de Guapó-GO e filiada à Convenção Batista Nacional (CBN / CBN Goiás).

---

## 🏛️ Propósito e Pilares

1. **Acolhimento Comunitário:** Informações claras para visitantes, famílias e moradores de Guapó (endereço, mapa, horários e atendimento pastoral via WhatsApp).
2. **Programação & Cultos:** Agenda semanal dos cultos regulares (quartas e domingos) com exportação no padrão RFC 5545 iCalendar (`.ics`).
3. **Transparência & Governança Aberta:** Publicação e consulta pública irrestrita do **Estatuto Social** e do **Regimento Interno** sob o padrão semântico internacional **OASIS LegalDocML Akoma Ntoso 3.0**, versionados no Git de forma auditável.

---

## 🗺️ Mapa do Site & Rotas Canônicas

| Rota | Descrição | Formato / View |
| :--- | :--- | :--- |
| `/` | **Home:** Acolhimento, resumo dos cultos da semana, governança e localização | HTML / Blade |
| `/programacao` | **Programação:** Cultos semanais regulares e eventos especiais | HTML / Blade |
| `/programacao/ical` | **Feed iCalendar:** Sincronização direta com Google Calendar, Apple e Outlook | RFC 5545 (`.ics`) |
| `/estatuto` | **Estatuto Social:** Leitor interativo com sumário, busca e permalinks | Akoma Ntoso 3.0 |
| `/regimento` | **Regimento Interno:** Normas eclesiásticas, ministérios e ritos | Akoma Ntoso 3.0 |
| `/sobre` | **Sobre Nós:** História da IBN da Paz em Guapó-GO, declaração de fé e liderança | HTML / Blade |
| `/contato` | **Contato & Localização:** Mapa interativo, WhatsApp e canais oficiais | HTML / Blade |
| `/blog` | **Blog:** guias práticos de direitos e serviços em Guapó (posts em `data/blog/*.md`) | Markdown → HTML / Blade |
| `/blog/{slug}` | **Post do blog:** conteúdo, SEO e JSON-LD `BlogPosting` | Markdown → HTML / Blade |

---

## 🎨 Identidade Visual & Paleta Oficial

| Uso | Nome / Conceito | Hex | Aplicação |
| :--- | :--- | :--- | :--- |
| **Primária** | Coral Red | `#F43517` | Botões de ação principais (CTAs), badge "Ao Vivo", títulos de impacto |
| **Secundária** | Warm Orange | `#F36529` | Gradientes quentes, estados de hover, cartões secundários |
| **Terciária / Acento** | Peach Accent | `#EFA162` | Realces no leitor jurídico, bordas e tags |
| **Fundo Suave** | Warm Cream | `#F1D6A9` | Superfícies acolhedoras e avisos litúrgicos |
| **Neutros** | Branco Puro & Grafite | `#FFFFFF` / `#1E293B` | Fundo principal e texto acessível de alto contraste (WCAG AA) |

---

## 📍 Informações Institucionais (Guapó-GO)

- **Razão Social:** Igreja Batista Nacional da Paz de Guapó (CNPJ: `02.930.019/0001-62`)
- **Endereço:** Rua Presidente Kennedy, Qd. 21, Lt. 13 – Centro, Guapó – GO, CEP 75350-000
- **Cultos Regulares:**
  - **Quarta-feira às 19:30:** Culto de Ensino
  - **Domingo às 19:30:** Culto de Celebração da Família
- **Canais:**
  - **Telefone / WhatsApp:** (62) 99870-0089 (`+55 62 99870-0089`)
  - **Instagram:** [@ibnp_guapo](https://instagram.com/ibnp_guapo)
  - **YouTube:** [@ibnpguapo](https://youtube.com/@ibnpguapo)

---

## 📚 Especificações Técnicas (WDLC / SDD)

O desenvolvimento deste portal segue a metodologia **Spec-Driven Development (SDD)**:

- [x] [SPEC-WDLC-F1: Arquitetura de Informação, Mapa do Site e Requisitos](docs/specs/01-arquitetura-informacao-requisitos.md) (Issue #1)
- [x] [SPEC-WDLC-F2: Design System, Prototipagem no Stitch e Acessibilidade](docs/specs/02-design-system-prototipagem.md) (Issue #2)
- [x] [SPEC-WDLC-F3: Transcrição do Estatuto Social em Akoma Ntoso 3.0 XML](docs/specs/03-estatuto-social-akoma-ntoso.md) (Issue #3)
- [ ] WDLC-F3: Transcrição Regimento Akoma Ntoso 3.0 (Issue #4)
- [x] [SPEC-WDLC-F3: Modelagem JSON Schema da Agenda](docs/specs/05-modelagem-agenda-json-schema.md) (Issue #5)
- [x] [SPEC-WDLC-F4: Setup PHP 8.x, Tailwind e Docker](docs/specs/06-setup-aplicacao-php-tailwind.md) (Issue #6)
- [x] [SPEC-WDLC-F4: Parser e Visualizador Akoma Ntoso em PHP](docs/specs/07-parser-visualizador-akoma-ntoso.md) (Issue #7)
- [x] [SPEC-WDLC-F4: Gerador de Calendário .ics](docs/specs/08-programacao-gerador-ical.md) (Issue #8)
- [x] [SPEC-WDLC-F4: Views Blade da Home, Sobre e Contato](docs/specs/09-views-blade-home-sobre-contato.md) (Issue #9)
- [x] [SPEC-WDLC-F5: Suíte PHPUnit e Acessibilidade WCAG 2.1 AA](docs/specs/10-suite-testes-phpunit-acessibilidade.md) (Issue #10)
- [x] [SPEC-WDLC-F6/F7: CI/CD GitHub Actions e Deploy](docs/specs/11-pipeline-cicd-deploy-hostinger-governanca.md) (Issue #11)
- [x] [SPEC 14: Conformidade Google for Nonprofits e Titularidade de Domínio](docs/specs/14-conformidade-google-nonprofits-dominio-titularidade.md)
- [x] [SPEC 15: Conformidade Google Ad Grants — Performance, Navegação Clara, Conteúdo e CTAs](docs/specs/15-conformidade-google-ad-grants-performance-navegacao-ctas.md)
- [x] [SPEC 16: Integração Google Maps Platform, Credenciais e Estilização](docs/specs/16-integracao-google-maps-platform-credenciais-e-estilizacao.md)
- [x] [SPEC 17: Transição da Linguagem Institucional para Foco em Impacto Social e Educação Infantil](docs/specs/17-transicao-linguagem-impacto-social-educacao-infantil.md) (Issue #15)
- [x] [SPEC 18: Transcrição Akoma Ntoso do Regimento Interno e Ativação do Visualizador](docs/specs/18-transcricao-akoma-ntoso-regimento-interno-e-ativacao-visualizador.md)
- [x] [SPEC 19: Conformidade Google for Nonprofits / Ad Grants — Missão Institucional, Atividades e Serviços Evidentes](docs/specs/19-missao-institucional-e-atividades-evidentes-google-nonprofits.md)
- [x] [SPEC 25: Blog da IBNP (guias de direitos e serviços em Guapó)](docs/specs/25-blog-guias-direitos-servicos-guapo.md)
- [x] [SPEC 26: Remoção da Escola Social de Guapó (projeto inexistente)](docs/specs/26-remocao-escola-social.md)
- [ ] [SPEC 27: Campanhas de Doação do Centro Educacional com Asaas](docs/specs/27-campanhas-doacao-centro-educacional-asaas.md) (Epic #18, Issue #19)
- [x] [SPEC 28: Campanha Contínua de Cestas Básicas](docs/specs/28-campanha-cestas-basicas.md)
- [x] [SPEC 29: Adoção Missionária do Centro Educacional (doação mensal)](docs/specs/29-adocao-missionaria.md)
- [x] [SPEC 30: Campanhas Anuais de Missões Estaduais e Mundiais](docs/specs/30-campanhas-de-missoes.md)
