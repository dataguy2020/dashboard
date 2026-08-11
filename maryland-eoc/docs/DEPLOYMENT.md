# Automatic GitLab deployment

## Production target

- Host: `dashboard.dataguy2020.com`
- SSH user: `michael`
- SSH port: `22`
- Deployment path: `/var/www/html/dashbord`
- Repository: `mikes-development/eoc-dashboard`

## Required GitLab CI/CD variables

Create these under **Settings > CI/CD > Variables**:

| Variable | Type | Value |
|---|---|---|
| `DEPLOY_HOST` | Variable | `dashboard.dataguy2020.com` |
| `DEPLOY_USER` | Variable | `michael` |
| `DEPLOY_PORT` | Variable | `22` |
| `DEPLOY_PATH` | Variable | `/var/www/html/dashbord` |
| `SSH_PRIVATE_KEY` | File | Dedicated unencrypted CI deployment private key |
| `SSH_KNOWN_HOSTS` | File | Verified `ssh-keyscan` output |

Protect the variables after the `main` branch is protected.

## Generate a CI deployment key

```bash
ssh-keygen -t ed25519 -C "gitlab-ci-eoc-dashboard" \
  -f ~/.ssh/eoc_dashboard_gitlab_ci -N ""
ssh-copy-id -i ~/.ssh/eoc_dashboard_gitlab_ci.pub \
  -p 22 michael@dashboard.dataguy2020.com
```

Add the complete private key as the file-type `SSH_PRIVATE_KEY` variable.

Generate and verify the host-key entry:

```bash
ssh-keyscan -p 22 dashboard.dataguy2020.com
```

Add the output as the file-type `SSH_KNOWN_HOSTS` variable.

## First server preparation

Run `sudo scripts/prepare-server.sh` on the production server, or execute its commands manually. Then create the production configuration:

```bash
sudo -u michael cp /var/www/html/dashbord/config.example.php \
  /var/www/html/dashbord/config.php
sudo -u michael nano /var/www/html/dashbord/config.php
chmod 640 /var/www/html/dashbord/config.php
```

## Deployment behavior

Every push to `main`:

1. Checks PHP syntax.
2. Checks JavaScript syntax.
3. Creates a timestamped server backup.
4. Synchronizes the repository with `rsync`.
5. Preserves `config.php`, `.env` and runtime directories.
6. Writes `version.json` containing commit and pipeline metadata.
7. Calls the production health endpoint.
8. Retains the newest 10 deployment backups.

## Rollback

On the production server:

```bash
cd /var/www/html/dashbord
sudo ./scripts/rollback.sh
```

The script lists retained releases and asks which one to restore.
