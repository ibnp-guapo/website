<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\PageController;
use PHPUnit\Framework\TestCase;

final class PageRoutesTest extends TestCase
{
    private PageController $controller;

    protected function setUp(): void
    {
        $this->controller = new PageController();
    }

    public function testHomeRendersBladeViewWithEssentialSections(): void
    {
        ob_start();
        $this->controller->home();
        $output = (string) ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('IBNP', $output);
        $this->assertStringContainsString('Guapó', $output);
        $this->assertStringContainsString('Encontros da Semana', $output);
        $this->assertStringNotContainsString('Cultos da Semana', $output);
        $this->assertStringNotContainsString('Encontro de Ensino & Formação de Valores', $output);
        $this->assertStringContainsString('Encontro Comunitário de Celebração & Acolhimento (manhã)', $output);
        $this->assertStringContainsString('Encontro Comunitário de Celebração & Acolhimento (noite)', $output);
        $this->assertStringContainsString('Domingo às 9:00', $output);
        $this->assertStringNotContainsString('Quarta-feira', $output);
        $this->assertStringContainsString('Encontro Comunitário de Celebração & Acolhimento', $output);
        $this->assertStringNotContainsString('Celebração da Família', $output);
        $this->assertStringNotContainsString('EBD', $output);
        $this->assertStringNotContainsString('Ministério Infantil', $output);
        $this->assertStringContainsString('19:30 às 21:00', $output);
        $this->assertStringContainsString('Estatuto Social', $output);
        $this->assertStringContainsString('Regimento Interno', $output);
        $this->assertStringNotContainsString('Akoma Ntoso', $output);
        $this->assertStringContainsString('wa.me/5562998700089', $output);
        $this->assertStringContainsString('/assets/images/logo-ibnp.png', $output);

        // Validações da seção e links da Ação Social e Ministérios (Spec 15, Spec 20 e Spec 26)
        // Spec 26: a Escola Social de Guapó não existe e não pode aparecer no site.
        $this->assertStringContainsString('Ação Social em Guapó', $output);
        $this->assertStringContainsString('Natal Sem Fome', $output);
        $this->assertStringContainsString('Coral de Natal Infantil', $output);
        $this->assertStringContainsString('/acao-social', $output);
        $this->assertStringNotContainsString('https://social.ibnpguapo.org.br/', $output);
        $this->assertStringNotContainsString('Escola Social', $output);
        $this->assertStringNotContainsString('escola-social', $output);
        $this->assertStringNotContainsString('Contraturno Escolar', $output);
        $this->assertStringNotContainsString('Centro Comunitário', $output);
        $this->assertStringContainsString('Educação Infantil', $output);
        $this->assertStringContainsString('child_care', $output);

        // Conformidade Ad Grants: ausência estrita de termos de "em construção/obras"
        $this->assertStringNotContainsString('construction', $output);
        $this->assertStringNotContainsString('Projeto em Construção', $output);
        $this->assertStringNotContainsString('Estrutura em Obras', $output);
        $this->assertStringNotContainsString('em obras', mb_strtolower($output));
        $this->assertStringNotContainsString('lh3.googleusercontent.com', $output);

        // Validação de Iniciativas Comunitárias e Impacto Social (Spec 17 - Issue #15)
        $this->assertStringContainsString('Planeje sua Visita', $output);
        $this->assertStringContainsString('Iniciativas Comunitárias & Desenvolvimento Infantil', $output);
        $this->assertStringContainsString('Paz Kids (Programa de Desenvolvimento Infantil)', $output);
        $this->assertStringContainsString('Iniciativa Cultural & Musical', $output);
        $this->assertStringContainsString('Acolhimento & Fortalecimento de Famílias', $output);
        $this->assertStringContainsString('Ação Social Comunitária', $output);
        $this->assertStringContainsString('Atendimento Pastoral', $output);
        $this->assertStringContainsString('Pedido de Oração', $output);
        $this->assertStringContainsString('Apoio Social / Doações & Parcerias Mantenedoras via PIX', $output);
        $this->assertStringNotContainsString('Dízimos e Ofertas via PIX', $output);

        // Validações de titularidade de domínio e canais institucionais (Spec 14 - Google for Nonprofits)
        $this->assertStringContainsString('ibnpguapo.org.br', $output);
        $this->assertStringContainsString('contato@ibnpguapo.org.br', $output);
        $this->assertStringContainsString('operados oficialmente pela Igreja Batista Nacional da Paz de Guapó', $output);

        // Validações de Missão e Atividades Evidentes (Spec 19 - Google for Nonprofits / Ad Grants)
        $this->assertStringContainsString('Nossa Missão & Propósito Social', $output);
        $this->assertStringContainsString('Organização Sem Fins Lucrativos', $output);
        $this->assertStringContainsString('02.930.019/0001-62', $output);
        $this->assertStringContainsString('A Quem Servimos', $output);
        $this->assertStringContainsString('Atividades e Serviços em Destaque', $output);
        $this->assertStringContainsString('crianças de 0 a 11 anos', $output);
        $this->assertStringContainsString('famílias de Guapó', $output);
    }

