# Changelog

## [3.0.8] — 2027-01-01

### Changed
- **`drush acquia-purge-varnish:purge` now exits with code 1 when nothing was purged, or not everything that was asked for.** This includes missing credentials, a failed request, and a listed domain that the environment does not have, even when the other domains were purged. It always exited with 0 before, so a deploy script that runs it and stops on errors can now stop where it used to continue.
- Custom domains that the current Acquia environment does not have are reported by name, in the button and in Drush. When none of the listed domains exists, nothing is purged and an error is shown. Before, the current domain was purged and a success message was shown. When only some exist, those are purged and a warning names the others.
- `drush apv-purge --domain=...` wins over the saved domain setting. Before, the option was ignored when the saved setting was "Custom domains".

### Fixed
- The module's help page was always empty. It now explains the module and links to its settings.
- An empty application name is detected from the Acquia site group again after the settings form was saved. Before, the button and the Drush commands asked for the API credentials although they were correct.
- An unexpected answer from Acquia is logged and shown as a failed purge. Before, some answers stopped the page or the command with an error.
- A redirect from the Acquia API counts as a failed request. Before, it could be shown as a successful purge.
- Credentials with white space around them are accepted.
- Error log entries are shorter: one entry for each failed request, with the type of the error or the answer's status and message.
