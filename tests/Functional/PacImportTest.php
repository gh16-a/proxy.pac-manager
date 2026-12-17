<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Enum\SchemeType;
use App\Story\ProxyServersStory;
use App\Story\UsersStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PacImportTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
    }

    public function testImportIsDeniedForRoleUser(): void
    {
        ProxyServersStory::load();
        $user = UsersStory::getRandomUser();
        $this->client->loginUser($user);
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

        $crawler = $this->client->request('GET', $this->generateUrl('app_pac_import'));
        $this->assertResponseStatusCodeSame(403);
    }

    public function testImportAddsProxiesAndRules(): void
    {
        ProxyServersStory::load();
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

//isInNet(host, %s, %s)
    if (isInNet(host, "1.1.1.1", "255.255.0.0")) {
        return "SOCKS5 srv2:21080";
    }          
// host == %s
    if (host == "99.88.77.66") {
        return "SOCKS5 srv5:51080";
    } 
PAC
        );

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $proxiesRep = $em->getRepository(ProxyServer::class);

        $proxiesStatBeforeImport = $this->formProxiesStat($proxiesRep->findAll());

        $crawler = $this->client->request('GET', $this->generateUrl('app_pac_import'));
        $form = $crawler->selectButton('Import')->form();
        /** @var FileFormField $fileField */
        $fileField = $form['pac_import[file]'];
        $fileField->upload($tmp);

        $this->client->submit($form);

        $this->assertResponseRedirects();

        $proxiesStatAfterImport = $this->formProxiesStat($proxiesRep->findAll());
        $targetChanges = array_values(array_diff($proxiesStatAfterImport['targets'], $proxiesStatBeforeImport['targets']));
        $this->assertCount(2, $targetChanges, 'Must be 2 new proxy');
        $this->assertEqualsCanonicalizing($targetChanges, [
            'SOCKS5 srv2:21080',
            'SOCKS5 srv5:51080',
        ]);
        unset($targetChanges, $proxiesStatBeforeImport, $proxiesStatAfterImport);

        // test changes for added proxy
        foreach (
            [
                [
                    'proxy' => $proxiesRep->findOneBy(['host' => 'srv2', 'port' => 21080, 'scheme' => SchemeType::Socks5]),
                    'newPatterns' => [
                        'googlevideo.com',
                        '.stackoverflow.com',
                        '.linkedin.com',
                        '1.1.1.1/255.255.0.0',
                    ],
                ],
                [
                    'proxy' => $proxiesRep->findOneBy(['host' => 'srv5', 'port' => 51080, 'scheme' => SchemeType::Socks5]),
                    'newPatterns' => [
                        '.facebook.com',
                        '.fbcdn.net',
                        '.fbsbx.com',
                        '99.88.77.66',
                    ],
                ],
            ] as ['proxy' => $proxy, 'newPatterns' => $newPatterns]
        ) {
            $this->assertEqualsCanonicalizing(array_intersect(array_map(static fn(PacRule $r) => $r->getPattern(), $proxy->getRules()->toArray()), $newPatterns), $newPatterns);
        }
    }

    // --- помощники ---
    /**
     * @param ProxyServer[] $proxies
     *
     * @return array{targets : string[] } , e.g. [ targets : ['HTTP host:port'] ]
     */
    private function formProxiesStat(array $proxies): array
    {
        return array_reduce($proxies, static function (array $carry, ProxyServer $p): array {
            if ($p->isActive()) {
                $carry['targets'][] = sprintf('%s %s:%d', $p->getScheme()->value, $p->getHost(), $p->getPort());
            }

            return $carry;
        }, ['targets' => [], 'patterns' => []]);
    }

    private function logInAsAdmin(): void
    {
        UsersStory::load();
        $user = UsersStory::getAdmin();
        $this->client->loginUser($user);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generateUrl(string $route, array $params = []): string
    {
        return static::getContainer()->get('router')->generate($route, $params + ['_locale' => $_ENV['APP_LOCALE']]);
    }
}
