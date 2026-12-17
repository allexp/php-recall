<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Передаёт PHP-код внутреннему сервису изолированного выполнения. */
final class SandboxClient
{
    private const MAX_CODE_BYTES = 20_000;
    private const TIMEOUT_SECONDS = 6;
    private const UNAVAILABLE = 'Сервис песочницы временно недоступен.';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $runnerUrl,
        private readonly string $runnerToken,
    ) {
    }

    /** @return array{output: string, exit_code: int|null, timed_out: bool} */
    public function run(string $code): array
    {
        if (trim($code) === '') {
            throw new \InvalidArgumentException('Введите PHP-код для запуска.');
        }
        if (strlen($code) > self::MAX_CODE_BYTES) {
            throw new \InvalidArgumentException('Код не должен превышать 20 КБ.');
        }
        if (!str_contains($code, '<?php')) {
            $code = "<?php\n" . $code;
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->runnerUrl, '/') . '/run', [
                'headers' => ['Authorization' => 'Bearer ' . $this->runnerToken],
                'json' => ['code' => $code],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
                'max_redirects' => 0,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException(self::UNAVAILABLE);
            }

            $data = $response->toArray(false);
        } catch (HttpClientException $exception) {
            throw new \RuntimeException(self::UNAVAILABLE, previous: $exception);
        }

        if (
            !is_string($data['output'] ?? null)
            || !array_key_exists('exit_code', $data)
            || ($data['exit_code'] !== null && !is_int($data['exit_code']))
            || !is_bool($data['timed_out'] ?? null)
        ) {
            throw new \RuntimeException(self::UNAVAILABLE);
        }

        return [
            'output' => $data['output'],
            'exit_code' => $data['exit_code'],
            'timed_out' => $data['timed_out'],
        ];
    }
}
