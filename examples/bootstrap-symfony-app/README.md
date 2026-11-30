# Bootstrap Symfony App

Minimal plain-Symfony UCP integration (~100 lines total) serving `/.well-known/ucp` and the catalog capability.

## Quickstart

```bash
php examples/bootstrap-symfony-app/bin/console ucp:storage:bootstrap
php examples/bootstrap-symfony-app/bin/console ucp:signing-keys:generate
php -S 127.0.0.1:8080 -t examples/bootstrap-symfony-app/public examples/bootstrap-symfony-app/public/index.php
```
