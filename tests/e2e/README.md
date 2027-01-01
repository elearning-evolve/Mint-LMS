# Mint LMS Playwright E2E

These tests run against the existing local WordPress site. They do not start Docker or wp-env.

## Run

From the plugin root:

```bash
npm install
npx playwright install chromium
npm run test:e2e
```

Headed:

```bash
npm run test:e2e:headed
```

The default base URL is `http://newsite.local`. Override it with `MINTLMS_E2E_BASE_URL` or `WP_BASE_URL`.

## Safety

- The runner refuses to start unless the base URL host is `newsite.local`, `localhost`, `127.0.0.1`, or ends in `.local` or `.test`.
- WP-CLI must be able to read the site URL: `wp --path=/var/www/html/newsite option get siteurl`. The site host must match the base URL host.
- Setup creates only `e2e-admin`, `e2e-student-new`, and `e2e-student-done`, with random passwords stored in `tests/e2e/.auth/`. That folder is git-ignored. Do not print or commit those passwords.
- Test courses, lessons, quizzes, and questions use titles that start with `E2E AUTO`.
- Teardown runs even when tests fail. It deletes E2E AUTO content, related attempts, enrollments, progress, essay rows, essay uploads from the e2e users, and the three e2e users. It reports anything it could not delete.
- Do not point this suite at a shared or production site. It must not change existing courses, users, or settings.
- Failure screenshots and traces are written to `tests/e2e/artifacts/`, which is git-ignored.
- `tests/e2e/`, Playwright config, `.auth`, and artifacts are excluded from the WordPress.org zip.
