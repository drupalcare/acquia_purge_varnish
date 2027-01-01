<?php

declare(strict_types=1);

namespace Drupal\Tests\acquia_purge_varnish\Unit\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient;
use Drupal\acquia_purge_varnish\Controller\AcquiaPurgeVarnishController;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Tests\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests the Acquia Purge Varnish Controller.
 *
 * @group acquia_purge_varnish
 * @coversDefaultClass \Drupal\acquia_purge_varnish\Controller\AcquiaPurgeVarnishController
 */
#[CoversClass(AcquiaPurgeVarnishController::class)]
#[Group('acquia_purge_varnish')]
class AcquiaPurgeVarnishControllerTest extends UnitTestCase {

  /**
   * The mocked config factory.
   */
  protected ConfigFactoryInterface&Stub $configFactory;

  /**
   * The mocked logger.
   */
  protected LoggerChannelInterface $logger;

  /**
   * The mocked request stack.
   */
  protected RequestStack&Stub $requestStack;

  /**
   * The mocked API client.
   */
  protected AcquiaPurgeVarnishApiClient&Stub $apiClient;

  /**
   * The mocked messenger.
   */
  protected MessengerInterface&Stub $messenger;

  /**
   * The controller under test.
   */
  protected AcquiaPurgeVarnishController $controller;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Stubs by default. A test that asserts calls on a collaborator swaps in
    // a mock for it and calls buildController() again.
    $this->configFactory = $this->createStub(ConfigFactoryInterface::class);
    $this->logger = $this->createStub(LoggerChannelInterface::class);
    $this->requestStack = $this->createStub(RequestStack::class);
    $this->apiClient = $this->createStub(AcquiaPurgeVarnishApiClient::class);
    $this->messenger = $this->createStub(MessengerInterface::class);

