<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\BladeViewRenderer;

final class PageController
{
    /**
     * Convite da Comunidade da IBNP no WhatsApp.
     * Usado no link curto ibnpguapo.org.br/comunidade (bio do Instagram).
     * Se o convite for redefinido no WhatsApp, troque só aqui.
     */
    public const LINK_COMUNIDADE_WHATSAPP = 'https://chat.whatsapp.com/EjrTSzuvmYz8V8qaN9uYEy';

    private BladeViewRenderer $renderer;
    private string $baseDir;

    public function __construct(?BladeViewRenderer $renderer = null, ?string $baseDir = null)
    {
        $this->baseDir = $baseDir ?? dirname(__DIR__, 2);
        
        $viewsPath = "{$this->baseDir}/views";
        $cachePath = "{$this->baseDir}/storage/cache/views";

        $this->renderer = $renderer ?? new BladeViewRenderer($viewsPath, $cachePath);
    }

    /**
     * Link curto /comunidade: redireciona (302, sem cache) para a Comunidade no WhatsApp.
     * 302 de propósito, para que a troca do convite valha na hora.
     */
    public function comunidade(): void
    {
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex');
        header('Location: ' . self::LINK_COMUNIDADE_WHATSAPP, true, 302);
    }

    /**
     * Homepage institucional da IBN da Paz de Guapó
     */
    public function home(): void
    {
        $agendaFile = "{$this->baseDir}/data/programacao/agenda.json";
        $agenda = file_exists($agendaFile) ? json_decode((string) file_get_contents($agendaFile), true) : [];

        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.home', [
            'agenda' => $agenda,
            'currentRoute' => '/',
        ]);
    }

    /**
     * Página Sobre Nós: história, visão bíblica e liderança
     */
    public function sobre(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.sobre', [
            'currentRoute' => '/sobre',
        ]);
    }

    /**
     * Página de Contato e Localização em Guapó-GO
     */
    public function contato(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.contato', [
            'currentRoute' => '/contato',
        ]);
    }

    /**
     * Página de Ação Social: projetos mantidos (Guapó) e apoiados (Angola)
     */
    public function acaoSocial(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.acao-social', [
            'currentRoute' => '/acao-social',
        ]);
    }

    /**
     * Guia de Chegada para novos moradores de Guapó (Spec 24)
     */
    public function guiaDeChegada(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.guia-de-chegada', [
            'currentRoute' => '/guia-de-chegada',
        ]);
    }

    /**
     * Página de erro 404 (Not Found)
     */
    public function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderer->render('pages.404', [
            'currentRoute' => null,
        ]);
    }
}
