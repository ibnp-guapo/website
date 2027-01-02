<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\ProgramacaoController;
use PHPUnit\Framework\TestCase;

final class ProgramacaoRoutesTest extends TestCase
{
    private ProgramacaoController $controller;

    protected function setUp(): void
    {
        $this->controller = new ProgramacaoController();
    }

    public function testProgramacaoRendersHtmlWithServicesAndSchemaOrg(): void
    {
        ob_start();
        $this->controller->index();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Encontros Comunitários & Programação Aberta', $output);
        $this->assertStringNotContainsString('Cultos & Encontros de Fé', $output);
        $this->assertStringContainsString('Encontro de Ensino & Formação de Valores', $output);
        $this->assertStringNotContainsString('(manhã)', $output);
        $this->assertStringNotContainsString('(noite)', $output);
        $this->assertStringNotContainsString('9:00 às 10:30', $output);
        $this->assertStringContainsString('Quero visitar: fale com a gente', $output);
        $this->assertStringContainsString('wa.me/5562998700089?text=Ol%C3%A1!%20Quero%20visitar%20a%20IBNP', $output);
        $this->assertStringContainsString('Encontro Comunitário de Celebração & Acolhimento', $output);
        $this->assertStringNotContainsString('Culto de Ensino', $output);
        $this->assertStringNotContainsString('Culto de Celebração', $output);
        $this->assertStringNotContainsString('Celebração da Família', $output);
        $this->assertStringContainsString('19:30 às 21:00', $output);
        $this->assertStringContainsString('90 min', $output);
        $this->assertStringContainsString('application/ld+json', $output);
        $this->assertStringContainsString('https://schema.org', $output);
        $this->assertStringContainsString('calendar.google.com/calendar/render', $output);
        $this->assertStringContainsString('/programacao/ical', $output);

        // Deve estender layouts.app com tokens Stitch e elementos canônicos
        $this->assertStringContainsString('IBNP', $output);
        $this->assertStringContainsString('/assets/images/logo-ibnp.png', $output);
        $this->assertStringContainsString('Plus Jakarta Sans', $output);
        $this->assertStringContainsString('material-symbols-outlined', $output);
        $this->assertStringContainsString('02.930.019/0001-62', $output);
        $this->assertStringContainsString('elevation-warm-1', $output);

        // Não deve conter menção a transmissão ao vivo nem artefatos de heredoc legados
        $this->assertStringNotContainsString('Transmissão ao Vivo', $output);
        $this->assertStringNotContainsString('>P</span>', $output);
        $this->assertStringNotContainsString('family=Inter', $output);
        $this->assertStringNotContainsString('bg-slate-900', $output);
    }

    public function testSchemaEventTemCamposExigidosPeloGoogle(): void
    {
        ob_start();
        $this->controller->index();
        $output = (string) ob_get_clean();

        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $output, $m);
        $this->assertNotEmpty($m, 'JSON-LD de eventos não encontrado');
        $data = json_decode($m[1], true);
        $this->assertIsArray($data);

        foreach ($data['@graph'] as $evento) {
            $this->assertSame('Event', $evento['@type']);
            foreach (['startDate', 'endDate', 'image', 'offers', 'performer', 'location'] as $campo) {
                $this->assertArrayHasKey($campo, $evento, "Campo {$campo} ausente");
            }
            $inicio = new \DateTimeImmutable($evento['startDate']);
            $this->assertGreaterThan(new \DateTimeImmutable('now'), new \DateTimeImmutable($evento['endDate']));
            $this->assertContains($inicio->format('N'), ['3', '7']);
            $this->assertSame('0', $evento['offers']['price']);
        }
    }

    public function testProximaOcorrenciaVaiParaODomingoCertoNoFuso(): void
    {
        $culto = $this->controller->loadAgenda()->cultosRegulares[1]; // domingo 19:30, 90 min
        $tz = 'America/Sao_Paulo';

        // Segunda-feira -> próximo domingo
        [$i, $f] = $this->controller->proximaOcorrencia($culto, $tz, new \DateTimeImmutable('2026-12-07 15:00', new \DateTimeZone($tz)));
        $this->assertSame('2026-12-13T19:30:00-03:00', $i->format('c'));
        $this->assertSame('2026-12-13T21:00:00-03:00', $f->format('c'));

        // Domingo durante o encontro -> hoje
        [$i] = $this->controller->proximaOcorrencia($culto, $tz, new \DateTimeImmutable('2026-12-13 20:00', new \DateTimeZone($tz)));
        $this->assertSame('2026-12-13T19:30:00-03:00', $i->format('c'));

        // Domingo depois do encontro -> domingo seguinte
        [$i] = $this->controller->proximaOcorrencia($culto, $tz, new \DateTimeImmutable('2026-12-13 21:30', new \DateTimeZone($tz)));
        $this->assertSame('2026-12-20T19:30:00-03:00', $i->format('c'));
    }

    public function testProximaOcorrenciaDaQuartaFeira(): void
    {
        $culto = $this->controller->loadAgenda()->cultosRegulares[0]; // quarta-feira 19:30
        $tz = 'America/Sao_Paulo';

        [$i, $f] = $this->controller->proximaOcorrencia($culto, $tz, new \DateTimeImmutable('2027-01-02 12:00', new \DateTimeZone($tz)));
        $this->assertSame('2027-01-06T19:30:00-03:00', $i->format('c'));
        $this->assertSame('2027-01-06T21:00:00-03:00', $f->format('c'));
    }

    public function testLoadAgendaReturnsValidData(): void
    {
        $agenda = $this->controller->loadAgenda();
        $this->assertSame('Igreja Batista Nacional da Paz de Guapó', $agenda->nomeOrganizacao);
        $this->assertCount(2, $agenda->cultosRegulares);

        $this->assertSame(['quarta-feira', 'domingo'], array_map(static fn ($c) => $c->diaSemana, $agenda->cultosRegulares));
        foreach ($agenda->cultosRegulares as $culto) {
            $this->assertSame(90, $culto->duracaoMinutos);
            $this->assertFalse($culto->transmissaoAoVivo);
            $this->assertSame('19:30', $culto->horario);
            $this->assertSame('21:00', $culto->getHorarioFim());
        }
    }
}
