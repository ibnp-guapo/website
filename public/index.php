<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Bramus\Router\Router;

// Cache busting do CSS (ver views/layouts/app.blade.php)
define('IBNP_CSS_VERSION', (string) (@filemtime(__DIR__ . '/assets/css/app.css') ?: '1.0.6'));

$router = new Router();

// Controller de Páginas Institucionais (Blade)
$pageController = new \App\Controllers\PageController();

// Rota 1: Home (Página Inicial)
$router->get('/', function () use ($pageController): void {
    $pageController->home();
});

// Controller de Programação de Cultos e Calendário iCal
$programacaoController = new \App\Controllers\ProgramacaoController();

// Rota 2: Programação & Cultos
$router->get('/programacao', function () use ($programacaoController): void {
    $programacaoController->index();
});

// Rota 3: Download de Calendário (.ics / RFC 5545)
$router->get('/programacao/ical', function () use ($programacaoController): void {
    $programacaoController->ical();
});

// Rota 3.1: Alias com extensão canônica (.ics)
$router->get('/programacao.ics', function () use ($programacaoController): void {
    $programacaoController->ical();
});

// Controller de Documentos Legais (Akoma Ntoso 3.0)
$legalController = new \App\Controllers\LegalDocController();

// Rota 4: Estatuto Social (Visualizador Akoma Ntoso 3.0)
$router->get('/estatuto', function () use ($legalController): void {
    $legalController->estatuto();
});

// Rota 4.1: Download do XML original do Estatuto Social
$router->get('/estatuto/xml', function () use ($legalController): void {
    $legalController->downloadEstatutoXml();
});

// Rota 5: Regimento Interno (Visualizador ou Aviso de Transcrição)
$router->get('/regimento', function () use ($legalController): void {
    $legalController->regimento();
});

// Rota 5.1: Download do XML do Regimento Interno
$router->get('/regimento/xml', function () use ($legalController): void {
    $legalController->downloadRegimentoXml();
});

// Rota 6: Sobre Nós
$router->get('/sobre', function () use ($pageController): void {
    $pageController->sobre();
});

// Rota 7: Contato & Localização
$router->get('/contato', function () use ($pageController): void {
    $pageController->contato();
});

// Rota 8: Ação Social & Projetos Mantidos/Apoiados
$router->get('/acao-social', function () use ($pageController): void {
    $pageController->acaoSocial();
});

// Controller do Coral de Natal (Programa de Desenvolvimento Infantil)
$coralController = new \App\Controllers\CoralNatalController();

// Rota 9: Coral de Natal (Inscrições)
$router->get('/coral-natal', function () use ($coralController): void {
    $coralController->index();
});

// Rota 9.1: Alias institucional
$router->get('/desenvolvimento-infantil/coral-natal', function () use ($coralController): void {
    $coralController->index();
});

// Rota 9.2: Submissão de Inscrição (POST)
$router->post('/coral-natal/inscrever', function () use ($coralController): void {
    $coralController->inscrever();
});

// Rota 10: Guia de Chegada para novos moradores (Spec 24)
$router->get('/guia-de-chegada', function () use ($pageController): void {
    $pageController->guiaDeChegada();
});

// Rota 10.1: Link curto da Comunidade no WhatsApp (bio do Instagram)
$router->get('/comunidade', function () use ($pageController): void {
    $pageController->comunidade();
});

// Controller do Blog (Spec 25)
$blogController = new \App\Controllers\BlogController();

// Rota 11: Blog (lista de posts)
$router->get('/blog', function () use ($blogController): void {
    $blogController->index();
});

// Rota 11.1: Post do blog
$router->get('/blog/([a-z0-9-]+)', function (string $slug) use ($blogController): void {
    $blogController->show($slug);
});

// Controller do Webhook Asaas (Spec 27)
$asaasWebhookController = new \App\Controllers\AsaasWebhookController();

// Rota 12: Webhook da API Asaas (crédito e estorno de doações PIX)
$router->post('/webhooks/asaas', function () use ($asaasWebhookController): void {
    $asaasWebhookController->receber();
});

// Rota 13: Campanha de arrecadação do Centro Educacional (Spec 27)
$router->get('/centro-educacional', function (): void {
    (new \App\Controllers\CentroEducacionalController())->index();
});

