# Rank It

Rank It is a daily ranking game for IT 2001 Web Programming. Order five items and earn 20 points for every correct position. Home shows today's challenge, the number of completed rankings and the best score. Players can revisit saved results and compare scores on the daily, weekly or all-time leaderboard. Challenge dates and leaderboard periods use UTC. A week begins on Monday.

The frontend uses HTML, CSS and JavaScript with hash navigation. Its controllers call auth, player and admin services, which use a shared REST client. The API uses PHP 8.2+, FlightPHP, PDO and MySQL. Logins use JWTs, and Swagger documents the API.

## Database

| Entity | What it stores |
|---|---|
| `users` | Accounts with regular-user or admin roles |
| `challenges` | Dated puzzles and their publication status |
| `challenge_items` | Items and their correct positions within a challenge |
| `attempts` | A user's score for a challenge, limited to one attempt per user and challenge |
| `attempt_items` | A submitted position for each ranked item, linking an attempt to a challenge item |

See the [ERD](docs/ERD.md) for keys and relationships.

## Run locally

1. Install PHP 8.2+, Composer and MySQL. Enable the PHP extensions `pdo_mysql`, `curl` and `mbstring`.
2. For a new or empty `rank_it` database, run this from the project root using a MySQL account that can create the schema. If the database already contains Rank It data, keep it and skip the import.

   ```sh
   mysql -u root -p < backend/database/rank_it.sql
   ```

3. Copy [config.example.php](backend/config/config.example.php) to `backend/config/config.php`. Set the local database connection details and a private JWT secret of at least 32 bytes. Generate a secret locally with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Git ignores the private configuration and logs.
4. Install the locked dependencies and start the PHP development server from the project root.

   ```sh
   composer --working-dir=backend install
   php -S 127.0.0.1:8000 -t backend/public backend/public/router.php
   ```

   With XAMPP, use its PHP executable. Open [Rank It](http://127.0.0.1:8000/) or [Swagger](http://127.0.0.1:8000/docs/). The development router serves the frontend and API on the same port.

## Roles and demo setup

- **Regular users** can submit a ranking and view their own saved results and history.
- **Admins** manage all five entities, publish challenges and create World Bank drafts.

Register two accounts in the app. Both start as regular users. In a local MySQL client with update access, promote one account. Replace the example email with the one you registered.

```sql
UPDATE rank_it.users SET role = 'admin' WHERE email = 'your-admin@example.com';
```

Log in as the admin and publish a challenge with five distinct items for the defense date in UTC. Use the regular account to play and reload the saved result. In Swagger, use `POST /api/auth/login`, then paste the returned token into **Authorize**. Tokens expire after one hour.

For admin CRUD, use a disposable user and challenge. Edit individual challenge items while the challenge is Draft or Pending and has no attempts. Use **Incomplete attempt** to add, edit or delete individual answers. Once an attempt has five answers, edit the whole ranking to recalculate the score. Remove related attempts before deleting their user or challenge.

In **Admin → Population drafts**, choose a year. Rank It retrieves five countries' population data from the World Bank and uses it to prepare a draft challenge for review and saving. Manual challenge creation stays available if the selected data is unavailable.

## Public deployment

Public deployment is pending hosting access and live verification. The application URL and dedicated regular-user and admin test accounts will be listed here after verification.

Use Apache 2.4 hosting with PHP 8.2+, the extensions listed above, MySQL and outbound HTTPS to `api.worldbank.org`. Host Rank It at the root of its own domain or subdomain so the SPA and `/api` share an origin.

1. Upload the project directories and point the domain's document root to `backend/public/`. Include its `.htaccess`. Enable `mod_rewrite` and allow the directives in that file (`Options`, `Indexes`, `AuthConfig` and `FileInfo`). The server must pass Bearer authorization headers to PHP. Enable HTTPS and redirect HTTP to HTTPS using the hosting panel or virtual host.
2. Create an empty hosted MySQL database and a database user. If the hosting panel prefixes the database name, use the exact name it assigns. From the project root, import the five tables into that empty database. This imports the schema without the local fixture accounts.

   ```sh
   sed '1,2d; /^START TRANSACTION;$/,$d' backend/database/rank_it.sql \
     | mysql -h HOST -P 3306 -u IMPORT_USER -p HOSTED_DATABASE
   ```

3. Install the locked dependencies with `composer --working-dir=backend install --no-dev --optimize-autoloader`. Copy the example config to `backend/config/config.php` and set the hosted database connection and a new private JWT secret. Grant the PHP runtime the minimum permissions needed to read that file and write to `backend/logs/`. For example, use `0600` for the config and `0750` for the log directory if PHP runs as the file owner. Set PHP `display_errors` to `Off` on the host.
4. Register two dedicated course test accounts. Promote the demo admin using the role setup above, with the hosted database selected and `UPDATE users` in place of `UPDATE rank_it.users`. Publish a challenge with five distinct items for the demonstration date in UTC. Verify the two roles, a saved attempt, World Bank drafts and Swagger at `/docs/` over HTTPS. Confirm that private config, logs and SQL files are outside the public document root and inaccessible by URL.

## Testing

```sh
php backend/tests/verify_local_m4.php
php backend/database/verify.php
php backend/tests/verify_m3.php
php backend/tests/verify_api.php http://127.0.0.1:8000
php backend/tests/verify_m4.php http://127.0.0.1:8000
```

Use a test database for the live tests. The Milestone 4 player-flow test needs the current UTC date free of a published challenge. Add `--world-bank` to include the live provider check. Request and success events go to `backend/logs/info.log`. Rejections and failures go to `backend/logs/error.log`.
