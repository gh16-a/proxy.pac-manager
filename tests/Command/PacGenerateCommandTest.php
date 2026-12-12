<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Story\PacRulesStory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PacGenerateCommandTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;

    public const COMMAND = 'app:pac:generate';

    public function setUp(): void
    {
        self::bootKernel();
    }

    #[DataProvider('checkedOptions')]
    public function testCheckCommandOption(string $option, ?string $expectedExceptionClass = null, string $expectedSubstring = ''): void
    {
        if ($expectedExceptionClass) {
            $this->expectException($expectedExceptionClass);
        }

        $tester = new CommandTester((new Application(self::$kernel))->find(self::COMMAND));

        // need to build input because
        // if several options in option string, it looks like  "--optionwithoutvalue --optionwithvalue=optionvalue ... "
        $input = array_reduce(
            explode(' ', $option),
            static function (array $carry, string $v): mixed {
                [$name, $val] = array_pad(explode('=', trim($v)), 2, null);
                $carry[$name] = $val ? trim($val) : true;

                return $carry;
            },
            [],
        );
        $tester->execute($input);

        $tester->assertCommandIsSuccessful();
        $output = $tester->getDisplay();

        if ($expectedSubstring) {
            $this->assertStringContainsString($expectedSubstring, $output, 'Text not found');
        }
    }

    /**
     * @return array{
     *      output: string,
     *      proxies: ProxyServer[]
     * }
     */
    public function testFastCheckDryRunResult()
    {
        PacRulesStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);

        $tester = new CommandTester((new Application(self::$kernel))->find(self::COMMAND));
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        $output = $tester->getDisplay();

        $this->assertStringContainsString(
            $expectedSubstring = 'function FindProxyForURL(url, host)',
            $output,
            sprintf('Expected pattern "%s" is not found', $expectedSubstring),
        );

        return ['output' => $output, 'proxies' => $em->getRepository(ProxyServer::class)->findAll()];
    }

    /**
     * @param array{ output: string, proxies : ProxyServer[] } $data
     */
    #[Depends('testFastCheckDryRunResult')]
    public function testFastCheckGeneratedProxyRedirects(array $data): void
    {
        ['output' => $output, 'proxies' => $proxies] = $data;
        // check unical proxy redirect strings in result

        $proxyTargets = array_filter(
            array_map(
                static fn(ProxyServer $p): mixed => $p->isActive() ? "{$p->getScheme()->value} {$p->getHost()}:{$p->getPort()}" : null,
                $proxies,
            ),
        );

        $inactiveProxyTargets = array_filter(
            array_map(
                static fn(ProxyServer $p): mixed => !$p->isActive() ? "{$p->getScheme()->value} {$p->getHost()}:{$p->getPort()}" : null,
                $proxies,
            ),
        );

        $foundProxies = [];

        if (preg_match_all('/(PROXY|HTTPS?|SOCKS[45]) +([\w\d._-]+:[\d]+)/', $output, $matches)) { // ([\w-_\.]+:\d+)
            $foundProxies = array_unique(array_map(
                static fn(string $m1, string $m2): mixed => "$m1 $m2",
                $matches[1],
                $matches[2],
            ));
        }

        $this->assertEmpty(array_intersect($foundProxies, $inactiveProxyTargets), 'Found used inactive proxy');
        $this->assertSameSize(array_intersect($foundProxies, $proxyTargets), $proxyTargets, 'Found unused configured proxy');

        $this->assertEquals(array_diff($foundProxies, $proxyTargets), [], 'Configured proxy redirects are not found');
    }

    /**
     * @param array{ output: string, proxies : ProxyServer[] } $data
     */
    #[Depends('testFastCheckDryRunResult')]
    public function testFastCheckGeneratedPatterns(array $data): void
    {
        ['output' => $output, 'proxies' => $proxies] = $data;

        $this->assertNotEmpty($output);

        $expectedSubstrings = array_reduce($proxies, static function (array $carry, ProxyServer $p): array {
            if ($p->isActive()) {
                $carry = array_merge(
                    $carry,
                    array_map(
                        static fn(PacRule $r): string => $r->getPattern(),
                        $p->getRules()->toArray(),
                    ),
                );
            }

            return $carry;
        }, []);

        foreach ($expectedSubstrings as $expectedSubstring) {
            $this->assertStringContainsString($expectedSubstring, $output, sprintf('Expected pattern "%s" is not found', $expectedSubstring));
        }
    }

    /**
     * @return array<string, array{
     *     option: string,
     *     expectedExceptionClass?: class-string<Throwable>,
     *     expectedSubstring?: string,
     * }>
     */
    public static function checkedOptions(): array
    {
        $ret = [];
        $option = '';

        $ret[$option = '--uknown-option'] = ['option' => $option, 'expectedExceptionClass' => InvalidOptionException::class];
        $ret[$option = '--about'] = ['option' => $option, 'expectedSubstring' => 'PAC Manager'];
        $ret[$option = '--dry-run'] = ['option' => $option, 'expectedSubstring' => 'function FindProxyForURL(url, host)'];
        $ret[$option = '--locale=en --dry-run'] = ['option' => $option, 'expectedSubstring' => 'function FindProxyForURL(url, host)'];

        return $ret;
    }
}
