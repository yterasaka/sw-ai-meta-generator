<?php declare(strict_types=1);

namespace YukiTAiMetaGenerator\Tests\Integration;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Symfony\Component\Routing\RouterInterface;
use YukiTAiMetaGenerator\Controller\Api\MetaGeneratorController;
use YukiTAiMetaGenerator\Service\MetaGeneratorService;
use YukiTAiMetaGenerator\Service\OpenAiService;
use YukiTAiMetaGenerator\YukiTAiMetaGenerator;

/**
 * Detects compile-time breakage: removed/renamed core service ids,
 * constructor signature changes and route registration problems.
 */
class ServiceWiringTest extends TestCase
{
    use IntegrationTestBehaviour;

    public function testPluginIsActive(): void
    {
        /** @var array<string, mixed> $activePlugins */
        $activePlugins = static::getContainer()->getParameter('kernel.active_plugins');

        static::assertArrayHasKey(YukiTAiMetaGenerator::class, $activePlugins);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pluginServiceProvider(): iterable
    {
        yield 'OpenAiService' => [OpenAiService::class];
        yield 'MetaGeneratorService' => [MetaGeneratorService::class];
        yield 'MetaGeneratorController' => [MetaGeneratorController::class];
    }

    #[DataProvider('pluginServiceProvider')]
    public function testPluginServiceCanBeInstantiated(string $serviceId): void
    {
        static::assertInstanceOf($serviceId, static::getContainer()->get($serviceId));
    }

    /**
     * Core services referenced by id in src/Resources/config/services.xml.
     *
     * @return iterable<string, array{string, class-string|null}>
     */
    public static function coreServiceProvider(): iterable
    {
        yield 'shopware.app_system.guzzle' => ['shopware.app_system.guzzle', Client::class];
        yield 'SystemConfigService' => ['Shopware\Core\System\SystemConfig\SystemConfigService', null];
        yield 'language.repository' => ['language.repository', 'Shopware\Core\Framework\DataAbstractionLayer\EntityRepository'];
        yield 'logger' => ['logger', 'Psr\Log\LoggerInterface'];
    }

    /**
     * @param class-string|null $expectedClass
     */
    #[DataProvider('coreServiceProvider')]
    public function testCoreServiceUsedByPluginExists(string $serviceId, ?string $expectedClass): void
    {
        $container = static::getContainer();

        static::assertTrue($container->has($serviceId), sprintf('Core service "%s" no longer exists', $serviceId));

        if ($expectedClass !== null) {
            static::assertInstanceOf($expectedClass, $container->get($serviceId));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routeProvider(): iterable
    {
        yield 'generate' => ['api.action.yukit.ai_meta_generator.generate', '/api/_action/yukit/ai-meta-generator/generate'];
        yield 'test-connection' => ['api.action.yukit.ai_meta_generator.test_connection', '/api/_action/yukit/ai-meta-generator/test-connection'];
    }

    #[DataProvider('routeProvider')]
    public function testRouteIsRegistered(string $routeName, string $path): void
    {
        /** @var RouterInterface $router */
        $router = static::getContainer()->get('router');
        $route = $router->getRouteCollection()->get($routeName);

        static::assertNotNull($route, sprintf('Route "%s" is not registered', $routeName));
        static::assertSame($path, $route->getPath());
        static::assertSame(['POST'], $route->getMethods());
    }
}
