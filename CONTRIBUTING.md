# Contributing by feature

## First GitHub upload

Create an empty GitHub repository. Keep the Laravel application as one repository;
branches contain changes to it, not separate copies of each feature.

From the project directory:

```sh
git init -b main
git add .
git diff --cached --stat
git commit -m "Initialize MiniMates Laravel application"
git remote add origin https://github.com/YOUR_USERNAME/YOUR_REPOSITORY.git
git push -u origin main
```

Before committing, inspect the staged list: `.env`, photos, caches, database dumps
and `vendor/` must be absent. If Git asks for an identity, configure your own name
and GitHub email before committing. Do not copy example author details.

## One branch for one change

```sh
git switch main
git pull --ff-only
git switch -c feature/profile-photo-preview
# Edit the profile feature and any shared code it actually depends on.
composer check
git add app/Features/Profile resources/views/features/profile public/assets/css/features/profile tests/Feature/Profile
git diff --cached
git commit -m "Add profile photo preview"
git push -u origin feature/profile-photo-preview
```

Open a pull request targeting `main`. Explain the user-visible change, validation,
any schema updates, and known limits. Wait for checks and review; merge the pull
request, then update your local `main` with `git pull --ff-only`.

Use `feature/home-*`, `feature/auth-*`, `feature/catalog-*`, `feature/dashboard-*`,
`feature/profile-*`, `feature/bidding-posts-*`, `fix/<feature>-<issue>`, or
`chore/<maintenance-task>`. These are naming conventions, not pre-created branches.

## Dependencies and merge boundaries

- Include a shared model, rule, component or config change in the same pull request when needed.
- Update `config/frontend.php` when adding a feature script or a shared style dependency.
- Add new migrations for schema changes; do not rename migrations already applied to a database.
- Keep Laravel entry files (`artisan`, `bootstrap/app.php`, `routes/web.php`) in standard locations.
- Keep routes and user-visible feature names stable unless the change specifically requires a migration.
- Never add temporary browser profiles, downloaded references, or one-off refactoring scripts.

Dashboard service cards intentionally reuse catalog CSS. Authentication/profile
reuse the same phone and password validation rules. Discuss shared changes in the
pull request so another feature branch can account for them.

## Before requesting review

Run `composer check`. Check changed pages at desktop and mobile widths, keyboard
navigation, errors and success feedback. For browser scripts, run `node --check`
on each changed file. Keep comments focused on ownership, steps and invariants;
do not narrate every assignment or renumber historic database migrations.

GitHub branch protection is an account setting: enable required pull request
reviews and the Laravel checks workflow for `main` after the repository is created.
