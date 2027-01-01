<?php

declare(strict_types=1);

namespace Drupal\Tests\acquia_purge_varnish\Unit\Commands;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient;
use Drupal\acquia_purge_varnish\Commands\AcquiaPurgeVarnishCommands;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Tests\UnitTestCase;
use Drush\Log\DrushLoggerManager;

/**
 * Tests the Acquia Purge Varnish Drush commands.
 *
 * Note: Full command execution tests should be done manually or with
 * functional tests. These unit tests verify internal helper methods only.
 *
 * @group acquia_purge_varnish
 * @coversDefaultClass \Drupal\acquia_purge_varnish\Commands\AcquiaPurgeVarnishCommands
 */
#[CoversClass(AcquiaPurgeVarnishCommands::class)]
#[Group('acquia_purge_varnish')]
class AcquiaPurgeVarnishCommandsTest extends UnitTestCase {

  /**
   * The API client mock.
   *
   * @var \Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient&\PHPUnit\Framework\MockObject\Stub
   */
  protected AcquiaPurgeVarnishApiClient&Stub $apiClient;

  /**
   * The config factory mock.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface&\PHPUnit\Framework\MockObject\Stub
   */
  protected ConfigFactoryInterface&Stub $configFactory;

  /**
   * The commands object under test.
   *
   * @var \Drupal\acquia_purge_varnish\Commands\AcquiaPurgeVarnishCommands
   */
  protected AcquiaPurgeVarnishCommands $commands;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The commands translate with dt(), which Drush loads when it starts.
    if (!function_exists('dt')) {
      require_once dirname((new \ReflectionClass(DrushLoggerManager::class))->getFileName(), 3) . '/includes/output.inc';
    }
    $this->apiClient = $this->createStub(AcquiaPurgeVarnishApiClient::class);
    $this->configFactory = $this->createStub(ConfigFactoryInterface::class);
    $this->commands = new AcquiaPurgeVarnishCommands($this->apiClient, $this->configFactory);
  }

  /**
   * Tests getCredentials returns proper array when configured.
   *
   * @covers ::getCredentials
   */
  public function testGetCredentialsSuccess(): void {
    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['api_key', 'test-key'],
      ['api_secret', 'test-secret'],
      ['application_name', 'testapp'],
    ]);
    $this->configFactory->method('get')->willReturn($config);
    $this->apiClient->method('getAcquiaSiteGroup')->willReturn('testapp');

    $reflection = new \ReflectionClass($this->commands);
    $method = $reflection->getMethod('getCredentials');
    $result = $method->invoke($this->commands);

    $this->assertIsArray($result);
    $this->assertCount(3, $result);
    $this->assertEquals('test-key', $result[0]);
    $this->assertEquals('test-secret', $result[1]);
    $this->assertEquals('testapp', $result[2]);
  }

  /**
   * White space around the stored credentials is ignored.
   */
  public function testGetCredentialsTrimmed(): void {
    $method = new \ReflectionMethod($this->commands, 'getCredentials');
    $this->useConfig(['api_key' => " made-up-key\n", 'api_secret' => "made-up-secret\n"]);
    $this->assertSame(['made-up-key', 'made-up-secret', 'testapp'], $method->invoke($this->commands));
  }

  /**
   * A stored value with only white space is not a credential.
   */
  public function testGetCredentialsBlank(): void {
    $method = new \ReflectionMethod($this->commands, 'getCredentials');
    $this->useConfig(['api_secret' => " \n"]);
    $this->assertNull($method->invoke($this->commands));
  }

  /**
   * Tests getCredentials returns NULL when API key is missing.
   *
   * @covers ::getCredentials
   */
  public function testGetCredentialsMissingApiKey(): void {
    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['api_key', NULL],
      ['api_secret', 'test-secret'],
      ['application_name', 'testapp'],
    ]);
    $this->configFactory->method('get')->willReturn($config);

    $reflection = new \ReflectionClass($this->commands);
    $method = $reflection->getMethod('getCredentials');
    $result = $method->invoke($this->commands);

    $this->assertNull($result);
  }

  /**
   * Tests buildPurgeRequest for current domain.
   *
   * @covers ::buildPurgeRequest
   */
  public function testBuildPurgeRequestCurrentDomain(): void {
    $environments = [
      ['id' => 'env-123', 'name' => 'dev', 'domains' => ['example.com']],
    ];

    $reflection = new \ReflectionClass($this->commands);
    $method = $reflection->getMethod('buildPurgeRequest');
    [$url, $options, $domains] = $method->invoke($this->commands, $environments, 'example.com', 'current');

    $this->assertStringContainsString('env-123', $url);
    $this->assertStringContainsString('example.com', $url);
    $this->assertEquals(['example.com'], $domains);
    $this->assertEmpty($options);
  }

  /**
   * Tests buildPurgeRequest for all domains.
   *
   * @covers ::buildPurgeRequest
   */
  public function testBuildPurgeRequestAllDomains(): void {
    $environments = [
      ['id' => 'env-456', 'name' => 'prod', 'domains' => ['example.com', 'www.example.com']],
    ];

    $reflection = new \ReflectionClass($this->commands);
    $method = $reflection->getMethod('buildPurgeRequest');
    [$url, $options, $domains] = $method->invoke($this->commands, $environments, 'example.com', 'all');

    $this->assertStringContainsString('env-456', $url);
    $this->assertArrayHasKey('json', $options);
    $this->assertArrayHasKey('domains', $options['json']);
    $this->assertEquals(['example.com', 'www.example.com'], $domains);
  }

  /**
   * Tests getAcquiaConfigValue retrieves config properly.
   *
   * @covers ::getAcquiaConfigValue
   */
  public function testGetAcquiaConfigValue(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->expects($this->once())->method('get')->with('domain')->willReturn('all');
    // This test asserts the factory call, so it needs its own mock; setUp()
    // shares a stub with the tests that only read configuration.
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->expects($this->once())->method('get')->willReturn($config);
    $commands = new AcquiaPurgeVarnishCommands($this->apiClient, $configFactory);

    $reflection = new \ReflectionClass($commands);
    $method = $reflection->getMethod('getAcquiaConfigValue');
    $result = $method->invoke($commands, 'domain');

    $this->assertEquals('all', $result);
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
  public function testGetCredentialsDetectsApplicationName(?string $stored): void {
    $this->useConfig(['application_name' => $stored]);
    $this->apiClient->method('getAcquiaSiteGroup')->willReturn('testapp');

    $method = new \ReflectionMethod($this->commands, 'getCredentials');
    $this->assertSame(['test-key', 'test-secret', 'testapp'], $method->invoke($this->commands));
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
   * @param string $listed
   *   The --domains option.
   * @param string[] $purged
   *   The domains that must be purged.
   * @param string|null $reported
   *   The domain that a warning or an error must name.
   * @param int $expectedCode
   *   The exit code. Only a purge of everything that was asked for gives 0.
   *
   * @dataProvider listedDomains
   */
  #[DataProvider('listedDomains')]
  public function testPurgeListedDomains(string $listed, array $purged, ?string $reported, int $expectedCode): void {
    $this->useConfig(['domain' => 'current']);
    [$actual, $problems, $exitCode] = $this->runPurge(['domain' => NULL, 'domains' => $listed]);
    $this->assertSame($purged, $actual, 'Purged domains.');
    $this->assertSame($expectedCode, $exitCode, 'Exit code.');
    if ($reported !== NULL) {
      $this->assertStringContainsString($reported, $problems, 'Reported problems.');
    }
    else {
      $this->assertSame('', $problems);
    }
  }

  /**
   * Provides lists of domains.
   *
   * @return array<string, array{string, string[], string|null, int}>
   *   The option, the purged domains, the reported domain and the exit code.
   */
  public static function listedDomains(): array {
    return [
      'all found' => ['www.example.com', ['www.example.com'], NULL, 0],
      'none found' => ['typo.example.org', [], 'typo.example.org', 1],
      'one not found' => ['www.example.com,typo.example.org', ['www.example.com'], 'typo.example.org', 1],
    ];
  }

  /**
   * The --domain option wins over the saved setting.
   *
   * @param string $saved
   *   The saved domain setting.
   *
   * @dataProvider savedDomainSettings
   */
  #[DataProvider('savedDomainSettings')]
  public function testDomainOptionWins(string $saved): void {
    $this->useConfig(['domain' => $saved, 'custom_domains' => ['www.example.com']]);
    [$purged] = $this->runPurge(['domain' => 'all', 'domains' => NULL]);
    $this->assertSame(['example.com', 'www.example.com', 'shop.example.com'], $purged);
  }

  /**
   * Without an option, the saved custom list is used.
   */
  public function testSavedCustomDomainsWithoutOption(): void {
    $this->useConfig(['domain' => 'custom', 'custom_domains' => ['www.example.com']]);
    $this->assertSame([['www.example.com'], '', 0], $this->runPurge(['domain' => NULL, 'domains' => NULL]));
  }

  /**
   * A purge that cannot start, or that Acquia refuses, exits with 1.
   */
  public function testExitCodeWithoutPurge(): void {
    $logger = $this->createStub(DrushLoggerManager::class);
    $run = function (array $config, array $options, ?string $host, ?array $answers) use ($logger): int {
      $this->apiClient = $this->createStub(AcquiaPurgeVarnishApiClient::class);
      $this->apiClient->method('isAcquiaEnvironment')->willReturn($answers !== NULL);
      $this->apiClient->method('getCurrentHost')->willReturn($host);
      $this->apiClient->method('makeRequest')->willReturnCallback(static function () use (&$answers): ?array {
        return array_shift($answers);
      });
      $this->configFactory = $this->createStub(ConfigFactoryInterface::class);
      $this->useConfig($config);
      $commands = new AcquiaPurgeVarnishCommands($this->apiClient, $this->configFactory);
      $commands->setLogger($logger);
      return $commands->purge($options + ['domain' => NULL, 'domains' => NULL]);
    };
    $applications = ['_embedded' => ['items' => [['name' => 'testapp', 'uuid' => 'app-1']]]];
    $environments = ['_embedded' => ['items' => [['id' => 'env-1', 'domains' => ['example.com']]]]];

    $this->assertSame(1, $run([], [], 'example.com', NULL), 'Not on Acquia.');
    $this->assertSame(1, $run(['api_key' => ''], [], 'example.com', []), 'No credentials.');
    $this->assertSame(1, $run([], [], NULL, []), 'No current domain.');
    $this->assertSame(1, $run([], ['domains' => ' , '], 'example.com', []), 'Empty list of domains.');
    $this->assertSame(1, $run([], [], 'example.com', [NULL]), 'No applications.');
    $this->assertSame(1, $run([], [], 'example.com', [$applications, NULL]), 'No environments.');
    $this->assertSame(1, $run([], [], 'other.example.com', [$applications, $environments]), 'Unknown current domain.');
    $this->assertSame(1, $run([], [], 'example.com', [$applications, $environments, NULL]), 'Refused purge.');
    $this->assertSame(0, $run([], [], 'example.com', [$applications, $environments, ['message' => 'Done.']]), 'Purged.');
  }

  /**
   * Provides saved domain settings.
   *
   * @return array<string, array{string}>
   *   The setting.
   */
  public static function savedDomainSettings(): array {
    return ['current' => ['current'], 'custom' => ['custom']];
  }

  /**
   * Sets the stored configuration, on top of working credentials.
   *
   * @param array<string, mixed> $values
   *   The values to add.
   */
  private function useConfig(array $values): void {
    $values += [
      'api_key' => 'test-key',
      'api_secret' => 'test-secret',
      'application_name' => 'testapp',
    ];
    $config = $this->createStub(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(static fn(string $key) => $values[$key] ?? NULL);
    $this->configFactory->method('get')->willReturn($config);
  }

  /**
   * Runs the purge command against an environment with three domains.
   *
   * @param array<string, string|null> $options
   *   The command options.
   *
   * @return array{string[], string, int|null}
   *   The purged domains, all warnings and errors as one text, and the exit
   *   code.
   */
  private function runPurge(array $options): array {
    $purged = [];
    $this->apiClient->method('isAcquiaEnvironment')->willReturn(TRUE);
    $this->apiClient->method('getCurrentHost')->willReturn('example.com');
    $this->apiClient->method('makeRequest')->willReturnCallback(
      static function (string $method, string $url, array $credentials, array $options = []) use (&$purged): array {
        if ($method === 'POST') {
          preg_match('#/domains/([^/]+)/actions#', $url, $match);
          $purged = array_merge($purged, $options['json']['domains'] ?? [$match[1]]);
          return ['message' => 'Caches are being cleared.'];
        }
        $items = str_ends_with($url, '/environments')
          ? [
            [
              'id' => 'env-1',
              'domains' => ['example.com', 'www.example.com', 'shop.example.com'],
            ],
          ]
          : [['name' => 'testapp', 'uuid' => 'app-1']];
        return ['_embedded' => ['items' => $items]];
      },
    );

    $problems = [];
    $record = static function (string|\Stringable $message) use (&$problems): void {
      $problems[] = (string) $message;
    };
    $logger = $this->createStub(DrushLoggerManager::class);
    $logger->method('error')->willReturnCallback($record);
    $logger->method('warning')->willReturnCallback($record);
    $this->commands->setLogger($logger);
    $exitCode = $this->commands->purge($options);
    return [$purged, implode("\n", $problems), $exitCode];
  }

}
