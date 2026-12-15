<?php

declare(strict_types=1);

namespace App\Controller;

use App\Contracts\PacGeneratorInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class PacController
{
    public function __construct(
        private PacGeneratorInterface $generator,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(param: 'app.pac_token')]
        private string $pacToken,
    ) {}

    /**
     * Публичный маршрут: браузеры запрашивают PAC без авторизации.
     * Защита — секретный токен в URL, потому что браузер не шлёт cookie сессии
     * за PAC-файлом, а редирект на логин превратил бы PAC в HTML и сломал прокси.
     */
    #[Route(
        '/pac/{token}/{filename}',
        name: 'app_pac',
        requirements: ['filename' => '[A-Za-z0-9._-]+\.(?:pac|dat)'],
    )]
    public function pac(Request $request, string $token, string $filename, ParameterBagInterface $params): Response
    {
        if (!hash_equals($params->get('app.pac.filename'), $filename)) {
            throw new NotFoundHttpException('Unknown PAC filename');
        }

        if (!hash_equals($this->pacToken, $token)) {
            throw new NotFoundHttpException('Unknown PAC token');
        }

        $response = new Response('', 200, [
            'Content-Type' => 'application/x-ns-proxy-autoconfig',
        ]);

        $response->setEtag($this->generator->eTag());
        $response->setPublic();
        $response->headers->addCacheControlDirective('no-cache', true);

        if ($response->isNotModified($request)) {
            return $response; // 304 с пустым телом — браузер использует локальную копию
        }

        $response->setContent($this->generator->generate());

        return $response;
    }
}
