<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use App\Story\PacRulesStory;
use App\Story\UsersStory;
use App\Tests\Contracts\DatabaseQueryAssertions;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\force;

class RuleEditTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use DatabaseQueryAssertions;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        UsersStory::load();
        //$this->clearTestKernel();
    }

    public function testEditPageRenders(): void
    {
        $rule = $this->seedRule('*.corp.example', 1);

        $this->clearTestKernel();

        $this->logInAsAdmin();
        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);

        $crawler = $this->profiledRequest($this->client, 'GET', $url);
        //dump($this->getLastQueries($this->client));
        $this->assertLessThanOrEqual(4, $this->getLastQueryCount($this->client));

        $this->assertResponseIsSuccessful();
        $patternInput = $crawler->filter('input[name$="[pattern]"]');
        $this->assertCount(1, $patternInput);
        $this->assertSame('*.corp.example', $patternInput->attr('value'));
        $this->assertSelectorExists('select[name$="[proxy]"]');
        $this->assertSelectorExists('input[name$="[priority]"]');
    }

    public function testEditSavesChanges(): void
    {
        $rule = $this->seedRule('*.corp.example', 1);
        $this->editSavesChanges($rule);
    }

    public function testEditSavesChangesForDirectRule(): void
    {
        $rule = PacRuleFactory::new()->direct()->createOne([
            'updatedAt' => force(new DateTimeImmutable('-10 seconds')),
        ]);
        $this->editSavesChanges($rule);
    }

    private function editSavesChanges(PacRule $rule): void
    {
        $this->clearTestKernel();

        $this->logInAsAdmin();
        $savedRuleUpdatedAt = $rule->getUpdatedAt();
        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[pattern]'] = '*.changed.example';
        $form[$prefix . '[priority]'] = '5';
        $this->client->submit($form);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));

        $this->clearTestKernel();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.changed.example', $reloaded->getPattern());
        $this->assertSame(5, $reloaded->getPriority());
        $this->assertNotEquals($savedRuleUpdatedAt, $reloaded->getUpdatedAt());
    }

    public function testEditSavesChangesAsLowerCase(): void
    {
        $rule = $this->seedRule('*.corp.example', 1);

        $this->clearTestKernel();
        $this->logInAsAdmin();

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[pattern]'] = '*.CHANGed.example';
        $form[$prefix . '[priority]'] = '5';
        $this->client->submit($form);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));

        $this->clearTestKernel();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.changed.example', $reloaded->getPattern());
        $this->assertSame(5, $reloaded->getPriority());
    }

    public function testEmptyPatternIsRejected(): void
    {
        $rule = $this->seedRule('*.corp.example', 1);

        $this->clearTestKernel();

        $this->logInAsAdmin();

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

        $this->clearTestKernel();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame('*.corp.example', $reloaded->getPattern());
    }

    /**
     * @return array< string, array{targetPattern : string, expectedMessage : string} >
     */
    public static function invalidPatternOptions(): array
    {
        $r['bad ipv4'] = ['targetPattern' => '4.4.444.33', 'expectedMessage' => 'form.rule.pattern.invalid_ipv4'];
        $r['bad domain'] = ['targetPattern' => '4.4.1333.33', 'expectedMessage' => 'form.rule.pattern.invalid_domain'];
        $r['bad net/cidr'] = ['targetPattern' => '4.4.144.33/33', 'expectedMessage' => 'form.rule.pattern.invalid_cidr'];
        $r['bad net/mask'] = ['targetPattern' => '4.4.144.33/53.43.44.1', 'expectedMessage' => 'form.rule.pattern.invalid_netmask'];
        $r['bad dotted domain'] = ['targetPattern' => '.sdfsa', 'expectedMessage' => 'form.rule.pattern.invalid_dotted_domain'];

        return $r;
    }

    #[DataProvider('invalidPatternOptions')]
    public function testInvalidPatternIsRejected(string $targetPattern, string $expectedMessage): void
    {
        $rule = $this->seedRule('2.4.5.6', 1);
        $pattern = $rule->getPattern();

        $this->clearTestKernel();

        $this->logInAsAdmin();

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();
        $prefix = $form->getName();
        $form[$prefix . '[pattern]'] = $targetPattern;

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
        $translator->setlocale($_ENV['APP_LOCALE']);
        $message = $translator->trans($expectedMessage, [], 'validators');
        $this->assertStringContainsString($message, $this->client->getResponse()->getContent());

        $this->clearTestKernel();
        $reloaded = $this->em->find(PacRule::class, $rule->getId());
        $this->assertSame($pattern, $reloaded->getPattern(), 'Unexpected rule changes');
    }

    public function testDeleteRemovesRule(): void
    {
        $rule = $this->seedRule('*.doomed.example', 1);

        $this->_deleteRemovesRule($rule);
    }

    public function testDeleteRemovesDirectRule(): void
    {
        PacRulesStory::load();
        $rule = PacRulesStory::getRandomDirectRule();

        $this->_deleteRemovesRule($rule);
    }

    private function _deleteRemovesRule(PacRule $rule): void
    {
        $this->clearTestKernel();
        $this->logInAsAdmin();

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

        // self::shutdownKernel();

        $this->assertNull(
            $this->em->find(PacRule::class, $rule->getId()),
            'Failed asserting that the rule is deleted from the database',
        );
    }

    public function testDeleteWithoutCsrfIsRejected(): void
    {
        $rule = $this->seedRule('*.safe.example', 1);
        $this->clearTestKernel();
        $this->logInAsAdmin();

        $url = $this->generateUrl('app_rule_delete', ['id' => $rule->getId()]);
        $this->client->request('POST', $url, ['_token' => 'wrong']);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));
        $this->assertNotNull(
            $this->em->find(PacRule::class, $rule->getId()),
            'Failed asserting that a rule is not deleted with an invalid CSRF token',
        );
    }

    public function testIndexContainsDirectRule(): void
    {
        PacRulesStory::load();

        $this->clearTestKernel();
        $this->logInAsAdmin();

        $rule = PacRulesStory::getRandomDirectRule();

        // GET до всего: живая сессия, токен в куках того же клиента
        $indexUrl = $this->generateUrl('app_rule_index');
        $crawler = $this->client->request('GET', $indexUrl);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists(sprintf('tr[data-pattern="%s"]', $rule->getPattern()));
    }

    public function testClearProxyField(): void
    {
        PacRulesStory::load();
        $rule = PacRulesStory::getRandomRule();

        $this->clearTestKernel();
        $this->logInAsAdmin();

        $proxy = $rule->getProxy();
        $this->assertContains($rule->getPattern(), array_map(static fn(PacRule $r): string => $r->getPattern(), $proxy->getRules()->toArray()));

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[proxy]'] = '';
        $this->client->submit($form);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));

        $this->em->clear();
        $reloadedRule = $this->em->find(PacRule::class, $rule->getId());

        $this->assertSame($reloadedRule->getPattern(), $rule->getPattern());
        $this->assertNull($reloadedRule->getProxy());

        $reloadedProxy = $this->em->find(ProxyServer::class, $proxy->getId());
        $this->assertNotContains($rule->getPattern(), array_map(static fn(PacRule $r): string => $r->getPattern(), $reloadedProxy->getRules()->toArray()));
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
        $this->client->loginUser(UsersStory::getAdmin());
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params + ['_locale' => $_ENV['APP_LOCALE']]);
    }

    private function clearTestKernel(): static
    {
        self::ensureKernelShutdown();

        $this->bindClient();
        $this->bindEm();

        return $this;
    }

    private function bindClient(): void
    {
        $this->client = static::createClient();
    }
    private function bindEm(): void
    {
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
    }
}
