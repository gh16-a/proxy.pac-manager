<?php

// src/Service/PacFileParser.php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PacRuleImportDto;
use App\Dto\ProxyServerImportDto;
use App\Enum\SchemeType;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

class PacImportResult
{
    /** @var array<PacRuleImportDto>  */
    public array $rules = [];

    /** @var array<int, array{ message : string, value : string , field : string } > не распознанные условия  */
    public array $errors = [];

    public function hasData(): bool
    {
        return !empty($this->rules) || !empty($this->errors);
    }
}

final class PacFileParser
{
    public function __construct(private TranslatorInterface $translator) {}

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
            '/if\s*\(([^;{}]+?)\)\s*\{\s*return\s*["\']([^"\']*)["\'][\s;]*\}/is',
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

        $proxies = [];
        $rules = [];

        foreach ($blocks as $block) {
            $condition = str_replace("\n", '', trim($block[1]));
            $returnValue = trim($block[2]);

            $scheme = null;
            $host = null;
            $port = null;

            $proxy = null;

            if (preg_match($proxyRegex, $returnValue, $pm)) {
                $scheme = SchemeType::fromNormalized($pm[1]);
                $host = $pm[2];
                $port = (int) $pm[3];

                $newProxy = new ProxyServerImportDto(scheme: $scheme, host: $host, port: $port, field: $pm[0]);
                $hash = $newProxy->getHash();

                if (isset($proxies[$hash])) {
                    // не допускать создания дубликатов
                    $proxy = $proxies[$hash];
                } else {
                    // новый объект в кеше
                    $proxy = $proxies[$hash] = $newProxy;
                }
            }

            /** @var array<array{ pattern : string, field : string }> */
            $matchedPatterns = [];

            if (preg_match_all(
                '/\b(?:shExpMatch|dnsDomainIs)\s*\(\s*[A-Za-z_$][\w$]*\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/i',
                $condition,
                $patterns,
                PREG_SET_ORDER,
            )) {
                // (shExpMatch|dnsDomainIs)(host, %s)
                foreach ($patterns as $matches) {
                    $matchedPatterns[] = ['pattern' => $matches[1], 'field' => $matches[0]];
                    // исключение матча из полной строки условий
                    $condition = trim(str_replace($matches[0], '', $condition));
                }
            }

            if (preg_match_all(
                '/\b(?:isInNet)\s*\(\s*[A-Za-z_$][\w$]*\s*,\s*[\'"](\d{1,3}(?:\.\d{1,3}){3})[\'"]\s*,\s*[\'"](\d{1,3}(?:\.\d{1,3}){3})[\'"]\)/i',
                $condition,
                $patterns,
                PREG_SET_ORDER,
            )) {
                //isInNet(host, %s, %s)
                foreach ($patterns as $matches) {
                    $matchedPatterns[] = ['pattern' => "{$matches[1]}/{$matches[2]}", 'field' => $matches[0]];
                    $condition = trim(str_replace($matches[0], '', $condition));
                }
            }

            if (preg_match_all(
                '/\b\s*[A-Za-z_$][\w$]*\s*===?\s*[\'"]([^\'"]+)[\'"]\s*/i',
                $condition,
                $patterns,
                PREG_SET_ORDER,
            )) {
                // host == %s
                foreach ($patterns as $matches) {
                    $matchedPatterns[] = ['pattern' => $matches[1], 'field' => $matches[0]];
                    $condition = trim(str_replace($matches[0], '', $condition));
                }
            }

            $condition = trim(str_replace(['||'], '', $condition));

            // фильтрация игнорируемых строк
            $condition = preg_replace([
                '/\b(?:isPlainHostName)\s*\(\s*[A-Za-z_$][\w$]*\s*\)/i', // isPlainHostName(host)
                '/!?\s*[A-Za-z_$][\w$]*(?!\s*\()/', // !varname|varnam
            ], '', $condition);

            if ($condition) {
                $result->errors[] = [
                    'value' => $condition,
                    'field' => $block[0],
                    'message' => $this->translator->trans('import.parser.condition', [], 'validators'),
                ];
                continue;
            }

            foreach ($matchedPatterns as $matchedPattern) {
                $dto = $proxy === null
                    ? PacRuleImportDto::createDirect(
                        rawPattern: $matchedPattern['pattern'],
                        field: $matchedPattern['field'],
                    ) : PacRuleImportDto::create(
                        rawPattern: $matchedPattern['pattern'],
                        proxy: $proxy,
                        field: $matchedPattern['field'],
                    );
                $rules[$dto->getHash()] = $dto;
            }
        }

        $result->rules = array_values($rules);

        return $result;
    }
}
