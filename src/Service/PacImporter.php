<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PacImportError;
use App\Dto\PacImportResult;
use App\Dto\PacParseResult;
use App\Dto\ProxyServerImportDto;
use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Doctrine\ORM\EntityManagerInterface;
use Stringable;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PacImporter
{
    public function __construct(
        private EntityManagerInterface $em,
        private PacFileParser $parser,
        private ValidatorInterface $validator,
    ) {}

    public function import(string $pacContent): PacImportResult
    {
        $pacParseResult = $this->parser->parse($pacContent);

        if (!$pacParseResult->rules) {
            // правил для импорта нет, досрочный выход
            return new PacImportResult(errors: $pacParseResult->errors);
        }

        return $this->process($pacParseResult);
    }

    private function process(PacParseResult $pacParseResult): PacImportResult
    {
        $proxiesCreated = 0;
        $rulesAdded = 0;
        $rulesSkipped = 0;
        $errors = $pacParseResult->errors;  // учтены ошибки парсинга файла

        /** @var array<string, ProxyServer> $existing список прокси из базы и вновь добавленных [ 'hashproxy1' => proxyServer1, ...] */
        $existing = [];

        foreach ($this->em->getRepository(ProxyServer::class)->findAll() as $p) {
            $existing[$this->proxyServerExistingCacheKeyMaker($p)] = $p;
        }

        // следующий приоритет после максимума среди существующих правил
        $maxPriority = (int) $this->em->createQueryBuilder()
            ->select('COALESCE(MAX(r.priority), 0)')
            ->from(PacRule::class, 'r')
            ->getQuery()->getSingleScalarResult();

        /**
         * @var array<string, array<ProxyServer>> $databasePatternProxies
         * группировка всех прокси из базы для заданного шаблона [ 'pattern1' : [proxy1,proxy2] ] */
        $databasePatternProxies
            = array_reduce(
                $this->em->getRepository(PacRule::class)->findAllWithProxyOrderedByPriority(),
                static function (array $carry, PacRule $r): array {
                    $carry[$r->getPattern()][] = $r->getProxy();

                    return $carry;
                },
                [],
            );

        /** @var array<string> $filteredPatterns безусловная фильтрация в результате данных шаблонов */
        $filteredPatterns = $this->getFilteredPatterns();

        foreach ($pacParseResult->rules as $pacRuleDto) {
            $pattern = $pacRuleDto->getPattern();

            if (in_array($pattern, $filteredPatterns)) {
                // безусловный пропуск указанных шаблонов
                continue;
            }

            // Запускаем валидацию PacRuleImportDto и вложенного ProxyServerImportDto (#[Assert\Valid])
            $violations = $this->validator->validate($pacRuleDto);

            if (count($violations) > 0) {
                foreach ($violations as $violation) {
                    $invalidValue = $violation->getInvalidValue();
                    // $violation->getMessage() уже переведено на текущую локаль из домена validators
                    $errors[] = new PacImportError(
                        value: match (true) {
                            is_scalar($invalidValue) => (string) $invalidValue,
                            $invalidValue instanceof Stringable => (string) $invalidValue,
                            default => $pacRuleDto->pattern->value,
                        },
                        field: $pacRuleDto->field,
                        message: $violation->getMessage(),
                    );
                }
                continue;
            }

            $proxyDto = $pacRuleDto->proxy;

            if ($pacRuleDto->isDirect) {
                $proxy = null;
            } else {
                $key = $this->proxyServerDtoExistingCacheKeyMaker($proxyDto);

                if (isset($existing[$key])) {
                    // был в базе, либо добавлен на предыдущих циклах
                    $proxy = $existing[$key];
                } else {
                    // автосоздание в базе прокси, так как отсутствует
                    $proxy = $this->buildProxyServer($proxyDto);
                    $existing[$key] = $proxy;

                    $this->em->persist($proxy);
                    $proxiesCreated++;
                }
            }

            // пропускаем, если правило c тками прокси уже есть в базе
            if (in_array($proxy, $databasePatternProxies[$pattern] ?? [], true)) {
                $rulesSkipped++;
                continue;
            }

            $rule = new PacRule();
            $rule->setPattern($pattern);
            $rule->setPriority(++$maxPriority);
            $proxy?->addRule($rule);

            $this->em->persist($rule);
            $rulesAdded++;
        }

        $this->em->flush();

        return new PacImportResult(
            proxiesCreated: $proxiesCreated,
            rulesAdded: $rulesAdded,
            rulesSkipped: $rulesSkipped,
            errors: $errors,
        );
    }

    private function proxyServerExistingCacheKeyMaker(ProxyServer $p): string
    {
        return $p->getScheme()->value . '-' . $p->getHost() . ':' . $p->getPort();
    }
    private function proxyServerDtoExistingCacheKeyMaker(ProxyServerImportDto $p): string
    {
        return $p->scheme->value . '-' . $p->host . ':' . $p->port;
    }

    private function buildProxyServer(ProxyServerImportDto $proxyDto): ProxyServer
    {
        $proxy = new ProxyServer();
        $proxy->setName('imported-' . $proxyDto->host);
        $proxy->setHost($proxyDto->host);
        $proxy->setPort($proxyDto->port);
        $proxy->setScheme($proxyDto->scheme);
        $proxy->setActive(true);

        return $proxy;
    }

    /**
     * запрет в результате данных шаблонов
     * @return array<string>
     */
    private function getFilteredPatterns(): array
    {
        return [
            '::1',
        ];
    }
}
