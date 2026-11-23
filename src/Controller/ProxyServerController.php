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
        $form = $this->createProxyForm($proxy);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($proxy);
            $this->em->flush();
            $this->addFlash('success', 'Прокси добавлен.');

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
            $this->addFlash('success', 'Прокси и домены сохранены.');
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
            $this->addFlash('success', 'Прокси удалён вместе со связанными правилами.');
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

    private function createProxyForm(ProxyServer $proxy): \Symfony\Component\Form\FormInterface
    {
        return $this->createFormBuilder($proxy, ['attr' => ['class' => 'row gx-2 gy-2 align-items-end']])
            ->add('name', TextType::class, [
                'label' => 'Название',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('host', TextType::class, [
                'label' => 'Хост / IP',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('port', IntegerType::class, [
                'label' => 'Порт',
                'constraints' => [new Assert\Range(['min' => 1, 'max' => 65535])],
            ])
            ->add('comment', TextType::class, ['label' => 'Комментарий', 'required' => false])
            ->add('active', CheckboxType::class, ['label' => 'Активен', 'required' => false])
            ->add('scheme', ChoiceType::class, [
                'label' => 'Тип прокси',
                'choices' => [
                    'HTTP (PROXY)' => 'PROXY',
                    'HTTPS' => 'HTTPS',
                    'SOCKS4' => 'SOCKS',
                    'SOCKS5' => 'SOCKS5',
                ],
                'attr' => ['class' => 'form-select'],
                'empty_data' => 'PROXY',
                'constraints' => [new Assert\Choice(['PROXY', 'HTTPS', 'SOCKS', 'SOCKS5'])],
            ])
            ->getForm();
    }
}
