<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TronAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || strlen($value) !== 34 || $value[0] !== 'T') {
            $fail('Enter a 34-character public TRON address beginning with T.');
            return;
        }

        // A TRON Base58Check address is a network byte, 20 address bytes and a four-byte checksum.
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $bytes = array_fill(0, 25, 0);
        foreach (str_split($value) as $char) {
            $carry = strpos($alphabet, $char);
            if ($carry === false) {
                $fail('The address contains an invalid Base58 character.');
                return;
            }
            for ($i = 24; $i >= 0; --$i) {
                $carry += 58 * $bytes[$i];
                $bytes[$i] = $carry % 256;
                $carry = intdiv($carry, 256);
            }
            if ($carry !== 0) {
                $fail('The TRON address is invalid.');
                return;
            }
        }

        $raw = pack('C*', ...$bytes);
        $payload = substr($raw, 0, 21);
        $checksum = substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4);
        if ($bytes[0] !== 0x41 || !hash_equals($checksum, substr($raw, 21))) {
            $fail('The TRON address checksum is invalid.');
        }
    }
}
