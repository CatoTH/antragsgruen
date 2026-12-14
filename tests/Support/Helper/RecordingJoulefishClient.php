<?php

declare(strict_types=1);

namespace Tests\Support\Helper;

use app\plugins\joulefish_simplify\JoulefishClient;

/**
 * Records every simplify() call and returns canned responses per mode instead of making real
 * HTTP requests — used by JoulefishSectionSimplifierTest.
 */
class RecordingJoulefishClient extends JoulefishClient
{
    /** @var array<int, array{text: string, mode: string}> */
    public array $calls = [];

    /**
     * @param array<string, string|null> $responsesByMode mode => simplifiedText (or null to simulate API failure)
     */
    public function __construct(private readonly array $responsesByMode)
    {
        parent::__construct('https://example.test/simplify');
    }

    public function simplify(string $text, string $mode = self::MODE_PLAIN): ?array
    {
        $this->calls[] = ['text' => $text, 'mode' => $mode];

        if (!array_key_exists($mode, $this->responsesByMode) || $this->responsesByMode[$mode] === null) {
            return null;
        }

        return [
            'simplifiedText' => $this->responsesByMode[$mode],
            'styleApplied' => $mode === self::MODE_EASY ? 'Leichte Sprache' : 'Einfache Sprache',
            'modeUsed' => $mode,
        ];
    }
}
