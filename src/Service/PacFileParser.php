<?php

// src/Service/PacFileParser.php

declare(strict_types=1);

namespace App\Service;

use App\Enum\SchemeType;
use InvalidArgumentException;

class PacImportResult
{
    /** @var array<string, array{host: string, port: int, scheme: SchemeType}> */
    public array $proxies = [];

    /** @var array<int, array{pattern: string, host: string, port: int, scheme: SchemeType}> */
    public array $rules = [];

    /** @var array<int, string> паттерны с DIRECT или без распознанного прокси */
    public array $directSkipped = [];

    public function hasProxies(): bool
    {
        return $this->proxies !== [];
    }
}

final class PacFileParser
{
    /**
     * @throws InvalidArgumentException если не найдено ни одного правила
     */
    public function parse(string $content): PacImportResult
    {
        $result = new PacImportResult();

        // Комментарии: /* ... */ и однострочные // — но только на границе строки
        // или после ;/}/пробела, чтобы не портить строки вида "e.com/path//x" и http://
        $content = (string) preg_replace('#/\*.*?\*/#s', ' ', $content);
        $content = (string) preg_replace('#(?m)(?:^|(?<=[\\s;}]))//[^\\r\\n]*#', ' ', $content);

        // Условие не содержит ; и { — блок не перескакивает через предыдущие if
        // и не привязывает чужой домен к не своему прокси. return\s* — допускает return"..."
        if (!preg_match_all(
            '/if\s*\(([^;{}]+?)\)\s*\{\s*return\s*["\']([^"\']*)["\']/is',
            $content,
            $blocks,
            PREG_SET_ORDER,
        )) {
            throw new InvalidArgumentException('Не найдено ни одного правила вида if (...) { return ...; }.');
        }

        // \b перед схемой отсекает "myproxy.local"; хост начинается с буквы/цифры;
        // порт — 1–5 цифр; пробел между схемой и хостом только в пределах одной строки

        $types = join('|', array_map(static fn(SchemeType $s): string => preg_quote($s->value, '/'), SchemeType::cases()));
        $proxyRegex = '/\b(' . $types . ')[ \t]*([A-Za-z0-9][A-Za-z0-9._-]*):(\d{1,5})\b/i';

        foreach ($blocks as $block) {
            $condition = $block[1];
            $returnValue = trim($block[2]);

            $scheme = null;
            $host = null;
            $port = null;

            if (preg_match($proxyRegex, $returnValue, $pm)) {
                $scheme = SchemeType::tryFromNormalized($pm[1]);
                $host = $pm[2];
                $port = (int) $pm[3];

                $key = ($scheme->value ?? $pm[1]) . '-' . $host . ':' . $port;
                $result->proxies[$key] = [
                    'host' => $host,
                    'port' => $port,
                    'scheme' => $scheme,
                ];
            }

            if (!preg_match_all(
                '/\b(?:shExpMatch|dnsDomainIs)\s*\(\s*[A-Za-z_$][\w$]*\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/i',
                $condition,
                $patterns,
            )) {
                continue;
            }

            foreach ($patterns[1] as $pattern) {
                if ($scheme === null) {
                    $result->directSkipped[] = $pattern;
                    continue;
                }
                $result->rules[] = [
                    'pattern' => $pattern,
                    'host' => $host,
                    'port' => $port,
                    'scheme' => $scheme,
                ];
            }
        }

        // Дедупликация по pattern + прокси
        $seen = [];
        $result->rules = array_values(array_filter(
            $result->rules,
            function (array $r) use (&$seen): bool {
                $key = $r['pattern'] . '|'
                    . $r['scheme']->value . '-' . $r['host'] . ':' . $r['port'];

                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            },
        ));

        return $result;
    }
}