    public function testSobreRendersHistoryAndCbnAffiliation(): void
    {
        ob_start();
        $this->controller->sobre();
        $output = (string) ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Sobre a IBNP', $output);
        $this->assertStringContainsString('14 de janeiro de 1999', $output);
        $this->assertStringContainsString('Convenção Batista Nacional (CBN)', $output);
        $this->assertStringContainsString('ORMIBAN', $output);
        $this->assertStringContainsString('02.930.019/0001-62', $output);
        $this->assertStringContainsString('/assets/images/logo-ibnp.png', $output);
        $this->assertStringContainsString('material-symbols-outlined', $output);
        $this->assertStringContainsString('menu_book', $output);
        $this->assertStringContainsString('auto_awesome', $output);
        $this->assertStringContainsString('cross', $output);
        $this->assertStringContainsString('diversity_1', $output);
        $this->assertStringContainsString('account_balance', $output);
        $this->assertStringContainsString('assignment', $output);
        $this->assertStringContainsString('elevation-warm-1', $output);

        // Responsabilidade social (Spec 26: sem Escola Social, que não existe)
        $this->assertStringContainsString('Responsabilidade Social', $output);
        $this->assertStringNotContainsString('Escola Social', $output);
        $this->assertStringContainsString('/acao-social', $output);
        $this->assertStringNotContainsString('https://social.ibnpguapo.org.br/', $output);
        $this->assertStringNotContainsString('construction', $output);
        $this->assertStringNotContainsString('construção e estruturação', $output);
        $this->assertStringNotContainsString('em obras', mb_strtolower($output));

        // Missão, Visão e A Quem Servimos (Spec 19 - Google for Nonprofits / Ad Grants)
        $this->assertStringContainsString('Missão, Visão e A Quem Servimos', $output);
        $this->assertStringContainsString('Nossa Missão', $output);
        $this->assertStringContainsString('Nossa Visão', $output);
        $this->assertStringContainsString('A Quem Servimos', $output);
        $this->assertStringContainsString('Demonstrativo Anual de Atividades & Transparência', $output);
        $this->assertStringContainsString('Prestação de Contas & Governança Aberta', $output);

        // Ficha Cadastral e Jurídica (Spec 14 - Google for Nonprofits)
        $this->assertStringContainsString('Ficha Cadastral e Transparência Jurídica', $output);
        $this->assertStringContainsString('Razão Social Oficial', $output);
        $this->assertStringContainsString('322-0 - Organização Religiosa', $output);
        $this->assertStringContainsString('contato@ibnpguapo.org.br', $output);
        $this->assertStringContainsString('ibnpguapo.org.br', $output);

        // Garante ausência de classes e emojis legados
        $this->assertStringNotContainsString('bg-slate-900', $output);
        $this->assertStringNotContainsString('bg-ibnp-primary', $output);
        $this->assertStringNotContainsString('text-ibnp-primary', $output);
        $this->assertStringNotContainsString('border-slate-200', $output);
        $this->assertStringNotContainsString('📖', $output);
        $this->assertStringNotContainsString('🕊️', $output);
        $this->assertStringNotContainsString('✝️', $output);
        $this->assertStringNotContainsString('🤝', $output);
        $this->assertStringNotContainsString('🏛️', $output);
        $this->assertStringNotContainsString('📋', $output);
    }

