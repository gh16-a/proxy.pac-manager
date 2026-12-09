<?php

declare(strict_types=1);

namespace App\Tools;

use OutOfRangeException;

final readonly class NetMaskHelper
{
    public static function new(): self
    {
        return new self();
    }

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
        if (!$this->isIpv4Valid($ip)) {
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
        $longMask = ip2long($mask);

        if ($longMask === false) {
            return false;
        }

        // Приводим к беззнаковому 32-битному числу (работает одинаково на 32-bit и 64-bit PHP)
        $unsignedMask = (int) sprintf('%u', $longMask);

        // Инвертируем 32 бита и прибавляем 1
        $invertedPlusOne = ((~$unsignedMask) & 0xFFFFFFFF) + 1;

        // Проверяем, является ли число степенью двойки: (x & (x - 1)) === 0
        // Примечание: для 0.0.0.0 ($unsignedMask === 0) $invertedPlusOne равно 2^32 (степень двойки), проверка тоже вернет true
        return ($invertedPlusOne & ($invertedPlusOne - 1)) === 0;
    }

    public function isIpv4Valid(string $ip): bool
    {
        $parsed = explode('.', $ip, 4);

        if (count($parsed) !== 4) {
            return false;
        }

        return empty(array_filter(
            $parsed,
            static fn(string $p): bool => ($p !== '0' && $p[0] === '0') || !($p >= 0 && $p <= 255),
        ));
    }
}
