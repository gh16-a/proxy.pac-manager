<?php

namespace App\Controller;

use App\Service\PacGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PacController
{
    public function __construct(private PacGenerator $generator) {}

    /**
     * Публичный маршрут: браузеры запрашивают proxy.pac без авторизации.
     */
    #[Route('/proxy.pac', name: 'app_pac')]
    public function pac(): Response
    {
        return new Response($this->generator->generate(), 200, [
            'Content-Type' => 'application/x-ns-proxy-autoconfig',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
