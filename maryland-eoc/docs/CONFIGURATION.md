# Configuration

The real `config.php` is a server-only file and must never be committed.

Create it from the template:

```bash
cp config.example.php config.php
```

Required constants:

- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `APP_TIMEZONE`

The endpoint wrapper deliberately logs detailed exceptions to the server error log while returning a generic error to web clients.
