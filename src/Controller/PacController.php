<?php

namespace App\Controller;

use App\Service\PacGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

class PacController
{
    public function __construct(
        private PacGenerator $generator,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(param: 'app.pac_token')]
        private string $pacToken,
    ) {}

    /**
     * Публичный маршрут: браузеры запрашивают PAC без авторизации.
     * Защита — секретный токен в URL, потому что браузер не шлёт cookie сессии
     * за PAC-файлом, а редирект на логин превратил бы PAC в HTML и сломал прокси.
     */
    #[Route('/pac/{token}/proxy.pac', name: 'app_pac')]
    public function pac(string $token): Response
    {
        if (!hash_equals($this->pacToken, $token)) {
            // 403 без редиректа: для PAC честный отказ лучше страницы логина
            throw new AccessDeniedHttpException();
        }

        return new Response($this->generator->generate(), 200, [
            'Content-Type' => 'application/x-ns-proxy-autoconfig',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
