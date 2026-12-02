## Quality

This section comes from `ogmdev/symfony-quality-preset`: change it there, then run `vendor/bin/sync-agent-rules`.

- Run `./castor quality:check` before presenting a change as done. It must pass.
- Fix a PHPStan error. Never add a baseline, an `ignoreErrors` entry or a `@phpstan-ignore` comment, and never lower the level below 9 for the code or below 8 for `tests/`. Raising the code level leaves `tests/` at 8: raise it in `phpstan.tests.dist.neon`. A narrowing `@var` at a boundary (DBAL, forms) is allowed.
- Run `./castor quality:fix` (Rector, then PHP CS Fixer) before committing. Do not rewrite by hand what either of them rewrites.
- Never edit `config/reference.php`; change `config/bundles.php` and `importmap.php` through Flex and `importmap:require`, which rewrite them. Rector and PHP CS Fixer leave these files alone, and the recipe files `config/preload.php`, `public/index.php` and `tests/bootstrap.php` too: edit those only when the project needs it, and format the change by hand.
- `phpstan.dist.neon`, `phpstan.tests.dist.neon`, `rector.php` and `.php-cs-fixer.dist.php` include the preset. A disabled rule carries its reason in the pull request description.
