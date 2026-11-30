## Quality

This section comes from `ogmdev/symfony-quality-preset`: change it there, then run `vendor/bin/sync-agent-rules`.

- Run `./castor quality:check` before presenting a change as done. It must pass.
- Fix a PHPStan error. Never add a baseline, an `ignoreErrors` entry or a `@phpstan-ignore` comment, and never lower the level below 9 for the code or below 8 for `tests/`. A narrowing `@var` at a boundary (DBAL, forms) is allowed.
- Run `./castor quality:fix` (PHP CS Fixer, then Rector) before committing. Do not rewrite by hand what either of them rewrites.
- Never edit `config/reference.php` or `config/bundles.php`.
- `phpstan.dist.neon`, `phpstan.tests.dist.neon`, `rector.php` and `.php-cs-fixer.dist.php` include the preset. A disabled rule carries its reason in the pull request description.
