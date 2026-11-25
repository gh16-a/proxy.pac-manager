<?php

namespace App\Controller;

use App\Entity\ProxyServer;
use App\Form\ProxyServerType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_USER')]
class ProxyServerController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[Route('/proxies', name: 'app_proxy_index')]
    public function index(Request $request): Response
    {
        $proxy = new ProxyServer();
        $form = $this->createForm(ProxyServerType::class, $proxy, ['add_active' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($proxy);
            $this->em->flush();
            $this->addFlash('success', 'flash.proxy_added');

            return $this->redirectToRoute('app_proxy_index');
        }

        return $this->render('proxy/index.html.twig', [
            'proxies' => $this->em->getRepository(ProxyServer::class)->findBy([], ['name' => 'ASC']),
            'form' => $form,
        ]);
    }

    #[Route('/proxies/{id}/edit', name: 'app_proxy_edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, ProxyServer $proxy): Response
    {
        $form = $this->createForm(ProxyServerType::class, $proxy);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', 'flash.proxy_saved');
            return $this->redirectToRoute('app_proxy_edit', ['id' => $proxy->getId()]);
        }

        return $this->render('proxy/edit.html.twig', [
            'proxy' => $proxy,
            'form' => $form,
        ]);
    }

    #[Route('/proxies/{id}/delete', name: 'app_proxy_delete', methods: ['POST'])]
    public function delete(Request $request, ProxyServer $proxy): Response
    {
        if ($this->isCsrfTokenValid('delete_proxy_' . $proxy->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($proxy);
            $this->em->flush();
            $this->addFlash('success', 'flash.proxy_deleted');
        }

        return $this->redirectToRoute('app_proxy_index');
    }

    #[Route('/proxies/{id}/toggle', name: 'app_proxy_toggle', methods: ['POST'])]
    public function toggle(Request $request, ProxyServer $proxy): Response
    {
        if ($this->isCsrfTokenValid('toggle_proxy_' . $proxy->getId(), (string) $request->request->get('_token'))) {
            $proxy->setActive(!$proxy->isActive());
            $this->em->flush();
        }

        return $this->redirectToRoute('app_proxy_index');
    }

}
