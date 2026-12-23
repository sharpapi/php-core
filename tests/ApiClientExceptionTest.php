<?php

declare(strict_types=1);

namespace SharpAPI\Core\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SharpAPI\Core\Exceptions\ApiClientException;

class ApiClientExceptionTest extends TestCase
{
    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
    private array $history = [];

    private function createClient(array $responses): TestableSharpApiClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new TestableSharpApiClient('test-api-key', new Client(['handler' => $stack]));
    }

    public function testPaymentRequiredCarriesTheQuotaNumbers(): void
    {
        $client = $this->createClient([new Response(402, [], json_encode([
            'code' => 'GEN-PAYMENT-REQUIRED',
            'message' => 'Translating this file needs about 5000 words, but only 1200 words are left.',
            'reason' => 'insufficient_quota',
            'estimated_words' => 5000,
            'remaining_words' => 1200,
        ]))]);

        try {
            $client->testMakeRequest('POST', '/content/translate', ['content' => 'x']);
            $this->fail('Expected an ApiClientException.');
        } catch (ApiClientException $e) {
            $this->assertInstanceOf(ClientException::class, $e);
            $this->assertSame(402, $e->getStatusCode());
            $this->assertSame(402, $e->getCode());
            $this->assertSame('Translating this file needs about 5000 words, but only 1200 words are left.', $e->getMessage());
            $this->assertSame('insufficient_quota', $e->getReason());
            $this->assertSame(5000, $e->getEstimatedWords());
            $this->assertSame(1200, $e->getRemainingWords());
        }
    }

    public function testUnprocessableCarriesTheApiMessageAndErrors(): void
    {
        $client = $this->createClient([new Response(422, [], json_encode([
            'message' => 'The file field must be a file of type: docx, xlsx, json.',
            'errors' => ['file' => ['The file field must be a file of type: docx, xlsx, json.']],
        ]))]);

        try {
            $client->testMakeRequest('POST', '/content/translate_document', ['language' => 'German']);
            $this->fail('Expected an ApiClientException.');
        } catch (ApiClientException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame('The file field must be a file of type: docx, xlsx, json.', $e->getMessage());
            $this->assertSame(['file' => ['The file field must be a file of type: docx, xlsx, json.']], $e->getErrors());
            $this->assertNull($e->getEstimatedWords());
        }
    }

    public function testExistingClientExceptionCatchBlocksStillCatchIt(): void
    {
        $client = $this->createClient([new Response(401, [], 'Unauthorized')]);

        $this->expectException(ClientException::class);

        $client->testMakeRequest('GET', '/quota');
    }

    public function testNonJsonBodyKeepsGuzzlesMessage(): void
    {
        $client = $this->createClient([new Response(404, [], '<html>Not found</html>')]);

        try {
            $client->testMakeRequest('POST', '/invoice/parse');
            $this->fail('Expected an ApiClientException.');
        } catch (ApiClientException $e) {
            $this->assertStringContainsString('404', $e->getMessage());
            $this->assertSame([], $e->getResponseData());
        }
    }

    public function testFetchResultsRaisesApiClientExceptionOnA4xxStatusRead(): void
    {
        $client = $this->createClient([new Response(404, [], json_encode(['message' => 'Job not found.']))]);

        $this->expectException(ApiClientException::class);
        $this->expectExceptionMessage('Job not found.');

        $client->fetchResults('https://sharpapi.com/api/v1/job/status/missing');
    }

    public function testMultipartScalarsAreSentAsStrings(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sharpapi');
        file_put_contents($file, 'hello');
        $client = $this->createClient([new Response(202, [], json_encode(['status_url' => 'x']))]);

        $client->testMakeRequest('POST', '/hr/parse_resume', [
            'max_quantity' => 5,
            'flag' => true,
            'empty' => null,
            'list' => ['a', 'b'],
        ], $file);
        unlink($file);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertMatchesRegularExpression('/name="max_quantity".*?\r\n\r\n5\r\n/s', $body);
        $this->assertMatchesRegularExpression('/name="flag".*?\r\n\r\n1\r\n/s', $body);
        $this->assertMatchesRegularExpression('/name="empty".*?\r\n\r\n\r\n/s', $body);
        $this->assertStringContainsString('["a","b"]', $body);
    }
}