    public function testContatoRendersLocationAndChannels(): void
    {
        ob_start();
        $this->controller->contato();
        $output = (string) ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Entre em Contato Conosco', $output);
        $this->assertStringContainsString('Rua Presidente Kennedy, Qd. 21, Lt. 13', $output);
        $this->assertStringContainsString('(62) 99870-0089', $output);
        $this->assertStringContainsString('contato@ibnpguapo.org.br', $output);
        $this->assertStringContainsString('mailto:contato@ibnpguapo.org.br', $output);
        $this->assertStringContainsString('ibnpguapo.org.br', $output);
        $this->assertStringContainsString('@ibnp_guapo', $output);
        $this->assertStringContainsString('@ibnpguapo', $output);
        $this->assertStringContainsString('google.com/maps?q=IBNP+Guap%C3%B3', $output);
        $this->assertStringContainsString('material-symbols-outlined', $output);
        $this->assertStringContainsString('church', $output);
        $this->assertStringContainsString('chat', $output);
        $this->assertStringContainsString('call', $output);
        $this->assertStringContainsString('directions', $output);
        $this->assertStringContainsString('photo_camera', $output);
        $this->assertStringContainsString('play_circle', $output);
        $this->assertStringContainsString('elevation-warm-1', $output);

        // Garante ausência de classes e emojis legados
        $this->assertStringNotContainsString('bg-slate-900', $output);
        $this->assertStringNotContainsString('bg-ibnp-primary', $output);
        $this->assertStringNotContainsString('border-slate-200', $output);
        $this->assertStringNotContainsString('📍', $output);
        $this->assertStringNotContainsString('🏛️', $output);
        $this->assertStringNotContainsString('💬', $output);
        $this->assertStringNotContainsString('📞', $output);
        $this->assertStringNotContainsString('📸', $output);
        $this->assertStringNotContainsString('▶️', $output);
    }

    public function testNotFoundRendersStitchViewWithoutLegacyArtifacts(): void
    {
        ob_start();
        $this->controller->notFound();
        $output = (string) ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Página Não Encontrada', $output);
        $this->assertStringContainsString('Erro 404', $output);
        $this->assertStringContainsString('Voltar para o Início', $output);
        $this->assertStringContainsString('Ver Programação', $output);
        $this->assertStringContainsString('material-symbols-outlined', $output);
        $this->assertStringContainsString('travel_explore', $output);
        $this->assertStringContainsString('home', $output);
        $this->assertStringContainsString('calendar_month', $output);
        $this->assertStringContainsString('elevation-warm-1', $output);

        // Garante ausência de classes e emojis legados
        $this->assertStringNotContainsString('🕊️', $output);
        $this->assertStringNotContainsString('bg-slate-100', $output);
        $this->assertStringNotContainsString('bg-ibnp-primary', $output);
        $this->assertStringNotContainsString('border-slate-200', $output);
    }

    public function testGoogleTagIsPresentInLayout(): void
    {
        ob_start();
        $this->controller->home();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-4BJ1SVS90P', $output);
        $this->assertStringContainsString("gtag('config', 'G-4BJ1SVS90P');", $output);
        $this->assertStringContainsString("gtag('config', 'AW-18472451188');", $output);
        $this->assertStringContainsString("gtag('event', 'conversion'", $output);
        $this->assertStringNotContainsString('AW-18472451188/J9UECKfm5IMdEPT4rOhE', $output);
        $this->assertStringContainsString('AW-18472451188/c2YECKeizsAdEPT4rOhE', $output);
        $this->assertStringNotContainsString('AW-18472451188/xARLCOaizsAdEPT4rOhE', $output, 'A conversão "Ver rota" foi excluída no Google Ads.');
        $this->assertStringContainsString('gtagReportConversionContato', $output);
        $this->assertStringNotContainsString('gtagReportConversionVerRota', $output);
        $this->assertSame(1, substr_count($output, 'googletagmanager.com/gtag/js'), 'O script da tag do Google deve ser incluído exatamente uma vez.');
        $this->assertSame(2, substr_count($output, 'G-4BJ1SVS90P'), 'O ID do GA4 deve aparecer no src e no config.');
        $this->assertGreaterThanOrEqual(2, substr_count($output, 'AW-18472451188'), 'O ID do Ads deve aparecer no config e no snippet de conversão Contato.');
    }

