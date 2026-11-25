<?php

namespace App\Controller;

use App\Service\PacGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

class PacController
{
    public function __construct(
        private PacGenerator $generator,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(param: 'app.pac_token')]
        private string $pacToken,
    ) {
    }

    /**
     * Публичный маршрут: браузеры запрашивают PAC без авторизации.
     * Защита — секретный токен в URL, потому что браузер не шлёт cookie сессии
     * за PAC-файлом, а редирект на логин превратил бы PAC в HTML и сломал прокси.
     */
    #[Route('/pac/{token}/proxy.pac', name: 'app_pac')]
    public function pac(Request $request, string $token): Response
    {
        if (!hash_equals($this->pacToken, $token)) {
            throw new AccessDeniedHttpException();
        }

        $content = $this->generator->generate();
        $etag = '"' . hash('sha256', $content) . '"';

        $response = new Response($content, 200, [
            'Content-Type' => 'application/x-ns-proxy-autoconfig',
            'Cache-Control' => 'no-cache', // кэш обязан перепроверить, но 304 сделает это дешёвым
            'ETag' => $etag,
        ]);

        $lastModified = $this->generator->lastModified();
        if ($lastModified !== null) {
            $response->headers->set('Last-Modified', $lastModified->format('D, d M Y H:i:s') . ' GMT');
        }

        if ($response->isNotModified($request)) {
            return $response; // 304 с пустым телом — браузер использует локальную копию
        }

        return $response;
    }

}
