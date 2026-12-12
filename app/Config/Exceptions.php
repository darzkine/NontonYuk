<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Debug\ExceptionHandler;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use Psr\Log\LogLevel;
use Throwable;

/**
 * Setup how the exception handler works.
 */
class Exceptions extends BaseConfig
{
    public bool $log = true;

    /**
     * @var list<int>
     */
    public array $ignoreCodes = [404];

    public string $errorViewPath = APPPATH . 'Views/errors';

    /**
     * Redact sensitive credentials and tokens from debug traces.
     *
     * @var list<string>
     */
    public array $sensitiveDataInTrace = [
        'password',
        'password_hash',
        'api_token',
        'token',
        'Authorization',
        'headers/authorization',
    ];

    public bool $logDeprecations = true;

    public string $deprecationLogLevel = LogLevel::WARNING;

    public function handler(int $statusCode, Throwable $exception): ExceptionHandlerInterface
    {
        return new ExceptionHandler($this);
    }
}
