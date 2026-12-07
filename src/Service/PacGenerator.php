<?php

namespace App\Service;

use App\Entity\PacRule;
use App\Enum\PatternType;
use App\Contracts\PacGeneratorInterface;
use App\Service\VersionService;
use App\Service\Tools\NetMaskHelper;
use App\Service\Contracts\PatternExpressionInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PacGenerator implements PacGeneratorInterface
{
    private string $defaultTarget = 'DIRECT';

    public function __construct(
        private EntityManagerInterface $em,
        private VersionService $vs,
        private TranslatorInterface $translator,
        private readonly PatternExpressionInterface $patternExpression,
        #[Autowire(param: 'app.pac.filename')]
        private readonly string $pacFilename = 'proxy.pac',
        #[Autowire(param: 'kernel.debug')]
        private readonly bool $debug = false,
    ) {}

    public function generate(): string
    {
        $rules = $this->em->getRepository(PacRule::class)
            ->findBy([], ['priority' => 'ASC', 'id' => 'ASC']);

        /**
         * Группы правил
         *
         * Формат: `[тип => [ [pattern => [proxyString, ...]] ]]`, где:
         * - тип: одно из значений {@see PatternType}
         * - pattern: {@see PacRule::$pattern}
         * - proxyString: результат {@see \App\Entity\ProxyServer::getProxyString()}
         *
         * Пример 1: `['net_cidr' => [
         *                  [proxy.chain.where.rule' => ['proxy host1:1234', 'proxy host2:4321']], ] ]`
         * 
         * Пример 2: `['net_cidr' => [
         *                  ['same.where.rule' => ['proxy host1:1234']],
         *                  ['same.where.rule' => ['proxy host2:4321']], ] ]`
         *
         * @var array<string, array<int, array<string, string[]>>>
         */
        $patternGroups = [];
        while ($rule = array_shift($rules)) {
            $proxy = $rule->getProxy();
            if (!$proxy || !$proxy->isActive()) {
                continue;
            }
            // в текущей реализации прокси для одинаковых шаблонов объединяются в одном условии и для него создается цепочка прокси
            $patternGroups[$rule->getType()->value]['fake_group_of_' . $rule->getPattern()][$rule->getPattern()][] = $proxy->getProxyString();
        }

        // ключи PatternType::NetCidr, PatternType::NetMask перемещаем в конец списка (для js проверок после dnsResolve(host))
        $patternGroups = (static fn(array $patternGroups, array $filterType): array =>
        array_diff_key($patternGroups, $filterType) + array_intersect_key($patternGroups, $filterType))($patternGroups, [
            PatternType::NetCidr->value => [],
            PatternType::NetMask->value => [],
        ]);

        $isInNetIsAddedJsScript = false;
        $body = [];
        foreach ($patternGroups as $groupType => $patterns) {
            if (
                !$isInNetIsAddedJsScript &&
                in_array(PatternType::from($groupType), [PatternType::NetCidr, PatternType::NetMask], true)
            ) {
                // once adding script when catched type
                $isInNetIsAddedJsScript = !$isInNetIsAddedJsScript;
                $body[] = $this->getIsInNetJsScript();
            }

            foreach ($patterns as $patternData) {
                foreach ($patternData as $pattern => $proxyStrings) {
                    $body[] = sprintf(
                        '    if (%s) { return %s; }',
                        $this->patternExpression->transform($pattern, PatternType::from($groupType)),
                        // цепочка прокси
                        json_encode(join('; ', $proxyStrings), JSON_UNESCAPED_SLASHES)
                    );
                }
            }
            unset($patternGroups[$groupType]);
        }
        unset($patternGroups);

        $lastModified = ($this->lastModified()?->setTimezone(new \DateTimeZone('UTC')))->format(DATE_ATOM) ?? '-';

        return implode("\n", [
            "// {$this->pacFilename}" . ' — ' . $this->translator->trans('pac_file.changed_by') . " $lastModified",
            'function FindProxyForURL(url, host) {',
            '    host = (host || "").toLowerCase();',
            '    if (isPlainHostName(host) ||',
            '        shExpMatch(host, "localhost") ||',
            '        shExpMatch(host, "127.*") ||',
            '        shExpMatch(host, "10.*") ||',
            '        shExpMatch(host, "192.168.*") ||',
            '        shExpMatch(host, "172.16.*") ||',
            '        shExpMatch(host, "172.17.*") ||',
            '        shExpMatch(host, "172.18.*") ||',
            '        shExpMatch(host, "172.19.*") ||',
            '        shExpMatch(host, "172.2?.*") ||',
            '        shExpMatch(host, "172.30.*") ||',
            '        shExpMatch(host, "172.31.*") ||',
            '        isInNet(dnsResolve(host), "169.254.0.0", "255.255.0.0")) {',
            '        return "DIRECT";',
            '    }',
            '',
            implode("\n", $body),
            '',
            "    return \"{$this->defaultTarget}\";",
            '}',
        ]);
    }

    /**
     * дата последнего изменения списка прокси или правил
     */
    public function lastModified(): ?\DateTimeImmutable
    {
        $ruleDate = $this->em->createQuery(
            'SELECT MAX(r.updatedAt) FROM App\Entity\PacRule r'
        )->getSingleScalarResult();

        $proxyDate = $this->em->createQuery(
            'SELECT MAX(p.updatedAt) FROM App\Entity\ProxyServer p'
        )->getSingleScalarResult();

        $dates = array_filter([$ruleDate, $proxyDate]);

        return $dates === [] ? null : new \DateTimeImmutable(max($dates));
    }

    public function getVersion(): string
    {
        return $this->vs->getVersion();
    }

    private function getIsInNetJsScript(): string
    {
        return <<<js

    var originalDnsResolve = dnsResolve;
    dnsResolve = (function () {
        var _cache = {};
        return function (host) {
            if (!host) return null;
            if (Object.prototype.hasOwnProperty.call(_cache, host)) {
                return _cache[host];
            }
            var ip = originalDnsResolve(host);
            _cache[host] = ip || "";
            return _cache[host];
        };
    })();

    function resolveIp(host) {
        var ipRegex = /^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}$/;
        return ipRegex.test(host) ? host : dnsResolve(host));
    }
    var resolvedIp = resolveIp(host);
      // DNS не ответил, проверять ip адреса нет смысла
    if (!resolvedIp) {
        return "{$this->defaultTarget}";
    }

    var originalIsInNet = isInNet;
    function isInNet(host, pattern, mask) {
        return resolvedIp && originalIsInNet(resolvedIp, pattern, mask);
    }

js;
    }
}
