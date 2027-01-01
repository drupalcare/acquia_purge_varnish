<?php

declare(strict_types=1);

namespace Drupal\Tests\acquia_purge_varnish\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\GenericProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\RequestInterface;

/**
 * Tests the Acquia Purge Varnish API Client service.
 *
 * @group acquia_purge_varnish
 * @coversDefaultClass \Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient
 */
#[CoversClass(AcquiaPurgeVarnishApiClient::class)]
#[Group('acquia_purge_varnish')]
class AcquiaPurgeVarnishApiClientTest extends UnitTestCase {

  /**
   * The HTTP client mock.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected ClientInterface $httpClient;

  /**
   * The logger channel mock.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * The config factory mock.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The request stack mock.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack&\PHPUnit\Framework\MockObject\MockObject
   */
  protected RequestStack&MockObject $requestStack;

  /**
   * The API client under test.
   *
   * @var \Drupal\acquia_purge_varnish\AcquiaPurgeVarnishApiClient
   */
  protected AcquiaPurgeVarnishApiClient $apiClient;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->httpClient = $this->createStub(ClientInterface::class);
    $this->logger = $this->createStub(LoggerChannelInterface::class);
    $this->configFactory = $this->createStub(ConfigFactoryInterface::class);
    $this->requestStack = $this->createMock(RequestStack::class);

