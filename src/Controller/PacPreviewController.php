<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Contracts\PacGeneratorInterface;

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

