# Production Security Hardening

Before go-live:

- Force HTTPS and secure cookies.
- `APP_ENV=production`
- `APP_DEBUG=false`
- protect `.env`, storage and backup files
- set correct trusted proxies
- use CSRF on all state-changing web routes
- enable staff MFA
- rate-limit login, password reset, verification and sensitive APIs
- apply `SecurityHeaders` globally
- enforce role/permission policies server-side
- store uploads outside public web root unless explicitly public
- validate MIME type and file size
- encrypt sensitive settings and supplier banking details
- rotate API and SMTP credentials during cutover
- maintain audit logs and security events
- configure automatic database/file backups
- test restore process before launch
- lock down CORS to approved origins
- use Sanctum or approved token authentication for mobile/API
- avoid returning raw exception messages in production
- review data retention and safeguarding rules

## Built in (December 2026)

- Sign-in guard (`App\Services\SignInGuard`): 5 wrong passwords per account and address blocks that address for 5 minutes; 60 failures from one address blocks it for 15. Web and app sign-in share the count.
- Failed sign-ins and blocked attacks are listed under Administration > Security Log.
- Changing or resetting a password signs out every other device. Suspended accounts are signed out at once.
- "Forgot password" gives the same answer whether or not the email has an account.
- Program files (`.php`, `.phtml`, `.htaccess`, `.sh`, ...) are refused on every upload form, and `public/.htaccess` stops any PHP file other than `index.php` from running.
- With `APP_ENV=production` and an `https://` `APP_URL`, http visitors are sent to https and browsers are told to stay there.
- Employment contracts are kept in private storage.

## Every month

- Run `composer audit`. If it lists anything, run `composer update`, run the tests, commit `composer.lock`, and run `composer install --no-dev` on the server.
- Look through the Security Log for one address trying many accounts.
