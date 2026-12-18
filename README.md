# ACES Next

**Financial Operations Platform for Cooperatives**

## 1. Requirements

Before installing ACES, prepare the following:

- PHP 8.2 or newer (below PHP 9.0)
- MySQL-compatible database server
- PHP PDO MySQL extension (`pdo_mysql`)
- Composer 2
- Apache with `mod_rewrite` enabled

The PHP command-line environment must also have the required PHP extensions enabled.

## 2. Prepare the application

Place the project files on your server.

Configure Apache so that the website's document root points to the project's `public` directory, not the project root.

Enable `mod_rewrite` and allow `.htaccess` overrides for the `public` directory.

## 3. Install Composer dependencies

Open a terminal in the project root and run:

```bash
composer install --no-dev --optimize-autoloader
```

## 4. Configure environment variables

Create a `.env` file by copying `.env.example`.

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Edit `.env` and configure the following:

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL` — your actual application URL
- `APP_TIMEZONE` — your preferred timezone
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`
- `SEED_ADMIN_USERNAME` and `SEED_ADMIN_PASSWORD`

Use a strong, unique administrator password of at least 12 characters.

Never commit or share your `.env` file.

## 5. Create an empty database

Create a new, empty database using MySQL or MariaDB.

Create a database user with the permissions required to create and modify application tables and data.

Configure the database name and credentials in `.env`.

**Important:** Do not point a fresh installation at an existing database containing production or other important data.

## 6. Run database migrations

From the project root, execute:

```bash
php aces migrate
```

This creates the application database schema using the project's migration system.

Review the command output and resolve any errors before continuing.

## 7. Create the initial administrator

Run:

```bash
php aces db:seed
```

This creates the initial administrator account using `SEED_ADMIN_USERNAME` and `SEED_ADMIN_PASSWORD` from `.env`.

The release does not include the QA demo-member seeder.

## 8. Initialize the ledger chart of accounts

Run:

```bash
php aces db:seed-ledger
```

This initializes the standard chart of accounts.

**Important:** This command inserts or updates ledger accounts. It is not read-only. Review its effects before running it against a database that already contains accounting data.

## 9. Verify the installation

Open the configured application URL in a browser.

Verify that:

- The application loads without server errors.
- The administrator can sign in.
- Member and loan pages load.
- Ledger and financial reports load.
- The application connects to the intended database.

Check PHP and Apache error logs if errors occur.

## 10. Operational and security notes

- Back up the database before applying migrations to an existing installation.
- Do not run installation commands against production without a reviewed deployment and backup plan.
- Keep `APP_DEBUG=false` in production.
- Only the `public` directory should be exposed through the web server.
- Never commit environment files, credentials, database dumps, or backups.
- This release does not include a production database or real member records.
- QA-only reset utilities are not included.

## 11. Development and testing

Development dependencies and test files are separate from the production installation.

For development, install dependencies without `--no-dev` if development packages are added in the future.

Run tests only against a dedicated test database. Never use a production database for test execution.

## License

Proprietary. All rights reserved.