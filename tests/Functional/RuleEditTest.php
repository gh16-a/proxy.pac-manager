<?php

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class RuleEditTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();

        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);

        $this->em->createQuery('DELETE FROM App\Entity\PacRule')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\ProxyServer')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    public function testEditPageRenders(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.corp.example', 1);

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId(), '_locale' => 'ru']);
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

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId(), '_locale' => 'ru']);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Сохранить')->form();

        $prefix = $form->getName(); // 'pac_rule' — берём из реальной формы, а не угадываем
        $form[$prefix . '[pattern]'] = '*.changed.example';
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

        $url = $this->generateUrl('app_rule_edit', ['id' => $rule->getId(), '_locale' => 'ru']);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Сохранить')->form();
        $prefix = $form->getName();
        $form[$prefix . '[pattern]'] = '';

        $this->client->submit($form);

        // Symfony возвращает 422 на невалидную форму; принимаем и 200 —
// код ответа не суть теста, суть — ошибка валидации и неизменные данные
        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertTrue(
            in_array($statusCode, [200, 422], true),
            "Ожидался 200 или 422, получен $statusCode"
        );

        // ошибка валидации обязана быть видимой пользователю
        $translator = $this->client->getContainer()->get('translator');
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
        $indexUrl = $this->generateUrl('app_rule_index', ['_locale' => 'ru']);
        $crawler = $this->client->request('GET', $indexUrl);
        $this->assertResponseIsSuccessful();

        // токен — из формы на странице, не из token_manager напрямую
        $form = $crawler->filter('form[action*="/rules/' . $rule->getId() . '/delete"] input[name="_token"]');
        $this->assertCount(1, $form, 'Форма удаления с токеном должна быть на странице');
        $token = $form->attr('value');

        $url = $this->generateUrl('app_rule_delete', ['id' => $rule->getId(), '_locale' => 'ru']);
        $this->client->request('POST', $url, ['_token' => $token]);
        $this->assertResponseRedirects($indexUrl);

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertNull(
            $em->find(PacRule::class, $rule->getId()),
            'Правило должно быть удалено из базы'
        );
    }


    public function testDeleteWithoutCsrfIsRejected(): void
    {
        $this->logInAsAdmin();
        $rule = $this->seedRule('*.safe.example', 1);

        $url = $this->generateUrl('app_rule_delete', ['id' => $rule->getId(), '_locale' => 'ru']);
        $this->client->request('POST', $url, ['_token' => 'wrong']);

        $this->assertResponseRedirects($this->generateUrl('app_rule_index'));
        $this->assertNotNull(
            $this->em->find(PacRule::class, $rule->getId()),
            'Правило не должно удаляться с неверным CSRF-токеном'
        );
    }

    // --- помощники ---

    private function seedRule(string $pattern, int $priority): PacRule
    {
        $proxy = new ProxyServer();
        $proxy->setName('test-main');
        $proxy->setHost('10.0.1.1');
        $proxy->setPort(3128);
        $proxy->setActive(true);
        $this->em->persist($proxy);

        $rule = new PacRule();
        $rule->setPattern($pattern);
        $rule->setPriority($priority);
        $rule->setProxy($proxy);
        $this->em->persist($rule);

        $this->em->flush();
        $this->em->clear();
        return $rule;
    }

    private function logInAsAdmin(): void
    {
        $user = new User();
        $user->setEmail('test@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword(
            $this->client->getContainer()->get('security.password_hasher')->hashPassword($user, 'testpass')
        );
        $this->em->persist($user);
        $this->em->flush();

        $this->client->loginUser($user);
    }

    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params);
    }
}
