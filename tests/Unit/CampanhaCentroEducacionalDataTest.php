<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Dado canônico da campanha do Centro Educacional (Spec 27, seção 2).
 * O JSON Schema é aplicado no CI por scripts/validate_centro_educacional.py.
 */
final class CampanhaCentroEducacionalDataTest extends TestCase
{
    private const AMBIENTES = [
        'hall' => 242282,
        'recepcao' => 439254,
        'sala-maior-1' => 439254,
        'sala-maior-2' => 439254,
        'sala-maior-3' => 439254,
        'sala-maior-4' => 439254,
        'sala-menor-1' => 381523,
        'sala-menor-2' => 381523,
        'sala-menor-3' => 381523,
    ];

    private const METAS_POR_MATERIAL = [
        'porcelanato' => 1907424,
        'argamassa' => 554700,
        'rejunte' => 23633,
        'selador' => 110544,
        'tinta' => 425068,
        'kit-porta' => 540592,
        'esmalte' => 21160,
    ];

    /** @var array<string, mixed> */
    private array $campanha;

    protected function setUp(): void
    {
        $json = (string) file_get_contents(dirname(__DIR__, 2) . '/data/centro-educacional/campanha.json');
        $this->campanha = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testAmbientesEMateriaisSeguemAOrdemCanonica(): void
    {
        $this->assertSame(array_keys(self::AMBIENTES), array_column($this->campanha['ambientes'], 'id'));
        $this->assertSame(array_keys(self::METAS_POR_MATERIAL), array_column($this->campanha['materiais'], 'id'));
    }

    public function testMetasSomamOTotalDaCampanha(): void
    {
        $precos = array_column($this->campanha['materiais'], 'precoCentavos', 'id');
        $porMaterial = array_fill_keys(array_keys(self::METAS_POR_MATERIAL), 0);

        foreach ($this->campanha['ambientes'] as $ambiente) {
            foreach ($ambiente['itens'] as $item) {
                $celula = "{$ambiente['id']}/{$item['material']}";
                $this->assertIsInt($item['metaCentavos'], $celula);
                $this->assertSame((int) round($item['quantidade'] * $precos[$item['material']]), $item['metaCentavos'], $celula);
                $porMaterial[$item['material']] += $item['metaCentavos'];
            }

            $this->assertSame(self::AMBIENTES[$ambiente['id']], $ambiente['metaCentavos']);
            $this->assertSame($ambiente['metaCentavos'], array_sum(array_column($ambiente['itens'], 'metaCentavos')));
        }

        $this->assertSame(self::METAS_POR_MATERIAL, $porMaterial);
        $this->assertSame(3583121, $this->campanha['metaCentavos']);
        $this->assertSame(3583121, array_sum($porMaterial));
    }

    public function testApenasOHallNaoLevaPortaNemEsmalte(): void
    {
        foreach ($this->campanha['ambientes'] as $ambiente) {
            $materiais = array_column($ambiente['itens'], 'material');
            $esperado = array_keys(self::METAS_POR_MATERIAL);

            $this->assertSame($ambiente['id'] === 'hall' ? array_slice($esperado, 0, 5) : $esperado, $materiais);
        }
    }
}