// Rota 13.1: Cria a cobrança PIX da doação (POST)
$router->post('/centro-educacional/doar', function (): void {
    (new \App\Controllers\CentroEducacionalController())->doar($_POST);
});

// Quem abre o endereço do formulário direto volta para a campanha
$router->get('/centro-educacional/doar', function (): void {
    header('Location: /centro-educacional', true, 302);
});

// Rota 13.2: QR Code e copia-e-cola de uma doação
$router->get('/centro-educacional/pix/([a-f0-9]+)', function (string $id): void {
    (new \App\Controllers\CentroEducacionalController())->pix($id);
});
$router->get('/centro-educacional/pix/([a-f0-9]+)/situacao', function (string $id): void {
    (new \App\Controllers\CentroEducacionalController())->situacao($id);
});

// Rota 14: Campanha contínua de cestas básicas (Spec 28), no mesmo padrão da rota 13
$router->get('/cestas-basicas', function (): void {
    (new \App\Controllers\CestasBasicasController())->index();
});
$router->post('/cestas-basicas/doar', function (): void {
    (new \App\Controllers\CestasBasicasController())->doar($_POST);
});
$router->get('/cestas-basicas/doar', function (): void {
    header('Location: /cestas-basicas', true, 302);
});
$router->get('/cestas-basicas/pix/([a-f0-9]+)', function (string $id): void {
    (new \App\Controllers\CestasBasicasController())->pix($id);
});
$router->get('/cestas-basicas/pix/([a-f0-9]+)/situacao', function (string $id): void {
    (new \App\Controllers\CestasBasicasController())->situacao($id);
});

// Rota 15: Adoção missionária do Centro Educacional, com doação mensal (Spec 29)
$router->get('/adocao-missionaria', function (): void {
    (new \App\Controllers\AdocaoMissionariaController())->index();
});
$router->post('/adocao-missionaria/adotar', function (): void {
    (new \App\Controllers\AdocaoMissionariaController())->adotar($_POST);
});
$router->get('/adocao-missionaria/adotar', function (): void {
    header('Location: /adocao-missionaria', true, 302);
});
$router->get('/adocao-missionaria/([a-f0-9]{16})', function (string $id): void {
    (new \App\Controllers\AdocaoMissionariaController())->situacao($id);
});
$router->get('/adocao-missionaria/([a-f0-9]{16})/situacao', function (string $id): void {
    (new \App\Controllers\AdocaoMissionariaController())->consulta($id);
});

// Rota 16: Campanha anual de Missões Estaduais (Spec 30), no mesmo padrão da rota 13
$router->get('/missoes-estaduais', function (): void {
    (new \App\Controllers\MissoesEstaduaisController())->index();
});
$router->post('/missoes-estaduais/doar', function (): void {
    (new \App\Controllers\MissoesEstaduaisController())->doar($_POST);
});
$router->get('/missoes-estaduais/doar', function (): void {
    header('Location: /missoes-estaduais', true, 302);
});
$router->get('/missoes-estaduais/pix/([a-f0-9]+)', function (string $id): void {
    (new \App\Controllers\MissoesEstaduaisController())->pix($id);
});
$router->get('/missoes-estaduais/pix/([a-f0-9]+)/situacao', function (string $id): void {
    (new \App\Controllers\MissoesEstaduaisController())->situacao($id);
});

// Rota 17: Campanha anual de Missões Mundiais (Spec 30), no mesmo padrão da rota 13
$router->get('/missoes-mundiais', function (): void {
    (new \App\Controllers\MissoesMundiaisController())->index();
});
$router->post('/missoes-mundiais/doar', function (): void {
    (new \App\Controllers\MissoesMundiaisController())->doar($_POST);
});
$router->get('/missoes-mundiais/doar', function (): void {
    header('Location: /missoes-mundiais', true, 302);
});
$router->get('/missoes-mundiais/pix/([a-f0-9]+)', function (string $id): void {
    (new \App\Controllers\MissoesMundiaisController())->pix($id);
});
$router->get('/missoes-mundiais/pix/([a-f0-9]+)/situacao', function (string $id): void {
    (new \App\Controllers\MissoesMundiaisController())->situacao($id);
});

// Tratamento 404 (Not Found)
$router->set404(function () use ($pageController): void {
    $pageController->notFound();
});

$router->run();

