<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Enum\SchemeType;
use App\Story\ProxyServersStory;
use App\Story\UsersStory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Contracts\Translation\TranslatorInterface;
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

    /**
     * @return iterable<string, array{
     *     importedContent: string,
     *     expectedError: ?string,
     *     expectedTargetChanges: ?int
     * }>
     */
    public static function importConditionOptions(): iterable
    {
        $ret = [];
        $addItem = static fn(string $importedContent, ?string $expectedError = null, ?int $expectedTargetChanges = 0): array => compact('importedContent', 'expectedError', 'expectedTargetChanges');

        yield 'valid ||'
            => $addItem(
                ' if (dnsDomainIs(host, "googlevideo.com") || dnsDomainIs(host, ".stackoverflow.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedTargetChanges: 1,
            );

        yield 'invalid &&'
            => $addItem(
                ' if (dnsDomainIs(host, "googlevideo.com") && dnsDomainIs(host, ".stackoverflow.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );

        yield 'mix of invalid && and valid ||'
            => $addItem(
                ' if (dnsDomainIs(host, "googlevideo.com") && dnsDomainIs(host, ".stackoverflow.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );

        yield '!dnsDomainIs(host, "url")'
            => $addItem(
                ' if (!dnsDomainIs(host, "googlevideo.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );

        yield 'invalid params of dnsDomainIs'
            => $addItem(
                ' if (dnsDomainIs(host)) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );

        yield 'invalid someUnknownFunction()'
            => $addItem(
                ' if (someUnknownFunction(host, "googlevideo.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );

        yield 'invalid someFunction(lalala)'
            => $addItem(
                ' if (someFunction(host, "googlevideo.com")) {
        return "SOCKS5 srv2:21080";
    }',
                expectedError: 'import.parser.condition',
            );
    }

    #[DataProvider('importConditionOptions')]
    public function testImportCondition(string $importedContent, ?string $expectedError = null, ?int $expectedTargetChanges = 0): void
    {
        ProxyServersStory::load();
        $this->logInAsAdmin();

        $tmp = tempnam(sys_get_temp_dir(), 'pac');
        file_put_contents($tmp, $importedContent);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $proxiesRep = $em->getRepository(ProxyServer::class);

        $proxiesStatBeforeImport = $this->formProxiesStat($proxiesRep->findAll());

        $url = $this->generateUrl('app_pac_import');
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Import')->form();
        /** @var FileFormField $fileField */
        $fileField = $form['pac_import[file]'];
        $fileField->upload($tmp);

        $this->client->submit($form);

        if ($expectedError == null) {
            $this->assertResponseRedirects($this->generateUrl('app_rule_index'));
        } else {
            $this->assertResponseIsSuccessful();
            $content = $this->client->getResponse()->getContent();

            $translator = self::getContainer()->get(TranslatorInterface::class);
            $expectedMessage = $translator->trans($expectedError, [], 'validators', $_ENV['APP_LOCALE']);
            $this->assertStringContainsString("<td class=\"text-danger\">{$expectedMessage}</td>", $content);
        }

        $proxiesStatAfterImport = $this->formProxiesStat($proxiesRep->findAll());
        $targetChanges = array_values(array_diff($proxiesStatAfterImport['targets'], $proxiesStatBeforeImport['targets']));

        if ($expectedTargetChanges !== null) {
            $this->assertCount($expectedTargetChanges, $targetChanges, "Must be {$expectedTargetChanges} new proxy");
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
