<?php

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PacImportTest extends WebTestCase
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

    public function testImportAddsProxiesAndRules(): void
    {
        $this->logInAsAdmin();

        $tmp = tempnam(sys_get_temp_dir(), 'pac');
        file_put_contents(
            $tmp,
            <<<PAC
        if (dnsDomainIs(host, "googlevideo.com")) {
        return "SOCKS5 srv2:21080";
    }

/*
    if (dnsDomainIs(host, ".symfony.com")) {
        return "PROXYsrv:21080";
    }
*/
    if (dnsDomainIs(host, ".stackoverflow.com")) {
        return "SOCKS5 srv2:21080";
    }
    if (dnsDomainIs(host, ".linkedin.com")) {
        return "SOCKS5 srv2:21080";
    }
    if (dnsDomainIs(host, ".facebook.com") || dnsDomainIs(host, ".fbcdn.net") || dnsDomainIs(host, ".fbsbx.com") ) {
        return "SOCKS5 srv5:51080";
    }
PAC
        );

        $crawler = $this->client->request('GET', $this->generateUrl('app_pac_import', ['_locale' => 'ru']));
        $form = $crawler->selectButton('Импортировать')->form();
        $form['pac_import[file]'] = new UploadedFile($tmp, 'proxy.pac', 'text/plain');

        $this->client->submit($form);
        $this->assertResponseRedirects();

        self::ensureKernelShutdown();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $proxy1 = $em->getRepository(ProxyServer::class)->findOneBy(['host' => 'srv2', 'port' => 21080]);
        $this->assertNotNull($proxy1, 'Прокси из файла должен попасть в базу');
        $proxy2 = $em->getRepository(ProxyServer::class)->findOneBy(['host' => 'srv5', 'port' => 51080]);
        $this->assertNotNull($proxy2, 'Прокси из файла должен попасть в базу');

        $proxies = $em->getRepository(ProxyServer::class)->findAll();
        $this->assertCount(2, $proxies, 'Должно импортироваться 2 прокси');

        $patterns = array_map(
            fn(PacRule $r) => $r->getPattern(),
            $em->getRepository(PacRule::class)->findBy(['proxy' => $proxy1])
        );

        $this->assertContains('googlevideo.com', $patterns);
        $this->assertContains('.stackoverflow.com', $patterns);
        $this->assertContains('.linkedin.com', $patterns);
        $this->assertCount(3, $patterns, 'Количество импортированных правил отличное от заданного');
        unset($patterns);

        $patterns = array_map(
            fn(PacRule $r) => $r->getPattern(),
            $em->getRepository(PacRule::class)->findBy(['proxy' => $proxy2])
        );

        $this->assertContains('.facebook.com', $patterns);
        $this->assertContains('.fbcdn.net', $patterns);
        $this->assertContains('.fbsbx.com', $patterns);
        $this->assertCount(3, $patterns, 'Количество импортированных правил отличное от заданного');
    }


    // --- помощники ---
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
