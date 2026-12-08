<?php declare(strict_types=1);

namespace YukiTAiMetaGenerator\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\AdminFunctionalTestBehaviour;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Calls the Admin API endpoints through the real HTTP kernel
 * (routing, auth, route scope, Context argument resolver).
 *
 * No request reaches OpenAI: every case stops before the HTTP call
 * (validation errors or missing API key).
 */
class MetaGeneratorControllerTest extends TestCase
{
    use AdminFunctionalTestBehaviour;

    private const GENERATE_URL = '/api/_action/yukit/ai-meta-generator/generate';
    private const TEST_CONNECTION_URL = '/api/_action/yukit/ai-meta-generator/test-connection';

    protected function setUp(): void
    {
        static::getContainer()->get(SystemConfigService::class)
            ->delete('YukiTAiMetaGenerator.config.openaiApiKey');
    }

    /**
     * Malformed JSON is already rejected by the core (400), so an empty body
     * is used to reach the controller's own "json_decode() === null" branch.
     */
    public function testGenerateRejectsEmptyBody(): void
    {
        $data = $this->postJson(self::GENERATE_URL, '');

        static::assertFalse($data['success']);
        static::assertSame('Invalid JSON data', $data['error']);
    }

    public function testGenerateRequiresProductIdAndName(): void
    {
        $data = $this->postJson(self::GENERATE_URL, json_encode(['productId' => 'abc'], \JSON_THROW_ON_ERROR));

        static::assertFalse($data['success']);
        static::assertSame('Product ID and name are required', $data['error']);
    }

    /**
     * Uses a languageId different from the context language, so the controller
     * rebuilds the Context (positional constructor) and the service looks up
     * the locale via language.repository before it fails on the missing API key.
     * A changed Context signature would raise a TypeError and a 500 response.
     */
    public function testGenerateWithOtherLanguageReachesApiKeyCheck(): void
    {
        $payload = json_encode([
            'productId' => 'product-id',
            'productName' => 'Test product',
            'description' => 'Test description',
            'languageId' => $this->getDeDeLanguageId(),
        ], \JSON_THROW_ON_ERROR);

        $data = $this->postJson(self::GENERATE_URL, $payload);

        static::assertFalse($data['success']);
        static::assertSame('OpenAI API key is not configured', $data['error']);
    }

    public function testConnectionWithoutApiKeyReturnsFailure(): void
    {
        $data = $this->postJson(self::TEST_CONNECTION_URL, json_encode([], \JSON_THROW_ON_ERROR));

        static::assertSame(['success' => false], $data);
    }

    public function testEndpointsRequireAuthentication(): void
    {
        $browser = $this->createClient(null, false, false);
        $browser->request('POST', self::GENERATE_URL, [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

        static::assertSame(401, $browser->getResponse()->getStatusCode());
    }

    /**
     * @return array<string, mixed>
     */
    private function postJson(string $url, string $body): array
    {
        $browser = $this->getBrowser();
        $browser->request('POST', $url, [], [], ['CONTENT_TYPE' => 'application/json'], $body);

        $response = $browser->getResponse();
        $content = (string) $response->getContent();

        static::assertSame(200, $response->getStatusCode(), mb_substr($content, 0, 1000));

        $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($data);

        return $data;
    }
}
