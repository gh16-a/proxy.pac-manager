<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Enum\SchemeType;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use App\Repository\PacRuleRepository;
use App\Service\Contracts\PatternExpressionInterface;
use App\Service\PacGenerator;
use App\Service\Tools\PatternExpression;
use App\Tests\Contracts\TranslatorTrait;
use App\Tests\Unit\Contracts\FactoryTrait;
use App\Tools\NetMaskHelper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

class PacGeneratorTest extends TestCase
{
    use TranslatorTrait;
    use FactoryTrait;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function testEmptyConfigGeneratesDirect(): void
    {
        $content = $this->newGenerator()->generate();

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
            'scheme' => SchemeType::Proxy,
        ]);
        $content = $this->newGenerator(['proxies' => [$proxy]])->generate();

        $this->assertStringNotContainsString('PROXY ', $content);
        $this->assertStringContainsString('return "DIRECT";', $content);
        $this->_assertDnsResolvingUsage($content);
    }

    public function testWildcardRuleRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'scheme' => SchemeType::Proxy,
        ]);
        $rule = $this->makeRule([
            'pattern' => '*.example.com',
            'priority' => 10,
            'proxy' => $proxy,
        ]);

        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString(
            sprintf('shExpMatch(host, "%s")', $rule->getPattern()),
            $content,
        );
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
        $this->_assertDnsResolvingUsage($content);
    }

    public function testPlainDomainRoutesThroughMatchDomain(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
            'scheme' => SchemeType::Proxy,
        ]);
        $rule = $this->makeRule([
            'pattern' => 'example.org',
            'priority' => 5,
            'proxy' => $proxy,
        ]);

        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString(
            sprintf('host == "%s"', $rule->getPattern()),
            $content,
        );
        $this->assertStringContainsString('PROXY 10.0.0.5:3128', $content);
        $this->_assertDnsResolvingUsage($content);
    }

    public function testBypassForLocalHostsAlwaysDirect(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
        ]);
        $content = $this->newGenerator([
            'proxies' => [$proxy],
        ])->generate();

        $this->assertStringContainsString('isPlainHostName(host)', $content);
        $this->assertStringContainsString('host === "localhost"', $content);
        $this->assertStringContainsString('shExpMatch(host, "*.localhost")', $content);
        $this->assertStringContainsString('host === "::1"', $content);
        $this->_assertDnsResolvingUsage($content);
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
        $content = $this->newGenerator([
            'em' => $this->createEm([$proxy], [$second, $first]),
        ])->generate();

        $posHigh = strpos($content, 'high.example.com');
        $posLow = strpos($content, 'low.example.com');

        $this->assertNotFalse($posHigh);
        $this->assertNotFalse($posLow);
        $this->assertLessThan(
            $posLow,
            $posHigh,
            'Правило с меньшим приоритетом должно идти раньше',
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testNeedResolveIpRuleMovedToEnd(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
        ]);
        $first = $this->makeRule([
            'pattern' => '1.2.3.4',
            'priority' => 1,
            'proxy' => $proxy,
        ]);
        $second = $this->makeRule([
            'pattern' => 'low.example.com',
            'priority' => 9,
            'proxy' => $proxy,
        ]);

        // мок учитывает orderBy — как реальный репозиторий из базы
        $content = $this->newGenerator([
            'em' => $this->createEm([$proxy], [$second, $first]),
        ])->generate();

        $posHigh = strpos($content, 'resolvedIp == "1.2.3.4"');
        $posLow = strpos($content, 'low.example.com');

        $this->assertNotFalse($posHigh);
        $this->assertNotFalse($posLow);
        $this->assertLessThan(
            $posHigh,
            $posLow,
            'Правило, не требующее dnsResolve(), должно идти раньше',
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testNeedResolveIpRuleGoesByPriorityWhenResortOff(): void
    {
        $proxy = $this->makeProxy([
            'name' => 'main',
            'host' => '10.0.0.5',
            'port' => 3128,
        ]);
        $first = $this->makeRule([
            'pattern' => '1.2.3.4',
            'priority' => 1,
            'proxy' => $proxy,
        ]);
        $second = $this->makeRule([
            'pattern' => 'low.example.com',
            'priority' => 9,
            'proxy' => $proxy,
        ]);

        // мок учитывает orderBy — как реальный репозиторий из базы
        $content = $this->newGenerator(
            [
                'em' => $this->createEm([$proxy], [$second, $first]),
            ],
            resortRules: false,
        )->generate();

        $posHigh = strpos($content, 'resolvedIp == "1.2.3.4"');
        $posLow = strpos($content, 'low.example.com');

        $this->assertNotFalse($posHigh);
        $this->assertNotFalse($posLow);
        $this->assertLessThan(
            $posLow,
            $posHigh,
            'Правило с меньшим приоритетом должно идти раньше',
        );
        $this->_assertDnsResolvingUsage($content);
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

        $content = $this->newGenerator([
            'proxies' => [$active],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringNotContainsString('only-via-dead.com', $content);
        $this->assertStringNotContainsString('10.0.0.9', $content);
        $this->_assertDnsResolvingUsage($content);
    }

    public function testIpv4Rule(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->ipv4()
            ->createOne();
        $proxy = $rule->getProxy();

        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);
        $this->assertStringContainsString(
            sprintf('resolvedIp == "%s"', $rule->getPattern()),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testWildCardIpv4Rule(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->wildCardIpv4()
            ->createOne();
        $proxy = $rule->getProxy();

        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);
        $this->assertStringContainsString(
            sprintf('shExpMatch(host, "%s")', $rule->getPattern()),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testWildcardSubdomain(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->wildcardSubdomain()
            ->createOne();
        $proxy = $rule->getProxy();

        $content = $this->newGenerator([
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);
        $this->assertStringContainsString(
            sprintf('shExpMatch(host, "%s")', $rule->getPattern()),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testLeadingDot(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->leadingDot()
            ->createOne();
        $proxy = $rule->getProxy();

        $content = $this->newGenerator([
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);
        $this->assertStringContainsString(
            sprintf('dnsDomainIs(host, "%s")', $rule->getPattern()),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testSingleCharMask(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->singleCharMask()
            ->createOne();
        $proxy = $rule->getProxy();

        $content = $this->newGenerator([
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);
        $this->assertStringContainsString(
            sprintf('host == "%s"', $rule->getPattern()),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testSamePatternAsProxyChain(): void
    {
        /** @var PacRule[] $rules */
        $rules = array_map(
            fn(int $priority): PacRule => $this->newFactory(PacRuleFactory::class)
                ->withProxy($this->newObject(ProxyServerFactory::class, ['host' => 'proxy_of_rule_priority_' . $priority]))
                ->createOne(['pattern' => '*.some.where.com', 'priority' => $priority]),
            [99, 55, 77],
        );

        $content = $this->newGenerator([
            'em' => $this->createEm(rules: $rules),
        ])->generate();

        foreach ($rules as $r) {
            $this->assertStringContainsString($r->getProxy()->getProxyString(), $content);
            $this->assertStringContainsString(
                sprintf('shExpMatch(host, "%s")', $r->getPattern()),
                $content,
            );
        }

        $this->_assertDnsResolvingUsage($content);
    }

    public function testCidrRule(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->cidr()
            ->createOne();
        $proxy = $rule->getProxy();
        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);

        [$net, $prefix] = explode('/', $rule->getPattern());
        $this->assertIsNumeric($prefix);
        $this->assertStringContainsString(
            sprintf(
                'isInNet(resolvedIp, "%s", "%s")',
                $net,
                NetMaskHelper::extractFull((int) $prefix),
            ),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    public function testNetmaskRule(): void
    {
        /** @var PacRule $rule */
        $rule = $this->newFactory(PacRuleFactory::class)
            ->subnet()
            ->createOne([
                'pattern' => '1.2.3.4/255.255.248.0',
            ]);
        $proxy = $rule->getProxy();
        $content = $this->newGenerator([
            'proxies' => [$proxy],
            'rules' => [$rule],
        ])->generate();

        $this->assertStringContainsString($proxy->getProxyString(), $content);

        [$net, $prefix] = explode('/', $rule->getPattern());
        $this->assertStringContainsString(
            sprintf(
                'isInNet(resolvedIp, "%s", "%s")',
                $net,
                $prefix,
            ),
            $content,
        );
        $this->_assertDnsResolvingUsage($content);
    }

    // --- помощники ---
    /**
     * @param array{
     *      SchemeType? : string,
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

    /**
     * @param ProxyServer[] $proxies
     * @param PacRule[] $rules
     */
    private function createEm(array $proxies = [], array $rules = []): EntityManagerInterface
    {
        $proxyRepo = $this->createMock(EntityRepository::class);
        $proxyRepo->expects($this->never())->method('findBy');
        //$proxyRepo->method('findBy')->willReturn($proxies);

        $ruleRepo = $this->createMock(PacRuleRepository::class);
        $ruleRepo->expects($this->never())->method('findBy');
        $ruleRepo->expects($this->never())->method('findAllWithProxyOrderedByPriority');

        $ruleRepo->method('findActiveForPacGeneration')->willReturnCallback(
            function () use ($rules) {
                $items = array_filter($rules, static fn(PacRule $r): bool => $r->getProxy()?->isActive() !== false); // filter with proxy.isActive || proxy = null
                usort($items, fn(PacRule $a, PacRule $b) => $a->getPriority() <=> $b->getPriority());

                return $items;
            },
        );

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class) => $class === ProxyServer::class ? $proxyRepo : $ruleRepo,
        );

        return $em;
    }

    private function createVersionService(): \App\Service\VersionService
    {
        $version = $this->createStub(\App\Service\VersionService::class);
        $version->method('getVersion')->willReturn('1.0.0-test');

        return $version;
    }

    private function getPatternExpression(): PatternExpressionInterface
    {
        return new PatternExpression();
    }

    /**
     * @param array{
     *      proxies? : ProxyServer[],
     *      rules?   : PacRule[],
     *      em?      : EntityManagerInterface,
     * } $params
     */
    private function newGenerator(array $params = [], bool $resortRules = true): PacGenerator
    {
        $proxies = $params['proxies'] ?? [];
        $rules = $params['rules'] ?? [];
        $em = $params['em'] ?? $this->createEm($proxies, $rules);

        return new PacGenerator(
            em: $em,
            vs: $this->createVersionService(),
            translator: $this->getTranslator(),
            patternExpression: $this->getPatternExpression(),
            resortRules: $resortRules,
        );
    }

    private function _assertDnsResolvingUsage(string $content): void
    {
        $this->assertStringContainsString('function resolveIp(host) {', $content);
    }
}
