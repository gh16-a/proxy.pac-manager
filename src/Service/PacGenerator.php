<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\PacGeneratorInterface;
use App\Entity\PacRule;
use App\Enum\PatternType;
use App\Service\Contracts\PatternExpressionInterface;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        #[Autowire(param: 'app.pac.bypass_local')]
        private readonly bool $bypassLocal = true,
    ) {}

    public function generate(): string
    {
        /** @var array<int, PatternType> $endRulesTypes проверки, требующие dnsResolve(), помещаются послеостальных правил */
        $endRulesTypes = [
            PatternType::NetCidr,
            PatternType::NetMask,
            PatternType::NetIpv4,
        ];

        /** @var PacRule[] $resortedRules часть типов правил перенесена в конец списка */
        $resortedRules = (function (array $rules, array $endListFilter) {
            $rulesGroups = array_reduce(
                $rules,
                function (array $carry, PacRule $r) use ($endListFilter): array {
                    if (in_array($r->getPatternType(), $endListFilter, true)) {
                        $carry['after'][] = $r;
                    } else {
                        $carry['before'][] = $r;
                    }

                    return $carry;
                },
                [],
            );

            return array_merge($rulesGroups['before'] ?? [], $rulesGroups['after'] ?? []);
        })(
            $this->em->getRepository(PacRule::class)->findActiveForPacGeneration(),
            $endRulesTypes
        );

        $isJsActivatedResolveIp = false;
        $body = [];

        while ($rule = array_shift($resortedRules)) {
            if (
                !$isJsActivatedResolveIp
                && in_array($rule->getPatternType(), $endRulesTypes, true)
            ) {
                // once adding script when catched type
                $isJsActivatedResolveIp = true;
                $body[] = <<<js
    
    if (resolvedIp === undefined) {
        resolvedIp = resolveIp(host);
    }
    // DNS не ответил, проверять ip адреса нет смысла
    if (!resolvedIp) {
        return "{$this->defaultTarget}";
    }

js;
            }

            $body[] = sprintf(
                '    if (%s) { return %s; }',
                $this->patternExpression->transform($rule->getPattern(), $rule->getPatternType()),
                // цепочка прокси
                json_encode($rule->getTarget(), JSON_UNESCAPED_SLASHES),
            );
        }

        $lastModified = $this->lastModified()?->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM) ?? '-';

        return implode("\n", [
            "// {$this->pacFilename}" . ' — ' . $this->translator->trans('pac_file.changed_by') . " $lastModified",
            'function FindProxyForURL(url, host) {',
            $this->bypassLocal ? $this->getBypasJsScript() : '',
            $this->getIsInNetJsScript(),
            '    host = (host || "").toLowerCase();',
            '',
            implode("\n", $body),
            '',
            "    return \"{$this->defaultTarget}\";",
            '}',
        ]);
    }

    /**
     * дата последнего изменения списка прокси или правил.
     */
    public function lastModified(): ?DateTimeImmutable
    {
        $ruleDate = $this->em->createQuery(
            'SELECT MAX(r.updatedAt) FROM App\Entity\PacRule r',
        )->getSingleScalarResult();

        $proxyDate = $this->em->createQuery(
            'SELECT MAX(p.updatedAt) FROM App\Entity\ProxyServer p',
        )->getSingleScalarResult();

        $dates = array_filter([$ruleDate, $proxyDate]);

        return $dates === [] ? null : new DateTimeImmutable(max($dates));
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
        return ipRegex.test(host) ? host : dnsResolve(host);
    }
    var resolvedIp;

    var originalIsInNet = isInNet;
    isInNet=function(host, pattern, mask) {
        if (resolvedIp === undefined){
            resolvedIp = resolveIp(host)
        }
        return resolvedIp && originalIsInNet(resolvedIp, pattern, mask);
    };

js;
    }

    private function getBypasJsScript(): string
    {
        return <<<js
    if (
        isPlainHostName(host) ||
        host === "localhost" ||
        shExpMatch(host, "*.localhost") ||
        host === "127.0.0.1" ||
        host === "::1"
    ) {
        return "DIRECT";
    }
js;
    }
}
