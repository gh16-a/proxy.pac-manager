<?php

namespace App\Tests\Unit;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Service\PacGenerator;
use App\Factory\ProxyServerFactory;
use App\Factory\PacRuleFactory;
use App\Tests\Contracts\TranslatorTrait;
use App\Tests\Unit\Contracts\FactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;


class PacGeneratorTest extends TestCase
{
    use TranslatorTrait;
    use FactoryTrait;

    private string $defaultLocale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultLocale = \Locale::getDefault();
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
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'scheme' => 'PROXY',
        ]);
        $content = (new PacGenerator($this->createEm([$proxy], []), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringNotContainsString('PROXY ', $content);
        $this->assertStringContainsString('return "DIRECT";', $content);
    }

    public function testWildcardRuleRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'scheme' => 'PROXY',
        ]);

        $rule = $this->makeRule([
            'pattern' => '*.example.com',
            'priority' => 10,
            'proxy' => $proxy,
        ]);
        $content = (new PacGenerator($this->createEm([$proxy], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('shExpMatch(host, "*.example.com")', $content);
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
    }

    public function testPlainDomainRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'scheme' => 'PROXY',
        ]);
        $rule = $this->makeRule([
            'pattern' => 'example.org',
            'priority' => 5,
            'proxy' => $proxy,
        ]);

        $content = (new PacGenerator($em = $this->createEm([$proxy], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('host == "example.org"', $content);
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
    }

    public function testBypassForLocalHostsAlwaysDirect(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
        ]);
        $content = (new PacGenerator($this->createEm([$proxy], []), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringContainsString('isPlainHostName(host)', $content);
        $this->assertStringContainsString('shExpMatch(host, "localhost")', $content);
        $this->assertStringContainsString('shExpMatch(host, "127.*")', $content);
        $this->assertStringContainsString('169.254.0.0', $content);
    }

    public function testRulesSortedByPriority(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
        ]);
        $first = $this->makeRule([
            'pattern' => 'high.example.com',
            'priority' => 1,
            'proxy' => $proxy,
        ]);
        $second = $this->makeRule([
            'pattern' => 'low.example.com',
            'priority' => 9,
            'proxy' => $proxy,
        ]);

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
        $active = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'active' => true,
        ]);
        $inactive = $this->makeProxy([
            'name' => 'dead',
            'host' => '10.0.0.9',
            'port' => 3128,
            'active' => false,
        ]);

        $rule = $this->makeRule([
            'pattern' => 'only-via-dead.com',
            'priority' => 1,
            'proxy' => $inactive,
        ]);

        $content = (new PacGenerator($this->createEm([$active], [$rule]), $this->createVersionService(), $this->getTranslator()))->generate();

        $this->assertStringNotContainsString('only-via-dead.com', $content);
        $this->assertStringNotContainsString('10.0.0.9', $content);
    }

    // --- помощники ---
    /**
     * @param array{ 
     *      scheme? : string,
     *      name? : string,
     *      host? : string,
     *      port? : int, 
     *      active? : bool      // по умолчанию,true
     * } $attributes 
     */
    private function makeProxy(array $attributes): ProxyServer
    {
        /** @var ProxyServer $p */
        $p = $this->newObject(ProxyServerFactory::class, $attributes + ['active' => true]);
        return $p;
    }

    /**
     * @param array{
     *      pattern?     : string,
     *      priority?    : int,
     *      proxy       : ProxyServer
     * } $attributes 
     */
    private function makeRule(array $attributes): PacRule
    {
        /** @var PacRule $r */
        $r = $this->newObject(PacRuleFactory::class, $attributes);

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
            static fn(string $class) => $class === \App\Entity\ProxyServer::class ? $proxyRepo : $ruleRepo
        );

        return $em;
    }
    private function createVersionService()
    {
        $version = $this->createStub(\App\Service\VersionService::class);
        $version->method('getVersion')->willReturn('1.0.0-test');
        return $version;
    }
}