    public function testAcaoSocialRendersBladeViewWithProjects(): void
    {
        ob_start();
        $this->controller->acaoSocial();
        $output = (string) ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Ação Social', $output);
        $this->assertStringContainsString('Ações Sociais em Guapó', $output);
        $this->assertStringContainsString('id="natal-sem-fome"', $output);
        $this->assertStringNotContainsString('Escola Infantil em Guapó', $output);
        $this->assertStringNotContainsString('Escola Social', $output);
        $this->assertStringNotContainsString('Mantenedores', $output);
        $this->assertStringContainsString('Escola Nova Esperança', $output);
        $this->assertStringContainsString('Angola', $output);
        $this->assertStringContainsString('Guapó', $output);
        $this->assertStringContainsString('Apoiadores', $output);
        $this->assertStringContainsString('ofertas mensais', $output);
        $this->assertStringNotContainsString('https://social.ibnpguapo.org.br/', $output);

        // Validações da parceria e portal oficial da Escola Nova Esperança (Angola) - Spec 22
        $this->assertStringContainsString('https://social.imne.ao/', $output);
        $this->assertStringContainsString('target="_blank"', $output);
        $this->assertStringContainsString('rel="noopener noreferrer"', $output);
        $this->assertStringContainsString('Conhecer o Projeto', $output);
        $this->assertStringContainsString('IMNE', $output);

        // Registro fotográfico oficial do projeto em Angola - Spec 23
        $this->assertStringContainsString('/assets/images/escola-nova-esperanca-angola.jpg', $output);
        $this->assertStringContainsString('Escola Nova Esperança em Angola', $output);
    }

