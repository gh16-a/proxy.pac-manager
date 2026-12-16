<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Enum\SchemeType;
use App\Enum\UserRole;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Locale;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PacControllerTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private ?ProxyServer $proxy = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
    }

    private function pacUrl(?string $token = null, ?string $filename = null): string
    {
        return static::getContainer()->get('router')->generate('app_pac', [
            'token' => $token ?? static::getContainer()->getParameter('app.pac_token'),
            'filename' => $filename ?? static::getContainer()->getParameter('app.pac.filename'),
        ]);
    }

    public function testPacRequiresToken(): void
    {
        $this->client->request('GET', $this->pacUrl(token: 'wrong-token'));
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPacContentHeadersAndBody(): void
    {
        $this->addProxy(
            name: 'somename',
            scheme: SchemeType::Proxy,
            host: '10.0.1.1',
            port: 3128,
        )
            ->addRule('*.internal.local', 10)
            ->addProxy(
                name: 'somename2',
                scheme: SchemeType::Proxy,
                host: '10.0.1.11',
                port: 3128,
            )
            ->addRule('.somewhere.com', 10)
            ->flushEm();

        $this->client->request('GET', $this->pacUrl());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('shExpMatch(host, "*.internal.local")', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 10.0.1.11:3128', $content);
    }

    public function testRequestWithEtagPacContentHeadersAndBody(): void
    {
        $this
            ->addProxy('chain-1', '10.0.1.1', 3128, SchemeType::Proxy, true)
            ->addRule('?.some.host', 1)
            ->addProxy('chain-2', '11.0.1.1', 3128, SchemeType::Proxy, true)
            ->addRule('?.some.host', 3)
            ->flushEm();

        $this->requestWithEtagPacContentHeadersAndBody();
    }

    public function testRequestWithEtagEmptyRules(): void
    {
        $this
            ->addProxy('chain-1', '10.0.1.1', 3128, SchemeType::Proxy, true)
            ->addProxy('chain-2', '11.0.1.1', 3128, SchemeType::Proxy, true)
            ->flushEm();
        $this->assertSame(2, count($this->em->getRepository(ProxyServer::class)->findAll()));
        $this->assertSame(0, count($this->em->getRepository(PacRule::class)->findAll()));
        $this->requestWithEtagPacContentHeadersAndBody();
    }

    public function testRequestWithEtagEmptyProxy(): void
    {
        $this
            ->addRule('?.some.host', 1)
            ->addRule('?.some.host', 2)
            ->addRule('?.some.host', 3)
            ->flushEm();
        $this->assertSame(0, count($this->em->getRepository(ProxyServer::class)->findAll()));
        $this->assertSame(3, count($this->em->getRepository(PacRule::class)->findAll()));
        $this->requestWithEtagPacContentHeadersAndBody();
    }

    public function testRequestWithEtagEmptyProxyAndRules(): void
    {
        $this->assertSame(0, count($this->em->getRepository(ProxyServer::class)->findAll()));
        $this->assertSame(0, count($this->em->getRepository(PacRule::class)->findAll()));
        $this->requestWithEtagPacContentHeadersAndBody();
    }

    private function requestWithEtagPacContentHeadersAndBody(): void
    {
        $this->client->request('GET', $this->pacUrl());
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');
        $this->assertResponseHasHeader('ETag');
        $eTag = $this->client->getResponse()->getEtag();

        // запрос с текущим етаг - кеш
        $this->client->request('GET', $this->pacUrl(), server: ['HTTP_IF_NONE_MATCH' => "$eTag",]);
        $this->assertResponseStatusCodeSame(304);
        $this->assertEmpty($this->client->getResponse()->getContent());

        // запрос с другим етаг, выдает полную страницу
        $this->client->request('GET', $this->pacUrl(), server: ['HTTP_IF_NONE_MATCH' => "someothervalue-{$eTag}",]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');
        $this->assertResponseHasHeader('ETag');
        $this->assertNotEmpty($this->client->getResponse()->getContent());

        // после изменения db, etag неактуален
        $this->addRule('somenewpattern.com', 333);
        $this->client->request('GET', $this->pacUrl(), server: ['HTTP_IF_NONE_MATCH' => "$eTag",]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');
        $this->assertResponseHasHeader('ETag');
        $this->assertNotEmpty($this->client->getResponse()->getContent());
    }

    public function testChainPriorityPacContentHeadersAndBody(): void
    {
        $this
            ->addProxy('chain-2', '10.0.1.1', 3128, SchemeType::Proxy, true)
            ->addRule('?.some.host', 33)
            ->addProxy('chain-1', '11.0.1.1', 3128, SchemeType::Proxy, true)
            ->addRule('?.some.host', 3)
            ->flushEm();

        $this->client->request('GET', $this->pacUrl());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('shExpMatch(host, "?.some.host")', $content);
        $this->assertStringContainsString('return "PROXY 10.0.1.1:3128"', $content);
        $this->assertStringContainsString('return "PROXY 11.0.1.1:3128"', $content);
    }

    public function testPacWithWrongFilenameIs404(): void
    {
        $badfilenameUrl = dirname($this->pacUrl()) . '/!!this_is_wrong_file.name!!';
        $this->client->request('GET', $badfilenameUrl);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPacWithCustomFilename(): void
    {
        $_ENV['PAC_FILENAME'] = 'wpad.dat';
        static::bootKernel(); // или через отдельный env-файл для теста
        $this->testPacContentHeadersAndBody();

        $content = $this->client->getResponse()->getContent();
        $this->assertStringStartsWith("// {$_ENV['PAC_FILENAME']}", $content); // проверка наличия имени в начале ответа
    }

    public function testPacPreviewPageMatchesEndpoint(): void
    {
        $this->logInAsAdmin();
        $this->seedProxy();

        $this->client->request('GET', $this->pacUrl());
        $endpointContent = $this->client->getResponse()->getContent();

        $crawler = $this->client->request('GET', $this->generateUrl(
            'app_pac_preview',
            [
                '_locale' => Locale::getDefault(), // == locale of /pac/{token}/proxy.pac
            ],
        ));
        $previewContent = $crawler->filter('#pac-content')->text();

        $normalize = fn(string $s): string => trim((string) preg_replace('/\s+/', ' ', $s));

        $this->assertSame(
            $normalize($endpointContent),
            $normalize($previewContent),
            'Превью в админке должно совпадать с реальным PAC-файлом',
        );
    }

    private function seedProxy(): void
    {
        $this
            ->addProxy('test-main', '10.0.1.1', 3128, SchemeType::Proxy, true)
            ->addRule('*.internal.local', 1)
            ->flushEm();
    }

    private function logInAsAdmin(): KernelBrowser
    {
        $client = $this->client;
        $userRepo = $this->em->getRepository(\App\Entity\User::class);

        $user = $userRepo->findOneBy(['email' => 'test@example.com']);

        if (!$user) {
            $user = new \App\Entity\User();
            $user->setEmail('test@example.com');
            $user->setRoles([UserRole::ADMIN]);
            $user->setPassword(
                $this->client->getContainer()->get('security.password_hasher')->hashPassword($user, 'testpass'),
            );
            $this->em->persist($user);
            $this->em->flush();
        }

        $client->loginUser($user);

        return $client;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params + ['_locale' => $_ENV['APP_LOCALE']]);
    }

    private function addProxy(string $name, string $host, int $port, SchemeType $scheme = SchemeType::Proxy, bool $isActive = true): self
    {
        /** @var ProxyServer $proxy */
        $proxy = ProxyServerFactory::createOne([
            'name' => $name,
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'active' => $isActive,
        ]);
        $this->proxy = $proxy;

        return $this;
    }

    private function addRule(string $pattern, int $priority): self
    {
        $rule = PacRuleFactory::createOne([
            'pattern' => $pattern,
            'priority' => $priority,
            'proxy' => $this->proxy,
        ]);

        return $this;
    }

    private function flushEm(): self
    {
        $this->proxy = null;

        return $this;
    }
}
