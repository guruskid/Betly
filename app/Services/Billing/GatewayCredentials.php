<?php

namespace App\Services\Billing;

class GatewayCredentials
{
    /**
     * A gateway key is only usable when it is present and not a placeholder.
     *
     * `filled('REPLACE_PAYSTACK_SECRET_KEY')` is true, so an unchecked
     * placeholder would make an unconfigured gateway look live and the
     * manager would send some customers into a checkout that always fails.
     */
    public static function usable(?string $key): bool
    {
        $key = trim((string) $key);

        if ($key === '') {
            return false;
        }

        return ! preg_match('/^(replace|placeholder|your[_-])/i', $key)
            && ! str_contains(strtolower($key), 'placeholder');
    }
}
