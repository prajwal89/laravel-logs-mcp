<?php

declare(strict_types=1);

if (!function_exists('logsMcpConfigWithEnv')) {
    /**
     * Evaluate the package config file with the given environment values.
     *
     * The framework resolves env() when it boots, so the fallback order can only
     * be asserted by re-evaluating the file the way a host application would.
     * A null value removes the variable for the call and every value is
     * restored afterwards. PHPUnit publishes its configured variables through
     * putenv as well, so all three stores are changed and restored together.
     *
     * @param  array<string, string|null>  $values
     * @return array<string, mixed>
     */
    function logsMcpConfigWithEnv(array $values): array
    {
        $previous = [];

        foreach ($values as $key => $value) {
            $previous[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'had_env' => array_key_exists($key, $_ENV),
                'had_server' => array_key_exists($key, $_SERVER),
                'putenv' => getenv($key),
            ];

            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);

                continue;
            }

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv($key . '=' . $value);
        }

        try {
            return require __DIR__ . '/../../config/laravel-logs-mcp.php';
        } finally {
            foreach ($previous as $key => $state) {
                if ($state['had_env']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['had_server']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }

                if ($state['putenv'] === false) {
                    putenv($key);
                } else {
                    putenv($key . '=' . $state['putenv']);
                }
            }
        }
    }
}
