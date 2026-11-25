<?php

namespace App\Service;

use App\Entity\PacRule;
use App\Service\VersionService;
use Doctrine\ORM\EntityManagerInterface;

class PacGenerator
{
    public function __construct(private EntityManagerInterface $em, private VersionService $vs) {}

    public function generate(): string
    {
        $rules = $this->em->getRepository(PacRule::class)
            ->findBy([], ['priority' => 'ASC', 'id' => 'ASC']);

        $body = [];
        foreach ($rules as $rule) {
            $proxy = $rule->getProxy();
            if (!$proxy || !$proxy->isActive()) {
                continue;
            }

            $body[] = sprintf(
                '        if (matchDomain(host, %s)) { return %s; }',
                json_encode($rule->getPattern(), JSON_UNESCAPED_SLASHES),
                json_encode($proxy->getProxyString(), JSON_UNESCAPED_SLASHES)
            );
        }

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM);

        return implode("\n", [
            '// proxy.pac — сгенерировано PAC Manager ' . $now,
            'function matchDomain(host, domain) {',
            '    if (!domain) return false;',
            '    if (domain.indexOf("*") !== -1) {',
            '        var re = new RegExp("^" + domain.replace(/[.+?^${}()|[\\]\\\\]/g, "\\\\$&").replace(/\\*/g, "[^.]*") + "$", "i");',
            '        return re.test(host);',
            '    }',
            '    return host === domain || host.slice(-domain.length - 1) === "." + domain;',
            '}',
            '',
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
            '    return "DIRECT";',
            '}',
        ]);
    }

    public function getVersion() : string 
    {
        return $this->vs->getVersion();
    }
}