    $this->buildController();
  }

  /**
   * Builds the controller under test from the current collaborators.
   */
  private function buildController(): void {
    $this->controller = new AcquiaPurgeVarnishController(
      $this->configFactory,
      $this->logger,
      $this->requestStack,
      $this->apiClient,
      $this->messenger
    );

    $this->controller->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * Tests purgeVarnish returns a redirect response.
   *
   * @covers ::purgeVarnish
   */
  public function testPurgeVarnishReturnsRedirect(): void {
    // A REAL Request, not a mock with its ->server reassigned. That older
    // shape stopped working — Symfony's Request::$server is no longer a
    // property a test can swap on a mock — so the mocked ServerBag was never
    // consulted, HTTP_REFERER read as NULL, and the controller fell through
    // to its Url::fromRoute() branch, which needs a container this unit test
    // does not have. The visible symptom was ContainerNotInitializedException,
    // three layers away from the actual cause.
    $request = new Request([], [], [], [], [], [
      'HTTP_REFERER' => 'https://example.com/previous-page',
      'HTTP_HOST' => 'example.com',
      'HTTPS' => 'on',
    ]);

    $apiClient = $this->createMock(AcquiaPurgeVarnishApiClient::class);
    $messenger = $this->createMock(MessengerInterface::class);
    $this->apiClient = $apiClient;
    $this->messenger = $messenger;
    $this->buildController();

    $this->requestStack->method('getCurrentRequest')->willReturn($request);
    $apiClient->expects($this->once())->method('isAcquiaEnvironment')->willReturn(FALSE);
    $apiClient->method('getCurrentHost')->willReturn('localhost');
    $messenger->expects($this->once())->method('addError');

    $response = $this->controller->purgeVarnish();
    $this->assertEquals('https://example.com/previous-page', $response->getTargetUrl());
  }

  /**
   * Tests purge fails when not on Acquia.
   *
   * @covers ::purgeVarnish
   * @covers ::purgeAcquiaVarnishCache
   */
  public function testPurgeFailsWhenNotOnAcquia(): void {
    $apiClient = $this->createMock(AcquiaPurgeVarnishApiClient::class);
    $messenger = $this->createMock(MessengerInterface::class);
    $this->apiClient = $apiClient;
    $this->messenger = $messenger;
    $this->buildController();

    $apiClient->expects($this->once())->method('isAcquiaEnvironment')->willReturn(FALSE);
    $apiClient->expects($this->once())->method('getCurrentHost')->willReturn('localhost');
    $messenger->expects($this->once())->method('addError');

    // A REAL Request, not a mock with its ->server reassigned. That older
    // shape stopped working — Symfony's Request::$server is no longer a
    // property a test can swap on a mock — so the mocked ServerBag was never
    // consulted, HTTP_REFERER read as NULL, and the controller fell through
    // to its Url::fromRoute() branch, which needs a container this unit test
    // does not have. The visible symptom was ContainerNotInitializedException,
    // three layers away from the actual cause.
    $request = new Request([], [], [], [], [], [
      'HTTP_REFERER' => 'https://example.com',
      'HTTP_HOST' => 'example.com',
      'HTTPS' => 'on',
    ]);
    $this->requestStack->method('getCurrentRequest')->willReturn($request);

    $response = $this->controller->purgeVarnish();
    $this->assertSame('https://example.com', $response->getTargetUrl());
  }

  /**
   * Tests purge fails when credentials are missing.
   *
   * @covers ::purgeAcquiaVarnishCache
   * @covers ::getConfigValue
   */
  public function testPurgeFailsWhenCredentialsMissing(): void {
    $messenger = $this->createMock(MessengerInterface::class);
    $this->messenger = $messenger;
    $this->buildController();

    $this->apiClient->method('isAcquiaEnvironment')->willReturn(TRUE);
    $this->apiClient->method('getCurrentHost')->willReturn('example.com');

    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturn(NULL);
    $this->configFactory->method('get')->willReturn($config);

    $messenger->expects($this->once())->method('addError');

    // A REAL Request, not a mock with its ->server reassigned. That older
    // shape stopped working — Symfony's Request::$server is no longer a
    // property a test can swap on a mock — so the mocked ServerBag was never
    // consulted, HTTP_REFERER read as NULL, and the controller fell through
    // to its Url::fromRoute() branch, which needs a container this unit test
    // does not have. The visible symptom was ContainerNotInitializedException,
    // three layers away from the actual cause.
    $request = new Request([], [], [], [], [], [
      'HTTP_REFERER' => 'https://example.com',
      'HTTP_HOST' => 'example.com',
      'HTTPS' => 'on',
    ]);
    $this->requestStack->method('getCurrentRequest')->willReturn($request);

    $this->controller->purgeVarnish();
  }

  /**
   * Tests getConfigValue returns config value.
   *
   * @covers ::getConfigValue
   */
  public function testGetConfigValue(): void {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $this->configFactory = $configFactory;
    $this->buildController();

    $config = $this->createMock(ImmutableConfig::class);
    $config->expects($this->once())
      ->method('get')
      ->with('api_key')
      ->willReturn('test-key');

    $configFactory->expects($this->once())
      ->method('get')
      ->with('acquia_purge_varnish.settings')
      ->willReturn($config);

    $reflection = new \ReflectionClass($this->controller);
    $method = $reflection->getMethod('getConfigValue');

    $result = $method->invoke($this->controller, 'api_key');
    $this->assertEquals('test-key', $result);
  }

  /**
   * Tests getUuidAndDomains for current domain purge.
   *
   * @covers ::getUuidAndDomains
   */
  public function testGetUuidAndDomainsCurrentDomain(): void {
    $environments = [
      [
        'id' => 'env-123',
        'name' => 'dev',
        'domains' => ['example.com', 'test.example.com'],
      ],
    ];

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('domain')->willReturn('current');
    $this->configFactory->method('get')->willReturn($config);

    $reflection = new \ReflectionClass($this->controller);
    $method = $reflection->getMethod('getUuidAndDomains');

    [$url, $options] = $method->invoke($this->controller, $environments, 'example.com');

    $this->assertStringContainsString('env-123', $url);
    $this->assertStringContainsString('example.com', $url);
    $this->assertStringContainsString('clear-caches', $url);
    $this->assertEmpty($options);
  }

  /**
   * Tests getUuidAndDomains for all domains purge.
   *
   * @covers ::getUuidAndDomains
   */
  public function testGetUuidAndDomainsAllDomains(): void {
    $environments = [
      [
        'id' => 'env-456',
        'name' => 'prod',
        'domains' => ['example.com', 'www.example.com'],
      ],
    ];

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('domain')->willReturn('all');
    $this->configFactory->method('get')->willReturn($config);

    $reflection = new \ReflectionClass($this->controller);
    $method = $reflection->getMethod('getUuidAndDomains');

    [$url, $options] = $method->invoke($this->controller, $environments, 'example.com');

    $this->assertStringContainsString('env-456', $url);
    $this->assertStringContainsString('clear-caches', $url);
    $this->assertArrayHasKey('json', $options);
    $this->assertArrayHasKey('domains', $options['json']);
    $this->assertEquals(['example.com', 'www.example.com'], $options['json']['domains']);
  }

  /**
   * Tests getUuidAndDomains returns empty when domain not found.
   *
   * @covers ::getUuidAndDomains
   */
  public function testGetUuidAndDomainsDomainNotFound(): void {
    $environments = [
      [
        'id' => 'env-789',
        'name' => 'stage',
        'domains' => ['stage.example.com'],
      ],
    ];

    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturn('current');
    $this->configFactory->method('get')->willReturn($config);

    $reflection = new \ReflectionClass($this->controller);
    $method = $reflection->getMethod('getUuidAndDomains');

    [$url, $options] = $method->invoke($this->controller, $environments, 'notfound.example.com');

    $this->assertEmpty($url);
    $this->assertEmpty($options);
  }

  /**
   * An empty application name means the name of the Acquia site group.
   *
   * The settings form stores an empty string, not NULL, for an empty field.
   *
   * @param string|null $stored
   *   The stored application name.
   *
   * @dataProvider emptyApplicationNames
   */
  #[DataProvider('emptyApplicationNames')]
  public function testPurgeDetectsApplicationName(?string $stored): void {
    [$purged, $errors] = $this->runPurge(['application_name' => $stored, 'domain' => 'current']);
    $this->assertSame([], $errors);
    $this->assertSame(['example.com'], $purged);
  }

  /**
   * Provides the two forms of "no application name".
   *
   * @return array<string, array{string|null}>
   *   The stored value.
   */
  public static function emptyApplicationNames(): array {
    return ['never saved' => [NULL], 'saved empty' => ['']];
  }

  /**
   * Listed domains are purged, and a domain that is not found is reported.
   *
   * @param string[] $listed
   *   The saved custom domains.
   * @param string[] $purged
   *   The domains that must be purged.
   * @param string|null $reported
   *   The domain that a warning or an error must name.
   *
   * @dataProvider listedDomains
   */
  #[DataProvider('listedDomains')]
  public function testPurgeListedDomains(array $listed, array $purged, ?string $reported): void {
    [$actual, $problems] = $this->runPurge([
      'application_name' => 'testapp',
      'domain' => 'custom',
      'custom_domains' => $listed,
    ]);
    $this->assertSame($purged, $actual, 'Purged domains.');
    if ($reported !== NULL) {
      $this->assertStringContainsString($reported, implode("\n", $problems), 'Reported problems.');
    }
    else {
      $this->assertSame([], $problems);
    }
  }

  /**
   * Provides lists of domains.
   *
   * @return array<string, array{string[], string[], string|null}>
   *   The saved domains, the purged domains and the reported domain.
   */
  public static function listedDomains(): array {
    return [
      'all found' => [['www.example.com'], ['www.example.com'], NULL],
      'none found' => [['typo.example.org'], [], 'typo.example.org'],
      'one not found' => [
        ['www.example.com', 'typo.example.org'],
        ['www.example.com'],
        'typo.example.org',
      ],
    ];
  }

  /**
   * A subclass that returns only the URL and the options still works.
   */
  public function testSubclassWithTwoValues(): void {
    $this->controller = new class($this->configFactory, $this->logger, $this->requestStack, $this->apiClient, $this->messenger) extends AcquiaPurgeVarnishController {

      /**
       * {@inheritdoc}
       */
      protected function getUuidAndDomains(array $environments, string $currentDomain): array {
        return ["https://example.com/domains/{$currentDomain}/actions/clear-caches", []];
      }

    };
    $this->controller->setStringTranslation($this->getStringTranslationStub());
    $this->assertSame([['example.com'], []], $this->runPurge(['application_name' => 'testapp', 'domain' => 'current']));
  }

  /**
   * A stored value with only white space is not a credential.
   */
  public function testBlankCredential(): void {
    [$purged, $problems] = $this->runPurge(['api_secret' => " \n", 'application_name' => 'testapp']);
    $this->assertSame([], $purged);
    $this->assertSame(['Configure Acquia API credentials.'], $problems);
  }

  /**
   * Presses the purge button on an environment with two domains.
   *
   * @param array<string, mixed> $values
   *   The stored configuration, on top of a working key and secret.
   *
   * @return array{string[], string[]}
   *   The purged domains, and the warnings and errors shown to the user.
   */
  private function runPurge(array $values): array {
    $values += ['api_key' => 'test-key', 'api_secret' => 'test-secret'];
    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(static fn(string $key) => $values[$key] ?? NULL);
    $this->configFactory->method('get')->willReturn($config);

    $purged = [];
    $this->apiClient->method('isAcquiaEnvironment')->willReturn(TRUE);
    $this->apiClient->method('getCurrentHost')->willReturn('example.com');
    $this->apiClient->method('getAcquiaSiteGroup')->willReturn('testapp');
    $this->apiClient->method('makeRequest')->willReturnCallback(
      static function (string $method, string $url, array $credentials, array $options = []) use (&$purged): array {
        if ($method === 'POST') {
          preg_match('#/domains/([^/]+)/actions#', $url, $match);
          $purged = array_merge($purged, $options['json']['domains'] ?? [$match[1]]);
          return ['message' => 'Caches are being cleared.'];
        }
        $items = str_ends_with($url, '/environments')
          ? [['id' => 'env-1', 'domains' => ['example.com', 'www.example.com']]]
          : [['name' => 'testapp', 'uuid' => 'app-1']];
        return ['_embedded' => ['items' => $items]];
      },
    );

    $problems = [];
    $messenger = $this->messenger;
    $record = static function (string|\Stringable $message) use (&$problems, $messenger): MessengerInterface {
      $problems[] = (string) $message;
      return $messenger;
    };
    $this->messenger->method('addError')->willReturnCallback($record);
    $this->messenger->method('addWarning')->willReturnCallback($record);
    $this->requestStack->method('getCurrentRequest')->willReturn(new Request([], [], [], [], [], [
      'HTTP_REFERER' => 'https://example.com',
      'HTTP_HOST' => 'example.com',
      'HTTPS' => 'on',
    ]));
    $this->controller->purgeVarnish();
    return [$purged, $problems];
  }

}
