<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PacRule;
use App\Enum\UserRole;
use App\Form\PacImportType;
use App\Form\PacRuleType;
use App\Service\PacImporter;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[IsGranted(UserRole::USER->value)]
class PacRuleController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em) {}

    #[Route('/rules', name: 'app_rule_index')]
    public function index(Request $request): Response
    {
        $rule = new PacRule();
        $form = $this->createRuleForm($rule);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($rule);
            $this->em->flush();
            $this->addFlash('success', 'flash.rule_added');

            return $this->redirectToRoute('app_rule_index');
        }

        return $this->render('rule/index.html.twig', [
            'rules' => $this->em->getRepository(PacRule::class)->findAllWithProxyOrderedByPriority(),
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
            $this->addFlash('success', 'flash.rule_updated');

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
            $this->addFlash('success', 'flash.rule_deleted');
        }

        return $this->redirectToRoute('app_rule_index');
    }

    // в существующем контроллере (например, RuleController или PacController)
    #[IsGranted(UserRole::ADMIN->value)]
    #[Route('/pac/import', name: 'app_pac_import', methods: ['GET', 'POST'])]
    public function import(Request $request, PacImporter $importer): Response
    {
        $form = $this->createForm(PacImportType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $content = file_get_contents($form->get('file')->getData()->getPathname());

            try {
                $importResult = $importer->import($content);
            } catch (InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_pac_import');
            }

            if (!$importResult->hasData() && !$importResult->hasErrors()) {
                $this->addFlash('error', 'flash.import_file_empty');

                return $this->redirectToRoute('app_pac_import');
            }

            $this->addFlash(
                'success',
                t('flash.import_stats', [
                    '%proxies%' => $importResult->proxiesCreated,
                    '%rules%' => $importResult->rulesAdded,
                    '%duplicates%' => $importResult->rulesSkipped,
                ]),
            );

            if ($importResult->hasErrors()) {
                return $this->render('pac/import.html.twig', ['form' => $form, 'errors' => $importResult->errors]);
            }

            return $this->redirectToRoute('app_rule_index');
        }

        return $this->render('pac/import.html.twig', ['form' => $form]);
    }

    /**
     * @return FormInterface<PacRule>
     */
    private function createRuleForm(PacRule $rule): FormInterface
    {
        return $this->createForm(PacRuleType::class, $rule, ['add_proxy' => true]);
    }
}
