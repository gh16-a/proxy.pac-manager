<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\VersionService;
use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class HealthyController
{
    #[Route('/api/health', name: 'app_health')]
    public function health(VersionService $versionService): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
            'version' => $versionService->getVersion(),
            'timestamp' => (new DateTimeImmutable())->format(DateTimeInterface::ISO8601),
        ]);
    }
}
