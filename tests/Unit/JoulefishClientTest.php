<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\plugins\joulefish_simplify\JoulefishClient;
use GuzzleHttp\{Client, Exception\ConnectException, HandlerStack};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\{Request, Response};
use Tests\Support\Helper\TestBase;

/**
 * Covers plugins/joulefish_simplify/JoulefishClient.php against a mocked Guzzle HTTP layer.
 */
class JoulefishClientTest extends TestBase
{
    private function clientWithResponses(Response|\Throwable ...$responses): JoulefishClient
    {
        $mockHandler = new MockHandler(array_values($responses));
        $guzzle = new Client(['handler' => HandlerStack::create($mockHandler)]);

        return new JoulefishClient('https://example.test/simplify', 'test-key', $guzzle);
    }

    public function testReturnsSimplifiedResultOnSuccessfulResponse(): void
    {
        $body = (string)json_encode([
            'simplifiedText' => 'Kurzer Text.',
            'styleApplied' => 'Einfache Sprache',
            'modeUsed' => 'plain',
        ], JSON_THROW_ON_ERROR);

        $client = $this->clientWithResponses(new Response(200, [], $body));
        $result = $client->simplify('Langer komplizierter Text.', JoulefishClient::MODE_PLAIN);

        $this->assertSame([
            'simplifiedText' => 'Kurzer Text.',
            'styleApplied' => 'Einfache Sprache',
            'modeUsed' => 'plain',
        ], $result);
        $this->assertNull($client->getLastError());
    }

    public function testReturnsNullOnEmptyTextOrEmptyEndpoint(): void
    {
        $client = $this->clientWithResponses();
        $this->assertNull($client->simplify('   ', JoulefishClient::MODE_PLAIN));

        $emptyEndpointClient = new JoulefishClient('');
        $this->assertNull($emptyEndpointClient->simplify('Valid text', JoulefishClient::MODE_PLAIN));
    }

    public function testReturnsNullAndRecordsErrorOnHttpFailure(): void
    {
        $body = (string)json_encode([
            'error' => 'Too Many Requests',
            'message' => 'Rate limit exceeded.',
        ], JSON_THROW_ON_ERROR);

        $client = $this->clientWithResponses(new Response(429, [], $body));
        $result = $client->simplify('Valid text', JoulefishClient::MODE_EASY);

        $this->assertNull($result);
        $this->assertSame('Too Many Requests: Rate limit exceeded.', $client->getLastError());
    }

    public function testReturnsNullOnNetworkException(): void
    {
        $exception = new ConnectException('Connection refused', new Request('POST', 'https://example.test/simplify'));
        $client = $this->clientWithResponses($exception);

        $result = $client->simplify('Valid text', JoulefishClient::MODE_PLAIN);

        $this->assertNull($result);
        $this->assertSame('Connection refused', $client->getLastError());
    }

    public function testReturnsNullOnEmptySimplifiedTextInPayload(): void
    {
        $body = (string)json_encode(['simplifiedText' => '   '], JSON_THROW_ON_ERROR);
        $client = $this->clientWithResponses(new Response(200, [], $body));

        $this->assertNull($client->simplify('Valid text', JoulefishClient::MODE_PLAIN));
        $this->assertSame('API returned empty simplified text', $client->getLastError());
    }

    public function testRenderMarkdownToHtmlConvertsAndSanitizesMarkdown(): void
    {
        $html = JoulefishClient::renderMarkdownToHtml("### Überschrift\n\nDas ist **wichtig**:\n\n- Punkt 1\n- Punkt 2");

        $this->assertStringContainsString('<h3>Überschrift</h3>', $html);
        $this->assertStringContainsString('<strong>wichtig</strong>', $html);
        $this->assertStringContainsString('<li>Punkt 1</li>', $html);
        $this->assertStringContainsString('<li>Punkt 2</li>', $html);
    }
}
