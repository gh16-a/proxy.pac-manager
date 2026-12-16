<?php

declare(strict_types=1);

namespace App\Controller;

use App\Contracts\PacGeneratorInterface;
use App\Enum\UserRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(UserRole::USER->value)]
class PacPreviewController extends AbstractController
{
    #[Route('/pac-preview', name: 'app_pac_preview')]
    public function pacPreview(PacGeneratorInterface $generator): Response
    {
        return $this->render('dashboard/pac_preview.html.twig', [
            'pac_content' => $generator->generate(),
        ]);
    }
}
