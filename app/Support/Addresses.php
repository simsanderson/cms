<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Email addresses typed into one box, for people who are told things but have no account. */
class Addresses
{
    /** @return array<int, string> */
    public static function parse(?string $text, string $field): array
    {
        $addresses = array_values(array_unique(preg_split('/[\s,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY)));

        if (count($addresses) > 10) {
            throw ValidationException::withMessages([$field => __('Ten addresses at most.')]);
        }

        foreach ($addresses as $address) {
            if (Validator::make(['a' => $address], ['a' => 'email'])->fails()) {
                throw ValidationException::withMessages([$field => __('This is not an email address: :address', ['address' => $address])]);
            }
        }

        return $addresses;
    }
}
