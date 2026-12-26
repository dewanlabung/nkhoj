# Tests

The migrations use MySQL syntax, so tests need MySQL or MariaDB.
**Every run empties the `nkhoj_test` database.** Never point it at real data.

One-time setup:

```sql
CREATE DATABASE nkhoj_test;
CREATE USER 'nkhoj_test'@'127.0.0.1' IDENTIFIED BY 'nkhoj_test';
GRANT ALL ON nkhoj_test.* TO 'nkhoj_test'@'127.0.0.1';
```

Then:

```sh
composer install
vendor/bin/phpunit
```

`DB_HOST`, `DB_USERNAME` and `DB_PASSWORD` can be overridden from the shell.
If the app has a cached config (`bootstrap/cache/config.php`), run `php artisan config:clear` first,
or the tests would use the cached database.

`CommunicationSystemTest.php` is not in the suite yet.
