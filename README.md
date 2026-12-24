# CaptureHub

Photography, videography, and creative services marketplace built with PHP and MySQL.

Live deployment: https://capturehub.wasmer.app

## Local & Cloud Configuration

Copy `.env.example` to `.env` (or configure these environment variables in Wasmer Dashboard -> **Environment Variables**):

- `DB_HOST`, `DB_PORT`, `DB_NAME`
- `DB_USERNAME`, `DB_PASSWORD` (legacy aliases `DB_USER` and `DB_PASS` are also supported)
- `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_ENCRYPTION`, `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME`

> Note: Credentials were removed from `app.yaml`, `config/database.php`, `config/mail.php`, and `sync_database.php` before publishing to GitHub. Always store secrets in environment variables rather than source files.

## Database Schema

Import `schema.sql` into MySQL to initialize the database tables (sample/user data dump `capturehub_database.sql` is excluded from Git for privacy and security).
