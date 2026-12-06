<?php

namespace App\Service;

use App\Entity\PacRule;
use App\Service\VersionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PacGenerator
{
    public function __construct(
        private EntityManagerInterface $em, 
        private VersionService $vs, 
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.pac.filename')]
        private readonly string $pacFilename = 'proxy.pac',
    ) {}

    public function generate(): string
    {
        $rules = $this->em->getRepository(PacRule::class)
            ->findBy([], ['priority' => 'ASC', 'id' => 'ASC']);

        // группировка по одинаковым шаблонам, но разным прокси серверам
        $patterns = [];
        while ($rule = array_shift($rules)) {
            $proxy = $rule->getProxy();
            if (!$proxy || !$proxy->isActive()) {
                continue;
            }
            $patterns[$rule->getPattern()][] = $proxy->getProxyString();
        }

        $body = [];
        foreach ($patterns as $pattern => $proxyStrings) {
            $body[] = sprintf(
                '    if (%s) { return %s; }',
                $this->makeConditionTemplate($pattern),
                // цепочка прокси
                json_encode(join('; ', $proxyStrings), JSON_UNESCAPED_SLASHES)
            );
        }
        unset($patterns);

        $lastModified = ($this->lastModified()?->setTimezone(new \DateTimeZone('UTC')))->format(DATE_ATOM) ?? '-';

        return implode("\n", [
            "// {$this->pacFilename}".' — '.$this->translator->trans('pac_file.changed_by') ." $lastModified",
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

    /**
     * генерация шаблона строки условия
     */
    private function makeConditionTemplate(string $pattern): string
    {
        return sprintf(
            match (1) {
                // содержит символы "*?" для поиска 
                preg_match('/[*?]/', $pattern) => 'shExpMatch(host, %s)',
                // начинается с домена - проверяется точное соответствие 
                preg_match('/^[\w-]/', $pattern) => 'host == %s',
                default => 'dnsDomainIs(host, %s)'
            },
            json_encode($pattern, JSON_UNESCAPED_SLASHES)
        );
    }
}
