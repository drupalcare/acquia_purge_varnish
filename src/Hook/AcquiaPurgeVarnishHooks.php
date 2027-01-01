<?php

namespace Drupal\acquia_purge_varnish\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for acquia_purge_varnish.
 */
class AcquiaPurgeVarnishHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.acquia_purge_varnish') {
      return NULL;
    }
    $output = '<h2>' . $this->t('About') . '</h2>';
    $output .= '<p>' . $this->t('Acquia Purge Varnish clears the Varnish cache of a site hosted on Acquia Cloud, from the administration pages or with Drush. Nothing is purged automatically.') . '</p>';
    $output .= '<h2>' . $this->t('Uses') . '</h2>';
    $output .= '<dl>';
    $output .= '<dt>' . $this->t('Connecting to Acquia') . '</dt>';
    $output .= '<dd>' . $this->t('Enter the API key and secret on the <a href=":settings">settings page</a>. On a production site, set them in settings.php instead, so that they are not stored in configuration. The README shows the lines to add.', [
      ':settings' => Url::fromRoute('acquia_purge_varnish.form')->toString(),
    ]) . '</dd>';
    $output .= '<dt>' . $this->t('Choosing what is purged') . '</dt>';
    $output .= '<dd>' . $this->t('The domain setting selects the current domain, every domain of the environment, or a list of your own.') . '</dd>';
    $output .= '<dt>' . $this->t('Purging with Drush') . '</dt>';
    $output .= '<dd>' . $this->t('Run <code>drush apv-purge</code>. It exits with code 1 when something that was asked for was not purged.') . '</dd>';
    $output .= '</dl>';
    return $output;
  }

}
