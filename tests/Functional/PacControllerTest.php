<?php

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Proxy;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PacControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private ProxyServer $proxy;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();

        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);

        $this->em->createQuery('DELETE FROM App\Entity\User')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\PacRule')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\ProxyServer')->execute();
        //$this->em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    private function pacUrl(): string
    {
        return '/en/pac/' . static::getContainer()->getParameter('app.pac_token') . '/' . static::getContainer()->getParameter('app.pac.filename');
    }

    public function testPacRequiresToken(): void
    {
        $this->client->request('GET', '/en/pac/wrong-token/proxy.pac');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPacContentHeadersAndBody(): void
    {
        $this->seedProxy();

        $this->client->request('GET', $this->pacUrl());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('shExpMatch(host, "*.internal.local")', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
    }



    public function testChainPacContentHeadersAndBody(): void
    {
        $this
            ->addProxy('chain-1', '10.0.1.1', '3128', 'PROXY', true)
            ->addRule('?.some.host', 1)
            ->addProxy('chain-2', '11.0.1.1', '3128', 'PROXY', true)
            ->addRule('?.some.host', 3)
            ->flushEm();

        $this->client->request('GET', $this->pacUrl());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('shExpMatch(host, "?.some.host")', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 11.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128; PROXY 11.0.1.1:3128', $content);
    }

    public function testChainPriorityPacContentHeadersAndBody(): void
    {
        $this
            ->addProxy('chain-2', '10.0.1.1', '3128', 'PROXY', true)
            ->addRule('?.some.host', 33)
            ->addProxy('chain-1', '11.0.1.1', '3128', 'PROXY', true)
            ->addRule('?.some.host', 3)
            ->flushEm();

        $this->client->request('GET', $this->pacUrl());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/x-ns-proxy-autoconfig');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('shExpMatch(host, "?.some.host")', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 11.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 11.0.1.1:3128; PROXY 10.0.1.1:3128', $content);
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

        $crawler = $this->client->request('GET', $this->generateUrl('app_pac_preview', ['_locale' => 'en']));
        $previewContent = $crawler->filter('#pac-content')->text();

        $normalize = fn(string $s): string => trim((string) preg_replace('/\s+/', ' ', $s));

        $this->assertSame(
            $normalize($endpointContent),
            $normalize($previewContent),
            'Превью в админке должно совпадать с реальным PAC-файлом'
        );
    }


    private function seedProxy(): void
    {
        $this
            ->addProxy('test-main', '10.0.1.1', '3128', 'PROXY', true)
            ->addRule('*.internal.local', 1)
            ->flushEm();
    }

    private function logInAsAdmin(): \Symfony\Bundle\FrameworkBundle\KernelBrowser
    {
        $client = $this->client;
        $userRepo = $this->em->getRepository(\App\Entity\User::class);

        $user = $userRepo->findOneBy(['email' => 'test@example.com']);
        if (!$user) {
            $user = new \App\Entity\User();
            $user->setEmail('test@example.com');
            $user->setRoles(['ROLE_ADMIN']);
            $user->setPassword(
                $this->client->getContainer()->get('security.password_hasher')->hashPassword($user, 'testpass')
            );
            $this->em->persist($user);
            $this->em->flush();
        }

        $client->loginUser($user);
        return $client;
    }

    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params);
    }

    private function addProxy(string $name, string $host, int $port, string $scheme = 'PROXY', bool $isActive = true): self
    {
        $this->proxy = (new ProxyServer())
            ->setName($name)
            ->setHost($host)
            ->setPort($port)
            ->setScheme($scheme)
            ->setActive($isActive);

        $this->em->persist($this->proxy);
        return $this;
    }
    private function addRule(string $pattern, int $priority): self
    {
        $rule = (new PacRule())
            ->setPattern($pattern)
            ->setPriority($priority)
            ->setProxy($this->proxy);

        $this->em->persist($rule);
        return $this;
    }
    private function flushEm(): self
    {
        $this->em->flush();
        return $this;
    }
}
