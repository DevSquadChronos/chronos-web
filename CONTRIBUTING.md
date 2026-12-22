# Contributing

Thanks for helping with Chronos. This guide covers the admin portal and API (`chronos-web`). The desktop app lives in `chronos-app` and has its own guide.

## Setup

Follow the [README](README.md): it lists the required versions (PHP 8.5, Node 24, pnpm 11) and the setup steps.

## Branches

- **While Chronos is in beta (`0.x`)**, `main` is the only long-lived branch. Branch off `main` and open your pull request against `main`.
- **From `1.0.0` on**, each major version gets its own branch (`1.x`, `2.x`, ...). The current major is the default branch and receives pull requests. Older majors only take fixes: open the fix against that major's branch.

Name your branch after what it does, for example `fix/timer-resume` or `feature/export-csv`.

## Pull requests

- Keep a pull request to one change, and fill in the template.
- Reference the issue it closes (`Closes #123`).
- Add or update tests for any behavior change.
- Every user-facing text ships in English, Portuguese and Spanish (see the translations rules in `CLAUDE.md`).
- CI must pass before merging.

Run the same checks as CI before you push:

```sh
composer ci:check
vendor/bin/rector --dry-run
```

`composer ci:check` runs Pint, Prettier, ESLint, PHPStan and the test suite. Fix formatting with `composer lint` and `pnpm run format`.

## Releases

A release is a `vX.Y.Z` tag ([Semantic Versioning](https://semver.org)) with a GitHub Release whose notes list the merged pull requests.

1. Open **Actions → Release → Run workflow** on the release branch (`main` during beta).
2. Enter the version without the `v` (for example `0.2.0`, or `0.2.0-beta.1` for a pre-release).

The workflow refuses an invalid version or a tag that already exists. While in beta, a fix bumps the patch (`0.1.1`) and new features bump the minor (`0.2.0`). The admin has no version field: the tag is its version. The sidebar footer shows the nearest `vX.Y.Z` tag reachable from the commit the front end was built from (`git describe`, read by `vite.config.ts`), so there is no version file to maintain. Tarball and ZIP deploys have no git history, so git stamps the tag into `.git-version` when it builds the archive; create the release before deploying. A shallow clone without tags shows `v0.0.0`; run `git fetch --tags --unshallow`.

## Security

Do not report vulnerabilities in issues or pull requests. See [SECURITY.md](SECURITY.md).
