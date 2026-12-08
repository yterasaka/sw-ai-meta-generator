<?php declare(strict_types=1);

namespace YukiTAiMetaGenerator\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use YukiTAiMetaGenerator\Service\MetaGeneratorService;
use YukiTAiMetaGenerator\Service\OpenAiService;

/**
 * Runs the services against the real DAL / SystemConfigService of the
 * installed Shopware version, with OpenAI replaced by a Guzzle MockHandler.
 */
class MetaGeneratorServiceTest extends TestCase
{
    use IntegrationTestBehaviour;

    private const API_KEY = 'sk-test-key';

    private MockHandler $mockHandler;

    /**
     * @var list<array{request: Request}>
     */
    private array $history = [];

    protected function setUp(): void
    {
        $this->mockHandler = new MockHandler();
        $this->history = [];

        static::getContainer()->get(SystemConfigService::class)
            ->set('YukiTAiMetaGenerator.config.openaiApiKey', self::API_KEY);
    }

    public function testGenerateMetadataUsesLocaleOfSystemLanguage(): void
    {
        $this->queueChatResponse(['metaTitle' => 'Title', 'metaDescription' => 'Description', 'keywords' => 'a, b']);

        $result = $this->createMetaGeneratorService()->generateMetadataFromData(
            'Product',
            '<p>Description</p>',
            Context::createDefaultContext()
        );

        static::assertSame(['metaTitle' => 'Title', 'metaDescription' => 'Description', 'keywords' => 'a, b'], $result);

        $body = $this->getLastRequestBody();
        static::assertStringContainsString("locale 'en-GB'", $body['messages'][1]['content']);
    }

    public function testGenerateMetadataUsesLocaleOfRequestedLanguage(): void
    {
        $this->queueChatResponse(['metaTitle' => 'Titel', 'metaDescription' => 'Beschreibung']);

        $context = new Context(
            new SystemSource(),
            [],
            Defaults::CURRENCY,
            [$this->getDeDeLanguageId(), Defaults::LANGUAGE_SYSTEM]
        );

        $result = $this->createMetaGeneratorService()->generateMetadataFromData('Produkt', 'Beschreibung', $context);

        static::assertSame('Titel', $result['metaTitle']);
        static::assertSame('', $result['keywords']);
        static::assertStringContainsString("locale 'de-DE'", $this->getLastRequestBody()['messages'][1]['content']);
    }

    public function testGenerateMetadataSendsExpectedRequest(): void
    {
        $this->queueChatResponse(['metaTitle' => 'Title', 'metaDescription' => 'Description']);

        $this->createOpenAiService()->generateMetadata('Product', 'Description', 'en-GB');

        static::assertCount(1, $this->history);
        $request = $this->history[0]['request'];

        static::assertSame('POST', $request->getMethod());
        static::assertSame('https://api.openai.com/v1/chat/completions', (string) $request->getUri());
        static::assertSame('Bearer ' . self::API_KEY, $request->getHeaderLine('Authorization'));
        static::assertArrayHasKey('model', $this->getLastRequestBody());
    }

    public function testGenerateMetadataFailsWithoutApiKey(): void
    {
        static::getContainer()->get(SystemConfigService::class)->delete('YukiTAiMetaGenerator.config.openaiApiKey');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('OpenAI API key is not configured');

        $this->createOpenAiService()->generateMetadata('Product', 'Description', 'en-GB');
    }

    public function testGenerateMetadataPassesRateLimitMessage(): void
    {
        $this->mockHandler->append(new Response(429, [], json_encode(['error' => ['message' => 'Rate limit reached']], \JSON_THROW_ON_ERROR)));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Rate limit reached');

        $this->createOpenAiService()->generateMetadata('Product', 'Description', 'en-GB');
    }

    public function testConnectionSucceedsOn200(): void
    {
        $this->mockHandler->append(new Response(200, [], '{"data":[]}'));

        static::assertSame(['success' => true, 'statusCode' => 200], $this->createOpenAiService()->testConnection(self::API_KEY));
    }

    public function testConnectionReportsHttpErrorStatus(): void
    {
        $this->mockHandler->append(new Response(401, [], '{"error":{"message":"Invalid key"}}'));

        static::assertSame(['success' => false, 'statusCode' => 401], $this->createOpenAiService()->testConnection('invalid'));
    }

    private function createOpenAiService(): OpenAiService
    {
        $stack = HandlerStack::create($this->mockHandler);
        $stack->push(Middleware::history($this->history));

        return new OpenAiService(
            new Client(['handler' => $stack]),
            static::getContainer()->get(SystemConfigService::class),
            new NullLogger()
        );
    }

    private function createMetaGeneratorService(): MetaGeneratorService
    {
        return new MetaGeneratorService(
            $this->createOpenAiService(),
            static::getContainer()->get('language.repository')
        );
    }

    /**
     * @param array<string, string> $content
     */
    private function queueChatResponse(array $content): void
    {
        $this->mockHandler->append(new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'choices' => [
                ['message' => ['role' => 'assistant', 'content' => json_encode($content, \JSON_THROW_ON_ERROR)]],
            ],
        ], \JSON_THROW_ON_ERROR)));
    }

    /**
     * @return array<string, mixed>
     */
    private function getLastRequestBody(): array
    {
        $last = $this->history[array_key_last($this->history)]['request'];

        return json_decode((string) $last->getBody(), true, 512, \JSON_THROW_ON_ERROR);
    }
}
