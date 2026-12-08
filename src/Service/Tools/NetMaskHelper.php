<?php

declare(strict_types=1);

namespace App\Service\Tools;

use OutOfRangeException;

final readonly class NetMaskHelper
{
    /**
     * Extract from int (e.g. 1.2.3.4/{prefix} ) netmask.
     *
     * @param int $prefix 0..32
     *
     * @throws OutOfRangeException
     */
    public static function extractFull(int $prefix): string
    {
        if ($prefix < 0 || $prefix > 32) {
            throw new OutOfRangeException('Префикс маски должен быть от 0 до 32');
        }

        $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix));

        return long2ip($mask);
    }

    public function isValidIpv4WithMask(string $input): bool
    {
        // Разделяем строку по слэшу (должно быть ровно 2 части: IP и маска)
        $parts = explode('/', $input);

        if (count($parts) !== 2) {
            return false;
        }

        [$ip, $mask] = $parts;

        // 1. Проверяем сам IPv4-адрес
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        // 2. Вариант А: Маска в формате CIDR (число от 0 до 32)
        if (ctype_digit($mask)) {
            $cidr = (int) $mask;

            // Запрещаем ведущие нули вроде /08 (кроме самого '0')
            if ($mask !== '0' && str_starts_with($mask, '0')) {
                return false;
            }

            return $cidr >= 0 && $cidr <= 32;
        }

        // 3. Вариант Б: Полная маска подсети (например, 255.255.255.0)
        return $this->isValidSubnetMask($mask);
    }

    public function isValidSubnetMask(string $mask): bool
    {
        if (filter_var($mask, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $long = ip2long($mask);

        if ($long === false) {
            return false;
        }

        // Инвертируем биты маски (~$long) и прибавляем 1.
        // Если маска валидна, результат обязан быть степенью двойки (в двоичном виде — одна единица и нули)
        $inverted = ~$long & 0xFFFFFFFF;

        return ($inverted & ($inverted + 1)) === 0;
    }
}
