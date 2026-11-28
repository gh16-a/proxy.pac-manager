<?php

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ProxyEditTest extends WebTestCase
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

    public function testEditPageRendersExistingRules(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['*.corp.example', 1],
        ], type: 'SOCKS5');

        $url = $this->generateUrl('app_proxy_edit', ['_locale' => 'ru', 'id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $patternInputs = $crawler->filter('input[name$="[pattern]"]');
        $this->assertCount(
            1,
            $patternInputs,
            'На странице должно быть ровно одно поле pattern существующего правила'
        );
        $this->assertSame('*.corp.example', $patternInputs->first()->attr('value'));
    }

    public function testSubmitWithNewRuleSavesIt(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['existing.example', 1],
        ], type: 'SOCKS5');

        $url = $this->generateUrl('app_proxy_edit', ['_locale' => 'ru', 'id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Сохранить')->form();

        // Строку, добавленную JS-кнопкой, DomCrawler в форму не вставит:
        // отправляем значения напрямую, минуя setValues()
        $values = $form->getPhpValues();
        $values['proxy_server']['rules'][1] = [
            'pattern' => '*.added-via-test.local',
            'priority' => '2',
        ];

        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseRedirects($url);

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $saved = $em->getRepository(PacRule::class)->findBy([], ['id' => 'ASC']);

        $this->assertCount(2, $saved);
        $this->assertSame('*.added-via-test.local', end($saved)->getPattern());
        $this->assertSame($proxy->getId(), end($saved)->getProxy()->getId());
        $this->assertSame('SOCKS5', end($saved)->getProxy()->getScheme());
    }

    public function testRemovingRuleDeletesIt(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['doomed.example', 1],
        ]);

        $url = $this->generateUrl('app_proxy_edit', ['_locale' => 'ru', 'id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Сохранить')->form();

        // Как браузер после клика «✕»: строка просто не попадает в POST.
        // Важно: не setValues(), а сырой request — иначе DOM-поле вернётся в запрос
        $values = $form->getPhpValues();
        unset($values['proxy_server']['rules'][0]);

        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseRedirects($url);

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertCount(
            0,
            $em->getRepository(PacRule::class)->findAll(),
            'Правило, отсутствующее в отправленных данных, должно быть удалено'
        );
    }

    public function testSubmittingWithForeignOriginIsRejected(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp-' . uniqid(), '10.0.2.1', 3128, [
            ['existing.example', 1],
        ]);

        $url = $this->generateUrl('app_proxy_edit', ['_locale' => 'ru', 'id' => $proxy->getId()]);
        $this->client->request('POST', $url, [
            'proxy_server' => [
                'name' => 'corp',
                'host' => '10.0.9.9',
                'port' => '3128',
                'scheme' => 'PROXY',
                '_token' => 'definitely-invalid-token',
            ],
        ], [], ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertSame(
            422,
            $this->client->getResponse()->getStatusCode(),
            'Запрос с чужим Origin должен быть отклонён (422), а не редиректнуть после сохранения'
        );

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $saved = $em->find(ProxyServer::class, $proxy->getId());
        self::assertSame('10.0.2.1', $saved->getHost(), 'Сабмит с чужим Origin не должен сохраняться');
    }

    // --- помощники ---

    private function seedProxy(string $name, string $host, int $port, array $rules, string $type = 'PROXY'): ProxyServer
    {
        $proxy = new ProxyServer();
        $proxy->setName($name);
        $proxy->setHost($host);
        $proxy->setPort($port);
        $proxy->setActive(true);
        $proxy->setScheme($type);

        foreach ($rules as [$pattern, $priority]) {
            $rule = new PacRule();
            $rule->setPattern($pattern);
            $rule->setPriority($priority);
            $proxy->addRule($rule);
        }

        $this->em->persist($proxy);
        $this->em->flush();
        $this->em->clear(); // сбрасываем identity map — запросы загрузят сущности из базы

        return $proxy;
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
