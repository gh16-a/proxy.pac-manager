<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ProxyServer;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(UserRole::USER->value)]
final class ProxyDictionaryApiController extends AbstractController
{
    #[Route('/api/proxy-dictionary', name: 'api_proxy_dictionary', methods: ['GET'])]
    public function dictionary(EntityManagerInterface $em): JsonResponse
    {
        $proxies = $em->getRepository(ProxyServer::class)->findBy([], ['name' => 'ASC']);

        return $this->json(array_map(function (ProxyServer $p) {
            return [
                'id' => $p->getId(),
                'scheme' => $p->getScheme(),
                'host' => $p->getHost(),
                'port' => $p->getPort(),
                'name' => $p->getName(),
                'comment' => $p->getComment(),
                // ссылка на редактирование
                'url' => $this->generateUrl('app_proxy_edit', ['id' => $p->getId()]),
            ];
        }, $proxies));
    }
}
