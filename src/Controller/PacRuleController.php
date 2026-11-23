<?php

namespace App\Controller;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Service\PacFileParser;
use App\Service\PacImporter;
use App\Form\PacImportType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_USER')]
class PacRuleController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[Route('/rules', name: 'app_rule_index')]
    public function index(Request $request): Response
    {
        $rule = new PacRule();
        $form = $this->createRuleForm($rule);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($rule);
            $this->em->flush();
            $this->addFlash('success', 'Правило добавлено.');

            return $this->redirectToRoute('app_rule_index');
        }

        return $this->render('rule/index.html.twig', [
            'rules' => $this->em->getRepository(PacRule::class)->findBy([], ['priority' => 'ASC', 'id' => 'ASC']),
            'form' => $form,
        ]);
    }

    #[Route('/rules/{id}/edit', name: 'app_rule_edit', requirements: ['id' => '\d+'])]
    public function edit(Request $request, PacRule $rule): Response
    {
        $form = $this->createRuleForm($rule);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', 'Правило обновлено.');

            return $this->redirectToRoute('app_rule_index');
        }

        return $this->render('rule/edit.html.twig', [
            'rule' => $rule,
            'form' => $form,
        ]);
    }

    #[Route('/rules/{id}/delete', name: 'app_rule_delete', methods: ['POST'])]
    public function delete(Request $request, PacRule $rule): Response
    {
        if ($this->isCsrfTokenValid('delete_rule_' . $rule->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($rule);
            $this->em->flush();
            $this->addFlash('success', 'Правило удалено.');
        }

        return $this->redirectToRoute('app_rule_index');
    }

    // в существующем контроллере (например, RuleController или PacController)
    #[Route('/pac/import', name: 'pac_import', methods: ['GET', 'POST'])]
    public function import(Request $request, PacFileParser $parser, PacImporter $importer): Response
    {
        $form = $this->createForm(PacImportType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $content = file_get_contents($form->get('file')->getData()->getPathname());

            try {
                $result = $parser->parse($content);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
                return $this->redirectToRoute('pac_import');
            }

            if (!$result->hasProxies()) {
                $this->addFlash('error', 'В файле нет прокси — импортировать нечего.');
                return $this->redirectToRoute('pac_import');
            }

            $stats = $importer->import($result);
            $this->addFlash('success', sprintf(
                'Импортировано: новых прокси — %d, добавлено правил — %d, пропущено дубликатов — %d.',
                $stats['proxiesCreated'],
                $stats['rulesAdded'],
                $stats['rulesSkipped']
            ));
            return $this->redirectToRoute('app_rule_index');
        }

        return $this->render('pac/import.html.twig', ['form' => $form]);
    }

    private function createRuleForm(PacRule $rule): \Symfony\Component\Form\FormInterface
    {
        return $this->createFormBuilder($rule, ['attr' => ['class' => 'row gx-2 gy-2 align-items-end']])
            ->add('pattern', TextType::class, [
                'label' => 'Домен / шаблон',
                'attr' => ['placeholder' => 'например, *.example.com'],
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('proxy', EntityType::class, [
                'class' => ProxyServer::class,
                'choice_label' => fn(ProxyServer $p) => sprintf('%s (%s)', $p->getName(), $p->getProxyString()),
                'label' => 'Прокси',
                'placeholder' => '— выберите —',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('priority', IntegerType::class, [
                'label' => 'Приоритет',
                'data' => $rule->getPriority() ?: 100,
            ])
            ->getForm();
    }
}