    $this->apiClient = new AcquiaPurgeVarnishApiClient(
      $this->httpClient,
      $this->logger,
      $this->configFactory,
      $this->requestStack
    );
  }

  /**
   * Tests getting the Acquia environment.
   *
   * @covers ::getAcquiaEnvironment
   */
  public function testGetAcquiaEnvironment(): void {
    // A REAL Request, not a mock with its ->server swapped out. That older
    // shape stopped working: Symfony's Request::$server is not a property a
    // test can reassign on a mock any more, so the mocked ServerBag was
    // never consulted and every one of these assertions read NULL. A real
    // Request constructed with server parameters exercises the same code
    // path and cannot drift out of step with Symfony again.
    $request = new SymfonyRequest([], [], [], [], [], ['AH_SITE_ENVIRONMENT' => 'prod']);

    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn($request);

    $environment = $this->apiClient->getAcquiaEnvironment();
    $this->assertEquals('prod', $environment);
  }

  /**
   * Tests getting the Acquia environment when no request exists.
   *
   * @covers ::getAcquiaEnvironment
   */
  public function testGetAcquiaEnvironmentNoRequest(): void {
    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn(NULL);

    $environment = $this->apiClient->getAcquiaEnvironment();
    $this->assertNull($environment);
  }

  /**
   * Tests getting the Acquia site group.
   *
   * @covers ::getAcquiaSiteGroup
   */
  public function testGetAcquiaSiteGroup(): void {
    // A REAL Request, not a mock with its ->server swapped out. That older
    // shape stopped working: Symfony's Request::$server is not a property a
    // test can reassign on a mock any more, so the mocked ServerBag was
    // never consulted and every one of these assertions read NULL. A real
    // Request constructed with server parameters exercises the same code
    // path and cannot drift out of step with Symfony again.
    $request = new SymfonyRequest([], [], [], [], [], ['AH_SITE_GROUP' => 'mysite']);

    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn($request);

    $siteGroup = $this->apiClient->getAcquiaSiteGroup();
    $this->assertEquals('mysite', $siteGroup);
  }

  /**
   * Tests getting the Acquia site group when no request exists.
   *
   * @covers ::getAcquiaSiteGroup
   */
  public function testGetAcquiaSiteGroupNoRequest(): void {
    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn(NULL);

    $siteGroup = $this->apiClient->getAcquiaSiteGroup();
    $this->assertNull($siteGroup);
  }

  /**
   * Tests getting the current host.
   *
   * @covers ::getCurrentHost
   */
  public function testGetCurrentHost(): void {
    // A REAL Request, not a mock with its ->server swapped out. That older
    // shape stopped working: Symfony's Request::$server is not a property a
    // test can reassign on a mock any more, so the mocked ServerBag was
    // never consulted and every one of these assertions read NULL. A real
    // Request constructed with server parameters exercises the same code
    // path and cannot drift out of step with Symfony again.
    $request = new SymfonyRequest([], [], [], [], [], ['HTTP_HOST' => 'example.com']);

    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn($request);

    $host = $this->apiClient->getCurrentHost();
    $this->assertEquals('example.com', $host);
  }

  /**
   * Tests getting the current host when no request exists.
   *
   * @covers ::getCurrentHost
   */
  public function testGetCurrentHostNoRequest(): void {
    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn(NULL);

    $host = $this->apiClient->getCurrentHost();
    $this->assertNull($host);
  }

  /**
   * Tests checking if in Acquia environment.
   *
   * @covers ::isAcquiaEnvironment
   */
  public function testIsAcquiaEnvironment(): void {
    // A REAL Request, not a mock with its ->server swapped out. That older
    // shape stopped working: Symfony's Request::$server is not a property a
    // test can reassign on a mock any more, so the mocked ServerBag was
    // never consulted and every one of these assertions read NULL. A real
    // Request constructed with server parameters exercises the same code
    // path and cannot drift out of step with Symfony again.
    $request = new SymfonyRequest([], [], [], [], [], ['AH_SITE_ENVIRONMENT' => 'prod']);

    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn($request);

    $this->assertTrue($this->apiClient->isAcquiaEnvironment());
  }

  /**
   * Tests checking if NOT in Acquia environment.
   *
   * @covers ::isAcquiaEnvironment
   */
  public function testIsNotAcquiaEnvironment(): void {
    // A REAL Request, not a mock with its ->server swapped out. That older
    // shape stopped working: Symfony's Request::$server is not a property a
    // test can reassign on a mock any more, so the mocked ServerBag was
    // never consulted and every one of these assertions read NULL. A real
    // Request constructed with server parameters exercises the same code
    // path and cannot drift out of step with Symfony again.
    $request = new SymfonyRequest([], [], [], [], [], ['AH_SITE_ENVIRONMENT' => NULL]);

    $this->requestStack->expects($this->once())
      ->method('getCurrentRequest')
      ->willReturn($request);

    $this->assertFalse($this->apiClient->isAcquiaEnvironment());
  }

  /**
   * A failed request returns NULL and gives one short log entry.
   *
   * @param \GuzzleHttp\Psr7\Response $tokenAnswer
   *   The answer to the token request.
   * @param \Closure|null $apiAnswer
   *   Gets the API request. NULL when no API request may be sent.
   * @param string $named
   *   The text that the log entry must contain.
   *
   * @dataProvider failedRequests
   */
  #[DataProvider('failedRequests')]
  public function testFailedRequestGivesShortLogEntry(Response $tokenAnswer, ?\Closure $apiAnswer, string $named): void {
    $this->assertNull($this->request([$tokenAnswer], $apiAnswer, $entries));
    $this->assertCount(1, $entries);
    $this->assertStringContainsString($named, $entries[0]);
    $this->assertStringNotContainsString('made-up', $entries[0]);
  }

  /**
   * Sends one API request with made-up answers.
   *
   * @param array<int, \GuzzleHttp\Psr7\Response|\Closure> $tokenAnswers
   *   The answers to the token request, or closures that return them.
   * @param \Closure|null $apiAnswer
   *   Gets the API request. NULL when no API request may be sent.
   * @param string[]|null $entries
   *   Gets the log entries.
   * @param array<int, string>|null $credentials
   *   The key and the secret, or NULL for made-up ones.
   * @param \Throwable|null $providerError
   *   The error of the OAuth library.
   * @param bool $logAvailable
   *   Whether the log backend works.
   *
   * @param-out list<string> $entries
   *
   * @return array<int|string, mixed>|null
   *   The answer of the client.
   */
  private function request(array $tokenAnswers, ?\Closure $apiAnswer, ?array &$entries, ?array $credentials = NULL, ?\Throwable $providerError = NULL, bool $logAvailable = TRUE): ?array {
    $credentials ??= ['made-up-key', 'made-up-secret'];
    $entries = [];
    $this->logger = $this->createStub(LoggerChannelInterface::class);
    $this->logger->method('error')->willReturnCallback(static function (string|\Stringable $message, array $context = []) use (&$entries, $logAvailable): void {
      $entries[] = strtr((string) $message, $context);
      if (!$logAvailable) {
        throw new \RuntimeException('No log');
      }
    });
    $this->httpClient = $this->createMock(ClientInterface::class);
    $send = $this->httpClient->expects($apiAnswer === NULL ? $this->never() : $this->once())->method('send');
    if ($apiAnswer !== NULL) {
      $send->willReturnCallback($apiAnswer);
    }
    $this->requestStack->expects($this->never())->method('getCurrentRequest');
    $handler = new MockHandler($tokenAnswers);
    $tokenClient = new Client(['handler' => HandlerStack::create($handler)]);
    $client = new class($this->httpClient, $this->logger, $this->configFactory, $this->requestStack, $tokenClient, $providerError) extends AcquiaPurgeVarnishApiClient {

      public function __construct(
        ClientInterface $httpClient,
        LoggerChannelInterface $logger,
        ConfigFactoryInterface $configFactory,
        RequestStack $requestStack,
        private readonly ClientInterface $tokenClient,
        private readonly ?\Throwable $providerError,
      ) {
        parent::__construct($httpClient, $logger, $configFactory, $requestStack);
      }

      /**
       * {@inheritdoc}
       */
      protected function createProvider(string $apiKey, string $apiSecret): GenericProvider {
        if ($this->providerError !== NULL) {
          throw $this->providerError;
        }
        $provider = parent::createProvider($apiKey, $apiSecret);
        $provider->setHttpClient($this->tokenClient);
        return $provider;
      }

    };

    $answer = $client->makeRequest('GET', 'https://example.com/api', $credentials);
    $this->assertCount(0, $handler, 'Every token answer was used.');
    return $answer;
  }

  /**
   * A missing OAuth library gives a log entry and no answer.
   */
  public function testMissingLibrary(): void {
    $this->assertNull($this->request([], NULL, $entries, providerError: new \Error('Class not found')));
    $this->assertSame(['Acquia API request failed: Error'], $entries);
  }

  /**
   * Only complete credentials are sent.
   *
   * @param string $key
   *   The key.
   * @param string $secret
   *   The secret.
   * @param string $named
   *   The text that the log entry must contain.
   *
   * @dataProvider unusableCredentials
   */
  #[DataProvider('unusableCredentials')]
  public function testUnusableCredentialsStopTheRequest(string $key, string $secret, string $named): void {
    $this->assertNull($this->request([], NULL, $entries, [$key, $secret]));
    $this->assertCount(1, $entries);
    $this->assertStringContainsString($named, $entries[0]);
    $this->assertStringNotContainsString('made', $entries[0]);
  }

  /**
   * Provides credentials that cannot be used.
   *
   * @return array<string, array{string, string, string}>
   *   The key, the secret and the text to log.
   */
  public static function unusableCredentials(): array {
    return [
      'key, space' => ['made up', 'made-up', 'white space'],
      'secret, tab' => ['made-up', "made\tup", 'white space'],
      'secret, control character' => ['made-up', "made\x01up", 'white space'],
      'empty secret' => ['made-up', " \n", 'is missing'],
    ];
  }

  /**
   * White space around the credentials is ignored, and the data is returned.
   */
  public function testCredentialsAreTrimmed(): void {
    $sent = '';
    $token = static function (RequestInterface $request) use (&$sent): Response {
      $sent = (string) $request->getBody();
      return new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"made-up-token"}');
    };
    $done = static fn() => new Response(200, [], '{"message":"Done."}');
    $answer = $this->request([$token], $done, $entries, [" made-up-key\n", "made-up-secret\r\n"]);
    $this->assertSame(['message' => 'Done.'], $answer);
    $this->assertSame([], $entries);
    parse_str($sent, $fields);
    $this->assertSame(['made-up-key', 'made-up-secret'], [$fields['client_id'], $fields['client_secret']]);
  }

  /**
   * The HTTP client's debug setting is off for the request.
   */
  public function testRequestTurnsDebugOff(): void {
    $debug = NULL;
    $token = new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"made-up-token"}');
    $done = static function (RequestInterface $request, array $options) use (&$debug): Response {
      $debug = $options['debug'] ?? NULL;
      return new Response(200, [], '{"message":"Done."}');
    };
    $this->assertSame(['message' => 'Done.'], $this->request([$token], $done, $entries));
    $this->assertFalse($debug);
  }

  /**
   * The provider is created after its arguments were emptied.
   *
   * PHPUnit 9 (Drupal 10) reads the annotation, newer versions the attribute.
   *
   * @runInSeparateProcess
   */
  #[RunInSeparateProcess]
  public function testProviderArgumentsAreEmptied(): void {
    $this->requestStack->expects($this->never())->method('getCurrentRequest');
    $arguments = [];
    // The library is loaded while the method runs, so this sees its arguments.
    $loader = static function () use (&$arguments): void {
      foreach (debug_backtrace() as $frame) {
        if ($frame['function'] === 'createProvider') {
          $arguments[] = array_map(
            static fn(mixed $value): mixed => $value instanceof \SensitiveParameterValue ? $value->getValue() : $value,
            $frame['args'] ?? [],
          );
        }
      }
    };
    spl_autoload_register($loader, TRUE, TRUE);
    try {
      (new \ReflectionMethod($this->apiClient, 'createProvider'))->invoke($this->apiClient, 'made-up-key', 'made-up-secret');
    }
    finally {
      spl_autoload_unregister($loader);
    }
    $this->assertSame([['', '']], array_values(array_unique($arguments, SORT_REGULAR)));
  }

  /**
   * The log has the status and the error of the answer, and no other field.
   */
  public function testAnswerGivesStatusAndMessage(): void {
    $secret = 'made/up+secret';
    $token = new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"made-up-token"}');
    $texts = ['made\\/up+secret', 'made/up\\u002bsecret', 'made%2Fup%2Bsecret', 'made\\\\\\/up+secret'];
    foreach ($texts as $text) {
      $body = '{"error":"forbidden","message":"Not allowed: ' . $text . '","note":"other"}';
      $forbidden = static fn() => new Response(403, [], $body);
      $this->assertNull($this->request([$token], $forbidden, $entries, ['made-up-key', $secret]));
      $this->assertCount(1, $entries);
      $this->assertMatchesRegularExpression('/^Acquia API request failed: status 403: forbidden: .*\[removed\]$/', $entries[0]);
      $this->assertStringNotContainsString('made', $entries[0]);

      $refused = new Response(400, ['Content-Type' => 'application/json'], '{"error":"invalid_client","message":"' . $text . '"}');
      $this->assertNull($this->request([$refused], NULL, $entries, ['made-up-key', $secret]));
      $this->assertSame(['Acquia API authentication failed: invalid_client: [removed]'], $entries);
    }
  }

  /**
   * The answer to the caller does not depend on the log backend.
   */
  public function testAnswerWithoutLogBackend(): void {
    $answers = [new Response(400, [], '{"error":"invalid_client"}')];
    $this->assertNull($this->request($answers, NULL, $entries, logAvailable: FALSE));
    $this->assertCount(1, $entries);
  }

  /**
   * The credential parameters are marked as sensitive.
   */
  public function testCredentialParametersAreMarked(): void {
    $this->requestStack->expects($this->never())->method('getCurrentRequest');
    foreach (['createProvider' => 2, 'providerOptions' => 2, 'trimCredential' => 1] as $method => $count) {
      $parameters = (new \ReflectionMethod(AcquiaPurgeVarnishApiClient::class, $method))->getParameters();
      $this->assertCount($count, $parameters);
      foreach ($parameters as $parameter) {
        $this->assertCount(1, $parameter->getAttributes('SensitiveParameter'), $method . ' ' . $parameter->getName());
      }
    }
  }

  /**
   * Provides failed requests.
   *
   * @return array<string, array{\GuzzleHttp\Psr7\Response, \Closure|null, string}>
   *   The token answer, the API answer and the text to log.
   */
  public static function failedRequests(): array {
    $json = ['Content-Type' => 'application/json'];
    $token = new Response(200, $json, '{"access_token":"made-up-token","expires_in":300}');
    return [
      'refused key' => [
        new Response(400, $json, '{"error":"invalid_client: made-up-key made-up-secret"}'),
        NULL,
        'invalid_client',
      ],
      'token request answered with HTML' => [
        new Response(200, ['Content-Type' => 'text/html'], '<p>Maintenance</p>'),
        NULL,
        'UnexpectedValueException',
      ],
      'token that cannot be sent' => [
        new Response(200, $json, '{"access_token":"made-up-token\n","expires_in":300}'),
        NULL,
        'InvalidArgumentException',
      ],
      'API error' => [
        $token,
        static fn(RequestInterface $request) => throw RequestException::create($request, new Response(403, [], (string) json_encode(['message' => 'Not allowed: ' . $request->getHeaderLine('Authorization')]))),
        'ClientException, status 403: Not allowed',
      ],
      'API error with another HTTP client setting' => [
        $token,
        static fn() => new Response(403, [], '{"message":"Not allowed"}'),
        'status 403: Not allowed',
      ],
      'API answered with a redirect' => [
        $token,
        static fn() => new Response(302, [], '{"message":"Moved"}'),
        'status 302: Moved',
      ],
      'API answered with HTML' => [
        $token,
        static fn() => new Response(200, [], '<p>made-up</p>'),
        'status 200, the answer is empty or not JSON',
      ],
      'no connection' => [
        $token,
        static fn(RequestInterface $request) => throw new ConnectException('cURL error 6: ' . $request->getHeaderLine('Authorization'), $request),
        'ConnectException, cURL error 6',
      ],
      'error in another module' => [
        $token,
        static fn(RequestInterface $request) => throw new \RuntimeException($request->getHeaderLine('Authorization')),
        'RuntimeException',
      ],
    ];
  }

}
