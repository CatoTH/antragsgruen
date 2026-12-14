<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify;

use app\components\HTMLTools;
use GuzzleHttp\{Client, RequestOptions};
use Yii;
use yii\helpers\Markdown;

/**
 * Thin wrapper around the Joulefish Simplification API.
 *
 * Simplification is an optional enhancement (both for SectionAutofill and for on-demand reader
 * requests), so any transport, HTTP, or payload failure is caught and reported as null rather than
 * thrown — it must never break a motion save.
 */
class JoulefishClient
{
    public const MODE_PLAIN = 'plain';
    public const MODE_EASY = 'easy';
    private const DEFAULT_TIMEOUT_SECONDS = 60;

    private ?Client $client;
    private ?string $lastError = null;

    public function __construct(
        private readonly string $endpoint,
        private readonly string $apiKey = '',
        ?Client $client = null,
        private readonly int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
    ) {
        $this->client = $client;
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $this->client = new Client();
        }
        return $this->client;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Calls the simplification API for $text in $mode ('plain' or 'easy').
     *
     * @return array{simplifiedText: string, styleApplied: string, modeUsed: string}|null
     *         Returns null on empty input, network/HTTP error, or unexpected response shape.
     */
    public function simplify(string $text, string $mode = self::MODE_PLAIN): ?array
    {
        $this->lastError = null;

        if (trim($text) === '' || trim($this->endpoint) === '') {
            return null;
        }

        if (!in_array($mode, [self::MODE_PLAIN, self::MODE_EASY], true)) {
            $mode = self::MODE_PLAIN;
        }

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        if ($this->apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        try {
            $response = $this->getClient()->post($this->endpoint, [
                RequestOptions::HEADERS => $headers,
                RequestOptions::JSON => [
                    'text' => $text,
                    'mode' => $mode,
                ],
                RequestOptions::TIMEOUT => $this->timeoutSeconds,
                RequestOptions::HTTP_ERRORS => false,
            ]);

            $statusCode = $response->getStatusCode();
            $body = (string)$response->getBody();
            $data = json_decode($body, true);

            if ($statusCode >= 200 && $statusCode < 300 && is_array($data)) {
                $simplifiedText = (string)($data['simplifiedText'] ?? $data['text'] ?? '');
                if (trim($simplifiedText) === '') {
                    $this->lastError = 'API returned empty simplified text';
                    return null;
                }

                return [
                    'simplifiedText' => $simplifiedText,
                    'styleApplied' => (string)($data['styleApplied'] ?? ''),
                    'modeUsed' => (string)($data['modeUsed'] ?? $mode),
                ];
            }

            $this->lastError = self::extractErrorMessage($data, $statusCode);
            if (Yii::$app !== null) {
                Yii::warning('Joulefish API error: ' . $this->lastError, 'joulefish_simplify');
            }
            return null;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            if (Yii::$app !== null) {
                Yii::warning('Joulefish API exception: ' . $this->lastError, 'joulefish_simplify');
            }
            return null;
        }
    }

    /**
     * Converts Markdown returned by the API into sanitized HTML suitable for MotionSection storage
     * and inline display.
     */
    public static function renderMarkdownToHtml(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        return HTMLTools::correctHtmlErrors(Markdown::process($markdown));
    }

    private static function extractErrorMessage(mixed $data, int $statusCode): string
    {
        if (is_array($data)) {
            if (isset($data['error']) && isset($data['message'])) {
                return (string)$data['error'] . ': ' . (string)$data['message'];
            }
            if (isset($data['error'])) {
                return (string)$data['error'];
            }
            if (isset($data['message'])) {
                return (string)$data['message'];
            }
        }

        return 'API returned status ' . $statusCode;
    }
}
