<?php

declare(strict_types=1);

namespace Drupal\acquia_purge_varnish;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\GenericProvider;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Service for handling Acquia Cloud Platform API authentication and requests.
 */
class AcquiaPurgeVarnishApiClient {

  /**
   * Constructs an AcquiaPurgeVarnishApiClient object.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    protected ClientInterface $httpClient,
    protected LoggerChannelInterface $logger,
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Makes an authenticated API request to Acquia Cloud Platform.
   *
   * @param string $method
   *   The HTTP method (GET, POST, etc.).
   * @param string $url
   *   The API endpoint URL.
   * @param array<int, string> $credentials
   *   Array containing [api_key, api_secret].
   * @param array<string, mixed> $options
   *   Additional request options (e.g., json body).
   *
   * @return array<int|string, mixed>|null
   *   The decoded JSON response, or NULL on failure.
   */
  public function makeRequest(string $method, string $url, array $credentials, array $options = []): ?array {
    $apiKey = self::trimCredential($credentials[0] ?? NULL);
    $apiSecret = self::trimCredential($credentials[1] ?? NULL);
    if ($apiKey === '' || $apiSecret === '') {
      $this->logError('Acquia API request not sent: the API key or the API secret is missing.');
      return NULL;
    }
    if (preg_match('/[\s\p{C}\p{Z}]/u', $apiKey . $apiSecret) !== 0) {
      $this->logError('Acquia API request not sent: the API key or the API secret has white space or a control character inside. Enter it again.');
      return NULL;
    }

    $accessToken = NULL;

    try {
      $provider = $this->createProvider($apiKey, $apiSecret);

      // Get an access token using the client credentials grant.
      $accessToken = $provider->getAccessToken('client_credentials');

      // Generate an authenticated request.
      $request = $provider->getAuthenticatedRequest($method, $url, $accessToken);

      // Send the request. The debug output of the client has its headers.
      $response = $this->httpClient->send($request, ['debug' => FALSE] + $options);
      $values = array_filter([$apiKey, $apiSecret, $accessToken->getToken()]);
      $data = $this->responseData($response, $values);

      // A site can set its HTTP client to return errors and redirects.
      $status = $response->getStatusCode();
      if ($data !== NULL && $status >= 200 && $status < 300) {
        return $data;
      }
      $this->logError('Acquia API request failed: @reason', [
        '@reason' => $this->describeResponse($response, $values),
      ]);
    }
    catch (IdentityProviderException $e) {
      $body = $e->getResponseBody();
      $this->logError('Acquia API authentication failed: @message', [
        '@message' => $this->errorText(is_array($body) ? $this->withoutValues($body, [$apiKey, $apiSecret]) : []) ?: 'unknown error',
      ]);
    }
    catch (\Throwable $e) {
      $this->logError('Acquia API request failed: @reason', [
        '@reason' => $this->describeFailure($e, array_filter([$apiKey, $apiSecret, $accessToken?->getToken()])),
      ]);
    }
    return NULL;
  }

  /**
   * Returns a stored credential without the white space around it.
   *
   * @param mixed $value
   *   The stored value.
   *
   * @return string
   *   The credential, or an empty string when there is none.
   */
  public static function trimCredential(#[\SensitiveParameter] mixed $value): string {
    return is_scalar($value) ? trim((string) $value) : '';
  }

  /**
   * Writes an error to the log.
   *
   * A log backend that is not available does not change the result.
   *
   * @param string $message
   *   The message.
   * @param array<string, string> $context
   *   The placeholders of the message.
   */
  private function logError(string $message, array $context = []): void {
    try {
      $this->logger->error($message, $context);
    }
    catch (\Throwable) {
      // The caller still gets NULL and shows its own message.
    }
  }

  /**
   * Creates the OAuth provider that gets the access token.
   *
   * @param string $apiKey
   *   The API key.
   * @param string $apiSecret
   *   The API secret.
   *
   * @return \League\OAuth2\Client\Provider\GenericProvider
   *   The provider.
   */
  protected function createProvider(#[\SensitiveParameter] string $apiKey, #[\SensitiveParameter] string $apiSecret): GenericProvider {
    // PHP loads the class before it reads the arguments of "new".
    $options = $this->providerOptions($apiKey, $apiSecret);
    return new GenericProvider($options);
  }

  /**
   * Builds the options of the OAuth provider and empties the arguments.
   *
   * An error trace shows the current arguments of every active method, and PHP
   * 8.1 does not know the SensitiveParameter attribute. The references matter:
   * OPcache removes a plain assignment that nothing reads.
   *
   * @param string $apiKey
   *   The API key.
   * @param string $apiSecret
   *   The API secret.
   *
   * @return array<string, string>
   *   The options.
   */
  private function providerOptions(#[\SensitiveParameter] string &$apiKey, #[\SensitiveParameter] string &$apiSecret): array {
    $options = [
      'clientId' => $apiKey,
      'clientSecret' => $apiSecret,
      'urlAuthorize' => '',
      'urlAccessToken' => 'https://accounts.acquia.com/api/auth/oauth/token',
      'urlResourceOwnerDetails' => '',
    ];
    $apiKey = $apiSecret = '';
    return $options;
  }

