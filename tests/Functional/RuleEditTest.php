<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use App\Story\UsersStory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\force;

class RuleEditTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();

        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
    }

    public function testEditPageRenders(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.corp.example', 1);

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $patternInput = $crawler->filter('input[name$="[pattern]"]');
        $this->assertCount(1, $patternInput);
        $this->assertSame('*.corp.example', $patternInput->attr('value'));
        $this->assertSelectorExists('select[name$="[proxy]"]');
        $this->assertSelectorExists('input[name$="[priority]"]');
    }

    public function testEditSavesChanges(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.corp.example', 1);
        $savedRuleUpdatedAt = $rule->getUpdatedAt();
        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[pattern]'] = '*.changed.example';
        $form[$prefix . '[priority]'] = '5';
        $this->client->submit($form);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));

        $this->em->clear();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.changed.example', $reloaded->getPattern());
        $this->assertSame(5, $reloaded->getPriority());
        $this->assertNotEquals($savedRuleUpdatedAt, $reloaded->getUpdatedAt());
    }

    public function testEditSavesChangesAsLowerCase(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.corp.example', 1);

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[pattern]'] = '*.CHANGed.example';
        $form[$prefix . '[priority]'] = '5';
        $this->client->submit($form);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));

        $this->em->clear();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.changed.example', $reloaded->getPattern());
        $this->assertSame(5, $reloaded->getPriority());
    }

    public function testEmptyPatternIsRejected(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.corp.example', 1);

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();
        $prefix = $form->getName();
        $form[$prefix . '[pattern]'] = '';

        $this->client->submit($form);

        // Symfony возвращает 422 на невалидную форму; принимаем и 200 —
        // код ответа не суть теста, суть — ошибка валидации и неизменные данные
        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertTrue(
            in_array($statusCode, [200, 422], true),
            "Expected 200 or 422, got {$statusCode}",
        );

        // ошибка валидации обязана быть видимой пользователю
        $translator = $this->client->getContainer()->get('translator');
        $translator->setlocale('en');
        $message = $translator->trans('This value should not be blank.', [], 'validators');
        $this->assertStringContainsString($message, $this->client->getResponse()->getContent());

        $this->em->clear();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.corp.example', $reloaded->getPattern());
    }

    public function testDeleteRemovesRule(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.doomed.example', 1);

        // GET до всего: живая сессия, токен в куках того же клиента
        $indexUrl = $this->generateUrl('app_rule_index');
        $crawler = $this->client->request('GET', $indexUrl);
        $this->assertResponseIsSuccessful();

        // токен — из формы на странице, не из token_manager напрямую
        $form = $crawler->filter('form[action*="/rules/' . $rule->getId() . '/delete"] input[name="_token"]');
        $this->assertCount(1, $form, 'Expected the delete form with a token to be present on the page');
        $token = $form->attr('value');

        $url = $this->generateUrl('app_rule_delete', ['id' => $rule->getId()]);
        $this->client->request('POST', $url, ['_token' => $token]);
        $this->assertResponseRedirects($indexUrl);

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertNull(
            $em->find(PacRule::class, $rule->getId()),
            'Failed asserting that the rule is deleted from the database',
        );
    }

    public function testDeleteWithoutCsrfIsRejected(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.safe.example', 1);

        $url = $this->generateUrl('app_rule_delete', ['id' => $rule->getId()]);
        $this->client->request('POST', $url, ['_token' => 'wrong']);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));
        $this->assertNotNull(
            $this->em->find(PacRule::class, $rule->getId()),
            'Failed asserting that a rule is not deleted with an invalid CSRF token',
        );
    }

    // --- помощники ---

    private function seedRule(string $pattern, int $priority): PacRule
    {
        /** @var ProxyServer $proxy */
        $proxy = ProxyServerFactory::new()
            ->active()
            ->createOne([
                'name' => 'test-main',
                'host' => '10.0.1.1',
                'port' => 3128,
                'updatedAt' => force(new DateTimeImmutable('-15 seconds')),
            ]);

        $rule = PacRuleFactory::new()
            ->withProxy($proxy)
            ->createOne([
                'pattern' => $pattern,
                'priority' => $priority,
                'updatedAt' => force(new DateTimeImmutable('-10 seconds')),
            ]);

        return $rule;
    }

    private function logInAsAdmin(): void
    {
        UsersStory::load();

        $this->client->loginUser(UsersStory::getAdmin());
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params + ['_locale' => $_ENV['APP_LOCALE']]);
    }
}
