<?php

namespace App\Tests\Unit;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Service\PacGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

class PacGeneratorTest extends TestCase
{
    private string $defaultLocale;

    protected function setUp(): void
    {
        $this->defaultLocale=\Locale::getDefault();
    }

    public function testEmptyConfigGeneratesDirect(): void
    {
        $content = (new PacGenerator($this->createEm([], []), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('FindProxyForURL', $content);
        $this->assertStringContainsString('return "DIRECT";', $content);
        $this->assertStringNotContainsString('PROXY ', $content);
    }

    public function testProxyAloneDoesNotRouteAnything(): void
    {
        // прокси без правил: ни одного PROXY в выводе, фолбэк — DIRECT
        $proxy = $this->makeProxy('main', '10.0.0.5', 3128);
        $content = (new PacGenerator($this->createEm([$proxy], []), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringNotContainsString('PROXY ', $content);
        $this->assertStringContainsString('return "DIRECT";', $content);
    }

    public function testWildcardRuleRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy('main', '10.0.0.5', 3128);
        $rule = $this->makeRule('*.example.com', 10, $proxy);

        $content = (new PacGenerator($this->createEm([$proxy], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('shExpMatch(host, "*.example.com")', $content);
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
    }

    public function testPlainDomainRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy('main', '10.0.0.5', 3128);
        $rule = $this->makeRule('example.org', 5, $proxy);

        $content = (new PacGenerator($this->createEm([$proxy], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('host == "example.org"', $content);
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
    }

    public function testBypassForLocalHostsAlwaysDirect(): void
    {
        $proxy = $this->makeProxy('main', '10.0.0.5', 3128);
        $content = (new PacGenerator($this->createEm([$proxy], []), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('isPlainHostName(host)', $content);
        $this->assertStringContainsString('shExpMatch(host, "localhost")', $content);
        $this->assertStringContainsString('shExpMatch(host, "127.*")', $content);
        $this->assertStringContainsString('169.254.0.0', $content);
    }

    public function testRulesSortedByPriority(): void
    {
        $proxy = $this->makeProxy('main', '10.0.0.5', 3128);
        $first = $this->makeRule('high.example.com', 1, $proxy);
        $second = $this->makeRule('low.example.com', 9, $proxy);

        // мок учитывает orderBy — как реальный репозиторий из базы
        $content = (new PacGenerator(
            $this->createEm([$proxy], [$second, $first], sortByPriority: true),
            $this->createVersionService(),
            $this->getTranslator()
        ))->generate();

        $posHigh = strpos($content, 'high.example.com');
        $posLow = strpos($content, 'low.example.com');

        $this->assertNotFalse($posHigh);
        $this->assertNotFalse($posLow);
        $this->assertLessThan(
            $posLow,
            $posHigh,
            'Правило с меньшим приоритетом должно идти раньше'
        );
    }

    public function testRuleOfInactiveProxySkipped(): void
    {
        $active = $this->makeProxy('active', '10.0.0.5', 3128, true);
        $inactive = $this->makeProxy('dead', '10.0.0.9', 3128, false);
        $rule = $this->makeRule('only-via-dead.com', 1, $inactive);

        $content = (new PacGenerator($this->createEm([$active], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringNotContainsString('only-via-dead.com', $content);
        $this->assertStringNotContainsString('10.0.0.9', $content);
    }

    // --- помощники ---

    private function makeProxy(string $name, string $host, int $port, bool $active = true): ProxyServer
    {
        $p = new ProxyServer();
        $p->setName($name);
        $p->setHost($host);
        $p->setPort($port);
        $p->setActive($active);
        return $p;
    }

    private function makeRule(string $pattern, int $priority, ?ProxyServer $proxy): PacRule
    {
        $r = new PacRule();
        $r->setPattern($pattern);
        $r->setPriority($priority);
        if ($proxy) {
            $r->setProxy($proxy);
        }
        return $r;
    }

    private function createEm(array $proxies, array $rules, bool $sortByPriority = false): EntityManagerInterface
    {
        $proxyRepo = $this->createStub(EntityRepository::class);
        $proxyRepo->method('findBy')->willReturn($proxies);

        $ruleRepo = $this->createStub(EntityRepository::class);
        $ruleRepo->method('findBy')->willReturnCallback(
            function (array $criteria, array $orderBy = []) use ($rules, $sortByPriority) {
                $items = $rules;
                if ($sortByPriority) {
                    usort($items, fn(PacRule $a, PacRule $b) => $a->getPriority() <=> $b->getPriority());
                }
                return $items;
            }
        );

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            fn(string $class) => $class === \App\Entity\ProxyServer::class ? $proxyRepo : $ruleRepo
        );

        return $em;
    }
    private function createVersionService()
    {
        $version = $this->createStub(\App\Service\VersionService::class);
        $version->method('getVersion')->willReturn('1.0.0-test');
        return $version;
    }

    private function getTranslator(): TranslatorInterface
    {
        return new class implements TranslatorInterface {
            use TranslatorTrait;
        };
    }
}
