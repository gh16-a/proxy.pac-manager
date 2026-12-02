<?php

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PacControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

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
        $this->assertStringContainsString('matchDomain(host, "*.internal.local")', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
        $this->assertStringContainsString('PROXY 10.0.1.1:3128', $content);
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

        $crawler = $this->client->request('GET', $this->generateUrl('app_pac_preview', ['_locale' => 'ru']));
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
        $proxy = new ProxyServer();
        $proxy->setName('test-main');
        $proxy->setHost('10.0.1.1');
        $proxy->setPort(3128);
        $proxy->setActive(true);
        $this->em->persist($proxy);

        $rule = new PacRule();
        $rule->setPattern('*.internal.local');
        $rule->setPriority(1);
        $rule->setProxy($proxy);
        $this->em->persist($rule);

        $this->em->flush();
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

}
