<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Enum\SchemeType;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use App\Story\ProxyServersStory;
use App\Story\UsersStory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ProxyEditTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();

        $this->client = static::createClient();
    }

    public function testEditPageRendersExistingRules(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['*.corp.example', 1],
        ], type: SchemeType::Socks5);

        $url = $this->generateUrl('app_proxy_edit', ['id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $patternInputs = $crawler->filter('input[name$="[pattern]"]');
        $this->assertCount(
            1,
            $patternInputs,
            'Expected exactly one "pattern" field for an existing rule on the page',
        );
        $this->assertSame('*.corp.example', $patternInputs->first()->attr('value'));
    }

    public function testSubmitWithNewRuleSavesIt(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['existing.example', 1],
        ], type: SchemeType::Socks5);

        $url = $this->generateUrl('app_proxy_edit', ['id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        // Строку, добавленную JS-кнопкой, DomCrawler в форму не вставит:
        // отправляем значения напрямую, минуя setValues()
        $values = $form->getPhpValues();
        $values['proxy_server']['rules'][1] = [
            'pattern' => '*.added-via-test.local',
            'priority' => '2',
        ];

        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseRedirects($url);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $saved = $em->getRepository(PacRule::class)->findAllWithProxyOrderedByPriority();

        $this->assertCount(2, $saved);
        $this->assertSame('*.added-via-test.local', end($saved)->getPattern());
        $this->assertSame($proxy->getId(), end($saved)->getProxy()->getId());
        $this->assertSame(SchemeType::Socks5, end($saved)->getProxy()->getScheme());
    }

    /**
     * @return array<array{ host : string, expectedHostError : string }>
     */
    public static function submitInvalidHostProvider(): array
    {
        $addItem = static fn(string $host, string $err) => [$host => [
            'host' => $host,
            'expectedHostError' => $err,
        ]];
        $ret = [];
        $ret += $addItem('', 'form.proxy.host.required');
        $ret += $addItem(str_pad('', 300, 'a'), 'This value is too long. It should have 255 characters or less.');
        $ret += $addItem(
            '300.1.2.3',
            'Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com). '
                . '[1] This value is not a valid IP address. [2] Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com).',
        );
        $ret += $addItem(
            'my_proxy.local',
            'Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com). '
                . '[1] This value is not a valid IP address. [2] This value is not a valid hostname.',
        );
        $ret += $addItem(
            '.myproxy.local',
            'Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com). '
                . '[1] This value is not a valid IP address. [2] This value is not a valid hostname.',
        );
        $ret += $addItem(
            '?myproxy.local',
            'Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com). '
                . '[1] This value is not a valid IP address. [2] This value is not a valid hostname.',
        );
        $ret += $addItem(
            '_myproxy.local',
            'Invalid proxy host or IP address (e.g., 10.0.0.1 or https://example.com). '
                . '[1] This value is not a valid IP address. [2] This value is not a valid hostname.',
        );

        return $ret;
    }

    #[DataProvider('submitInvalidHostProvider')]
    public function testSubmitInvalidHostExpectedError(string $host, string $expectedHostError): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp', '10.0.2.1', 3128, [
            ['existing.example', 1],
        ], type: SchemeType::Socks5);

        $url = $this->generateUrl('app_proxy_edit', ['id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();
        $prefix = $form->getName();

        $form[$prefix . '[host]'] = "$host";
        $this->client->submit($form);

        $translator = $this->client->getContainer()->get('translator');
        $translator->setlocale('en');
        $message = $translator->trans($expectedHostError, [], 'validators');
        $this->assertStringContainsString($message, $this->client->getResponse()->getContent());
    }

    public function testRemovingRuleOnlyUnlinkinItFromRules(): void
    {
        $this->logInAsAdmin();

        ProxyServersStory::load();

        $proxy = ProxyServersStory::getRandomProxyServerWithRules();
        $rule = (static fn(array $arr): PacRule => $arr[0])($proxy->getRules()->toArray());

        $url = $this->generateUrl('app_proxy_edit', ['id' => $proxy->getId()]);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Save')->form();

        // Как браузер после клика «✕»: строка просто не попадает в POST.
        // Важно: не setValues(), а сырой request — иначе DOM-поле вернётся в запрос
        $values = $form->getPhpValues();
        unset($values['proxy_server']['rules'][0]);

        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseRedirects($url);

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $reloadedProxy = $em->find(ProxyServer::class, $proxy->getId());
        $this->assertNotContains($rule->getPattern(), array_map(static fn(PacRule $r): string => $r->getPattern(), $reloadedProxy->getRules()->toArray()));

        $reloadedRule = $em->find(PacRule::class, $rule->getId());
        $this->assertNull($reloadedRule->getProxy(), 'Failed asserting that a rule missing from the submitted data has now proxy field value equals null');
    }

    public function testSubmittingWithForeignOriginIsRejected(): void
    {
        $this->logInAsAdmin();
        $proxy = $this->seedProxy('corp-' . uniqid(), '10.0.2.1', 3128, [
            ['existing.example', 1],
        ]);

        $url = $this->generateUrl('app_proxy_edit', ['id' => $proxy->getId()]);
        $this->client->request('POST', $url, [
            'proxy_server' => [
                'name' => 'corp',
                'host' => '10.0.9.9',
                'port' => '3128',
                'scheme' => SchemeType::Proxy->value,
                '_token' => 'definitely-invalid-token',
            ],
        ], [], ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertSame(
            422,
            $this->client->getResponse()->getStatusCode(),
            'Failed asserting that a request with a foreign Origin is rejected (422) rather than redirecting after saving',
        );

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $saved = $em->find(ProxyServer::class, $proxy->getId());
        self::assertSame('10.0.2.1', $saved->getHost(), 'Failed asserting that a submission with a foreign Origin is not saved');
    }

    // --- помощники ---
    /**
     * @param array<int, array{string, int}> $rules
     */
    private function seedProxy(string $name, string $host, int $port, array $rules, SchemeType $type = SchemeType::Proxy): ProxyServer
    {
        /** @var ProxyServer $proxy */
        $proxy = ProxyServerFactory::new()
            ->active()
            ->createOne([
                'name' => $name,
                'host' => $host,
                'port' => $port,
                'scheme' => $type,
            ]);

        foreach ($rules as [$pattern, $priority]) {
            $rule = PacRuleFactory::new()
                ->withProxy($proxy)
                ->createOne([
                    'pattern' => $pattern,
                    'priority' => $priority,
                ]);
        }

        return $proxy;
    }

    private function logInAsAdmin(): void
    {
        UsersStory::load();
        $this->client->loginUser($user = UsersStory::getAdmin());
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params + ['_locale' => $_ENV['APP_LOCALE']]);
    }
}