  /**
   * Describes a failed request for the log.
   *
   * @param \Throwable $e
   *   The exception.
   * @param array<int, string> $values
   *   The credentials of the request.
   *
   * @return string
   *   The type of the exception, and the answer when there is one.
   */
  private function describeFailure(\Throwable $e, array $values): string {
    $text = (new \ReflectionClass($e))->getShortName();
    if (preg_match('/^cURL error \d+/', $e->getMessage(), $matches) === 1) {
      return $text . ', ' . $matches[0];
    }
    // Guzzle 7 and 8 have this method on different exception classes.
    $response = $e instanceof GuzzleException && method_exists($e, 'getResponse') ? $e->getResponse() : NULL;
    return $response instanceof ResponseInterface ? $text . ', ' . $this->describeResponse($response, $values) : $text;
  }

  /**
   * Describes an answer for the log.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response.
   * @param array<int, string> $values
   *   The credentials of the request.
   *
   * @return string
   *   The status, and the error message of the answer when it has one.
   */
  private function describeResponse(ResponseInterface $response, array $values): string {
    $text = 'status ' . $response->getStatusCode();
    $data = $this->responseData($response, $values);
    if ($data === NULL) {
      return $text . ', the answer is empty or not JSON';
    }
    $error = $this->errorText($data);
    return $error === '' ? $text : $text . ': ' . $error;
  }

  /**
   * Returns the error code and message of an answer from Acquia.
   *
   * @param array<int|string, mixed> $data
   *   The decoded answer.
   *
   * @return string
   *   The text, or an empty string when the answer has neither.
   */
  private function errorText(array $data): string {
    $parts = array_filter([$data['error'] ?? NULL, $data['message'] ?? NULL], static fn(mixed $part): bool => is_string($part) && $part !== '');
    return mb_strimwidth(implode(': ', $parts), 0, 1024, '…');
  }

  /**
   * Returns the decoded body of a response, without the request's credentials.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response.
   * @param array<int, string> $values
   *   The credentials of the request.
   *
   * @return array<int|string, mixed>|null
   *   The decoded body, or NULL when it cannot be read or is not JSON.
   */
  private function responseData(ResponseInterface $response, array $values): ?array {
    try {
      $data = json_decode((string) $response->getBody(), TRUE);
    }
    catch (\RuntimeException) {
      return NULL;
    }
    return is_array($data) ? $this->withoutValues($data, $values) : NULL;
  }

  /**
   * Replaces some values in decoded data.
   *
   * @param array<int|string, mixed> $data
   *   The decoded data.
   * @param array<int, string> $values
   *   The values to replace.
   *
   * @return array<int|string, mixed>
   *   The data, with "[removed]" instead of the values.
   */
  private function withoutValues(array $data, array $values): array {
    $result = [];
    foreach ($data as $key => $item) {
      $key = is_string($key) ? $this->replaceValues($key, $values) : $key;
      $result[$key] = match (TRUE) {
        is_array($item) => $this->withoutValues($item, $values),
        is_string($item) => $this->replaceValues($item, $values),
        default => $item,
      };
    }
    return $result;
  }

  /**
   * Replaces some values in a text.
   *
   * @param string $text
   *   The text.
   * @param array<int, string> $values
   *   The values to replace.
   *
   * @return string
   *   The text. "[removed]" alone when it has a value in an escaped form.
   */
  private function replaceValues(string $text, array $values): string {
    $text = str_ireplace($values, '[removed]', $text);
    $plain = $this->unescape($text);
    foreach ($values as $value) {
      if (stripos($plain, $this->unescape($value)) !== FALSE) {
        return '[removed]';
      }
    }
    return $text;
  }

  /**
   * Resolves JSON, URL and HTML escapes in a text, to compare it.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text without escapes.
   */
  private function unescape(#[\SensitiveParameter] string $text): string {
    $text = (string) preg_replace_callback('/\\\\u00([0-9a-f]{2})/i', static fn(array $match): string => chr((int) hexdec($match[1])), $text);
    return html_entity_decode(rawurldecode(str_replace('\\', '', $text)), ENT_QUOTES | ENT_HTML5);
  }

  /**
   * Gets the current environment name from Acquia environment variables.
   *
   * @return string|null
   *   The environment name, or NULL if not on Acquia.
   */
  public function getAcquiaEnvironment(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      return NULL;
    }

    return $request->server->get('AH_SITE_ENVIRONMENT');
  }

  /**
   * Gets the current site group from Acquia environment variables.
   *
   * @return string|null
   *   The site group name, or NULL if not on Acquia.
   */
  public function getAcquiaSiteGroup(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      return NULL;
    }

    return $request->server->get('AH_SITE_GROUP');
  }

  /**
   * Gets the current HTTP host.
   *
   * @return string|null
   *   The HTTP host, or NULL if not available.
   */
  public function getCurrentHost(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      return NULL;
    }

    return $request->server->get('HTTP_HOST');
  }

  /**
   * Checks if the current environment is on Acquia Cloud Platform.
   *
   * @return bool
   *   TRUE if on Acquia, FALSE otherwise.
   */
  public function isAcquiaEnvironment(): bool {
    return $this->getAcquiaEnvironment() !== NULL;
  }

}