    public function testGuiaDeChegadaRendersGuideForNewResidents(): void
    {
        ob_start();
        $this->controller->guiaDeChegada();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Guia de Chegada', $output);
        $this->assertStringContainsString('Primeiros passos', $output);
        foreach (['id="documentos"', 'id="saude"', 'id="escola"', 'id="assistencia"', 'id="trabalho"', 'id="titulo"', 'id="moradia"', 'id="transporte"'] as $secao) {
            $this->assertStringContainsString($secao, $output);
        }
        $this->assertStringContainsString('Cadastro Único', $output);
        $this->assertStringContainsString('tel:192', $output);
        $this->assertStringContainsString('tel:121', $output);
        $this->assertStringContainsString('wa.me/5562998700089', $output);
        $this->assertStringContainsString('Como a IBNP pode ajudar', $output);

        // Matrícula da rede estadual e lista de escolas públicas de Guapó (sem datas que vencem)
        $this->assertStringContainsString('https://matricula.go.gov.br/', $output);
        $this->assertStringContainsString('EJA', $output);
        $this->assertStringNotContainsString('Matrícula 2027', $output);
        $this->assertStringContainsString('Escola Municipal Dona Sanita', $output);
        $this->assertStringContainsString('Colégio Estadual de Posselândia', $output);
        $this->assertStringContainsString('Ver as escolas públicas de Guapó (14)', $output);
        $this->assertStringContainsString('CMEI Geralda Rodrigues Novantino', $output);
        $this->assertStringContainsString('educacaoecultura@guapo.go.gov.br', $output);
        $this->assertStringContainsString('(62) 3552-8031', $output);
        $this->assertStringContainsString('guapo.go.gov.br/estrutura/secretaria-de-educacao-e-cultura', $output);
        $this->assertStringNotContainsString('qedu.org.br', $output);
        $this->assertStringContainsString('goiania.go.gov.br/sing_servicos/cadastro-para-vagas-de-emprego', $output);
        $this->assertStringContainsString('Sine Fácil', $output);
        $this->assertStringContainsString('Rua São Salvador, Qd. 25, Lt. 10, Centro', $output);
        $this->assertStringContainsString('Rua Edéia, Qd. 07, Lt. 19, Centro', $output);
        $this->assertStringContainsString('href="tel:+556235522090"', $output);
        $this->assertStringContainsString('Departamento de Habitação', $output);
        $this->assertStringContainsString('Programa Criança Feliz', $output);
        $this->assertStringContainsString('https://gemul-guapo.com.br/matricula/', $output);
        $this->assertStringContainsString('Para confirmar a matrícula, leve cópia (xerox) de:', $output);
        $this->assertStringContainsString('RG, CPF e título de eleitor do responsável', $output);
        $this->assertStringContainsString('tel:+5562999982720', $output);
        $this->assertStringNotContainsString('matricule assim mesmo', $output);
        $this->assertStringContainsString('A IBNP ajuda você a fazer a solicitação on-line', $output);
        $this->assertStringContainsString('Serviços pela internet:', $output);
        $this->assertStringContainsString('https://www.sitpass.com.br/paravoce/cartaodebitocredito', $output);
        $this->assertStringContainsString('https://www.rmtcgoiania.com.br/', $output);
        $this->assertStringContainsString('tel:08006482222', $output);
        $this->assertStringContainsString(rawurlencode('preciso de ajuda para fazer a matrícula'), $output);

        // SEO: canonical, Open Graph e dados estruturados
        $this->assertStringContainsString('<link rel="canonical" href="https://ibnpguapo.org.br/guia-de-chegada">', $output);
        $this->assertStringContainsString('og:image" content="https://ibnpguapo.org.br/assets/images/og-guia-de-chegada.jpg"', $output);
        $this->assertStringContainsString('twitter:card', $output);
        $this->assertStringContainsString('index, follow', $output);
        $this->assertMatchesRegularExpression('/<script type="application\/ld\+json">(.+?)<\/script>/s', $output);
        preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $output, $ld);
        $schema = json_decode($ld[1], true);
        $this->assertIsArray($schema);
        $tipos = array_column($schema['@graph'], '@type');
        $this->assertSame(['WebPage', 'BreadcrumbList', 'HowTo', 'Church'], $tipos);
        $this->assertCount(6, $schema['@graph'][2]['step']);
        $this->assertFileExists(__DIR__ . '/../../public/assets/images/og-guia-de-chegada.jpg');
        $this->assertStringContainsString('<loc>https://ibnpguapo.org.br/guia-de-chegada</loc>', (string) file_get_contents(__DIR__ . '/../../public/sitemap.xml'));
        $this->assertStringContainsString('Sitemap: https://ibnpguapo.org.br/sitemap.xml', (string) file_get_contents(__DIR__ . '/../../public/robots.txt'));
        $this->assertStringContainsString('/assets/images/logo-ibnp.png', $output);

        // Links externos sempre em nova aba e seguros
        preg_match_all('/<a href="https?:[^"]+"([^>]*)>/', $output, $externos);
        foreach ($externos[1] as $attrs) {
            $this->assertStringContainsString('noopener noreferrer', $attrs);
        }

        // Ad Grants: sem termos de "em construção"
        $this->assertStringNotContainsString('construction', $output);
        $this->assertStringNotContainsString('em obras', mb_strtolower($output));
    }

    public function testHomeLinksToGuiaDeChegada(): void
    {
        ob_start();
        $this->controller->home();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('href="/guia-de-chegada"', $output);
        $this->assertStringContainsString('Chegou agora em Guapó?', $output);
        $this->assertStringContainsString('<link rel="canonical" href="https://ibnpguapo.org.br/">', $output);
    }
}
