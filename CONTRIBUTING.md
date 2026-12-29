# Contributing

Bug reports, ideas, translations and code are all welcome.

- **Bug or idea:** open an issue and fill in the form. **Question:** use Discussions. **Security problem:** see [SECURITY.md](SECURITY.md).
- **Larger change:** open an issue first, so we can agree on the direction before you spend time on it.

New issues get a first automatic check by Claude: labels, possible duplicates, and questions about missing details. It can be wrong. The maintainer reads every issue.

## Set up

You need Docker.

```bash
bin/setup.sh        # WordPress, WooCommerce and the plugin at http://localhost:8090 (admin / admin)
bin/test.sh         # tests with and without WooCommerce
bin/test-oldest.sh  # tests with the oldest supported versions
```

All email from the test site lands in the mail catcher at http://localhost:8091. For sample products and a signup page:

```bash
docker compose --profile tools run --rm cli wp eval-file wp-content/plugins/freesletter/tests/docker/seed.php
```

Code style: `composer lint` checks it and `vendor/bin/phpcbf` fixes most of it.

## Rules the code must keep

1. Nobody gets a campaign without confirmed consent, or after unsubscribing.
2. Nobody gets the same campaign twice, even if the server stops in the middle.
3. Opening a link in an email never changes anything by itself, because mail scanners open every link.
4. The plugin works without WooCommerce.
5. Every admin action checks permission and nonce, SQL is prepared, output is escaped.

## Where things are

- `src/Subscribers.php`: signup, confirm, unsubscribe
- `src/Queue.php`: sending in batches, limits, automatic pause
- `src/Campaigns.php`, `src/Segments.php`, `src/Renderer.php`: campaigns, audiences, emails
- `src/Frontend/`: signup form and the pages behind email links
- `src/Woo/`, `src/Coupons.php`: WooCommerce
- `src/Admin/`: admin screens
- `src/Schema.php`: tables. For a change, raise `VERSION` and add a `migrate_N()` method.

## Translations

Texts are in `languages/`. Copy `freesletter.pot` to `freesletter-xx_XX.po`, translate it with Poedit, and send a pull request with the `.po` and `.mo` files.

## Releasing (maintainer)

1. Set the version in `freesletter.php` (twice) and name the section in `CHANGELOG.md`.
2. Merge, then `git tag v1.2.3 && git push origin v1.2.3`.

GitHub runs the tests, builds the zip and publishes the release.

### WordPress.org

`bin/build.sh` also makes `dist/freesletter-wporg.zip`, without the GitHub updater, which WordPress.org does not allow. Upload that file for the first review. After approval, set this up once:

1. Set an SVN password in your WordPress.org profile, under "Account & Security".
2. Add it to the repository. The commands ask for the values:

```bash
gh secret set WPORG_SVN_USERNAME
gh secret set WPORG_SVN_PASSWORD
gh variable set WPORG_DEPLOY --body true
```

From then on every version tag is published there too. Set `Tested up to` in `readme.txt` when a new WordPress comes out, and put pictures in `.wordpress-org/`.
