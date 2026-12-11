# Deployment

Every push to `main` deploys the site to the Ionos webspace. The workflow
**Build** ([`.github/workflows/build.yml`](.github/workflows/build.yml)) runs in
two jobs:

1. **Test** runs Pint, Pest against a MariaDB 11.8 service, and Vitest. A failure
   stops the deployment. Pull requests to `main` run this job alone.
2. **Deploy**, on pushes to `main` only, installs the Composer packages without
   dev dependencies, builds the assets with Vite and runs Deployer
   ([`deploy.php`](deploy.php)), which uploads the result with rsync into a new
   release on the webspace, runs the migrations and switches the `current` link
   to it.

The webspace never builds anything, so it needs neither Node nor Composer, nor
access to GitHub. It ends up laid out like this:

```
~/altera.erpe.de/
├── current -> releases/12        the document root is current/public
├── releases/8 … 12               the last five releases
├── shared/
│   ├── .env                      production settings, written by hand
│   └── storage/                  logs, sessions, caches, flags, GeoJSON
└── .dep/                         Deployer's bookkeeping
```

**World data is not deployed.** The importers need the source spreadsheets and
the SVG cleaner, which live on the development machine. The database and
`storage/app/public` (flags and the map's GeoJSON) are transferred separately,
once at the start and again after each reimport (see step 5).

Placeholders below: `USER` and `HOST` are the SSH user and host from the Ionos
Control Panel; `DB_*` are the database's details.

---

## 1. Prepare the Ionos webspace

### PHP

In the Control Panel under **Hosting → PHP settings**, set the webspace (or the
directory the domain will point to) to **PHP 8.6**.

### Database

Under **Hosting → Databases**, create a **MariaDB 11.8** database. Note its host
(`db….hosting-data.io`), database name, user and password. It is reachable only
from the webspace.

### SSH access with a key

Under **Hosting → SFTP & SSH**, note the SSH host and create or pick an SSH user.

Create a key pair for GitHub Actions on your machine. It must have no
passphrase, so press Enter at both passphrase prompts:

```powershell
ssh-keygen -t ed25519 -C "github-actions altera.erpe.de" -f $HOME\.ssh\altera_deploy
```

Install the public key on the webspace (asks for the SSH password once):

```powershell
Get-Content $HOME\.ssh\altera_deploy.pub | ssh USER@HOST "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
```

Check that the key alone gets you in:

```powershell
ssh -i $HOME\.ssh\altera_deploy -o PasswordAuthentication=no USER@HOST
```

### Check the tools on the webspace

In that SSH session:

```bash
ls /usr/bin/php*                     # find the PHP 8.6 CLI binary
/usr/bin/php8.6-cli -v
/usr/bin/php8.6-cli -m               # needs gd, intl, mbstring, pdo_mysql, xml, zip …
rsync --version                      # Deployer uploads with rsync
mysql --version                      # for the database import in step 5
pwd                                  # the webspace root; the deployment goes below it
```

If the PHP binary has a different name, set `DEPLOY_PHP` accordingly in step 2.
The plain `php` on the Ionos command line is usually an older version: never
rely on it.

### Write the production `.env`

Generate an application key locally:

```powershell
php artisan key:generate --show
```

Create the shared directory on the webspace:

```bash
mkdir -p ~/altera.erpe.de/shared
```

Write the file **outside the repository** (a `.env.production` in the project
would not be ignored by git), for example as `$HOME\altera.env`:

```dotenv
APP_NAME=Altera
APP_ENV=production
APP_KEY=base64:…
APP_DEBUG=false
APP_URL=https://altera.erpe.de

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mariadb
DB_HOST=db….hosting-data.io
DB_PORT=3306
DB_DATABASE=…
DB_USERNAME=…
DB_PASSWORD="…"

CACHE_STORE=file
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
```

Upload it, restrict it to your user, and delete the local copy:

```powershell
scp $HOME\altera.env USER@HOST:altera.erpe.de/shared/.env
```

```powershell
ssh USER@HOST "chmod 600 ~/altera.erpe.de/shared/.env"
```

```powershell
Remove-Item $HOME\altera.env
```

The deployment refuses to run while `shared/.env` is missing or has no
`APP_KEY`. Settings changed later take effect with the next deployment, which
rebuilds the configuration cache.

---

## 2. Configure GitHub

In the repository, under **Settings → Environments**, create an environment
named **`production`**. Under *Deployment branches and tags*, allow only `main`.

Add these **environment secrets**:

| Secret | Value |
|---|---|
| `SSH_PRIVATE_KEY` | The whole content of `$HOME\.ssh\altera_deploy`, including the `BEGIN` and `END` lines. |
| `SSH_KNOWN_HOSTS` | The output of `ssh-keyscan HOST`. Compare its fingerprint with the one your own SSH client showed when it first connected. Windows' own `ssh-keyscan` (OpenSSH 9.5) fails on Ionos with `unsupported KEX method sntrup761x25519-sha512@openssh.com`; use the one that comes with Git for Windows: `& "C:\Program Files\Git\usr\bin\ssh-keyscan.exe" HOST`. |

And these **environment variables**:

| Variable | Value |
|---|---|
| `DEPLOY_HOST` | The SSH host, e.g. `access-5012345678.webspace-host.com` |
| `DEPLOY_USER` | The SSH user |
| `DEPLOY_PATH` | Optional. Defaults to `~/altera.erpe.de` |
| `DEPLOY_PHP` | Optional. Defaults to `/usr/bin/php8.6-cli` |
| `APP_URL` | `https://altera.erpe.de`, shown as the environment's link |

Copy the private key into the secret with:

```powershell
Get-Content $HOME\.ssh\altera_deploy -Raw | Set-Clipboard
```

Then delete it from your machine: GitHub holds the only copy it needs. The
maintenance tasks you run locally use your own key (see *Maintenance from your
machine*).

---

## 3. Deploy for the first time

Push to `main`. The first run creates `~/altera.erpe.de` with its
`releases`, `shared/storage` and `current`, and runs the migrations, which
create the empty schema.

---

## 4. Point the domain at the release

Under **Domains & SSL**, open `altera.erpe.de`, choose to change its target, and
select **Webspace** with the directory `/altera.erpe.de/current/public`. The
directory has to exist, which is why this comes after the first deployment.
Ionos resolves the `current` link on every request, so this setting never
changes again.

Assign an SSL certificate to the domain on the same page.

---

## 5. Transfer the world data

Run this after the first deployment, and again whenever you reimport the world
locally. It replaces the production data with your local database.

Dump the local database (`--result-file` rather than `>`, which in Windows
PowerShell rewrites the file in another encoding):

```powershell
& "C:\Program Files\MariaDB 11.8\bin\mariadb-dump.exe" -u root -p --single-transaction --default-character-set=utf8mb4 --result-file=$HOME\altera.sql altera
```

Upload and import it, then remove the dump:

```powershell
scp $HOME\altera.sql USER@HOST:altera.sql
```

```powershell
ssh -t USER@HOST "mysql --default-character-set=utf8mb4 -h DB_HOST -u DB_USERNAME -p DB_DATABASE < altera.sql && rm altera.sql"
```

```powershell
Remove-Item $HOME\altera.sql
```

Upload the flags and the GeoJSON into the shared storage:

```powershell
scp -r storage/app/public/flags storage/app/public/geojson USER@HOST:altera.erpe.de/shared/storage/app/public/
```

The dump contains every local table, `users` included. Add
`--ignore-table=altera.users` to the dump command to keep the production
accounts once there are any.

---

## 6. Check

- `https://altera.erpe.de/explore/globe` shows the globe with its colours, and
  a polity opens its detail panel.
- The flags load (`/storage/flags/…`) and the GeoJSON too
  (`/storage/geojson/polities.d3.low.geojson`).
- `~/altera.erpe.de/shared/storage/logs/` stays free of errors.

---

## Day to day

- **Deploy:** push to `main`. Deployments queue rather than overlap. To
  deploy the same commit again, for instance after changing `shared/.env`,
  re-run the latest run's jobs in the Actions tab.
- **Pull requests** to `main` run the tests; a new push to the pull request
  cancels its previous run.

## Maintenance from your machine

Deployer is a dev dependency, so `composer install` puts it in `vendor/bin`, at
the version CI downloads too. Locally it runs only the tasks that upload
nothing; `dep deploy` refuses to run outside the Build workflow, because it
would ship your working tree with its dev packages.

### One-time setup

Without `DEPLOY_HOST` in the environment, `deploy.php` connects to the SSH
alias `altera`. Define it in `$HOME\.ssh\config`:

```
Host altera
    HostName HOST
    User USER
    IdentityFile ~/.ssh/id_ed25519
```

Deployer runs `ssh` without a terminal, so it cannot answer a password prompt:
the key must be in the webspace's `~/.ssh/authorized_keys`. Use your own key
here, not the one GitHub holds. If you have none yet, create it with
`ssh-keygen -t ed25519` and install it with the `Get-Content … | ssh …` command
from step 1. Then check:

```powershell
ssh -o BatchMode=yes altera "readlink ~/altera.erpe.de/current"
```

If `ssh` asks for the key's passphrase each time, start the agent once
(`Get-Service ssh-agent | Set-Service -StartupType Automatic; Start-Service ssh-agent`,
as administrator) and add the key with `ssh-add`.

### Tasks

List the releases, with the current one marked:

```powershell
vendor\bin\dep releases production
```

Roll back to the previous release. It switches `current` and marks the release
it left as bad, so a later rollback skips it. It does not reverse migrations,
and the next push to `main` deploys again:

```powershell
vendor\bin\dep rollback production
```

Unlock after a deployment was cancelled halfway ("Deploy is locked"):

```powershell
vendor\bin\dep deploy:unlock production
```

## Troubleshooting

- **Permission denied (publickey):** the key is not in
  `~/.ssh/authorized_keys`, or `~/.ssh` is writable by others. Check with the
  `ssh -i … -o PasswordAuthentication=no` command from step 1.
- **Host key verification failed:** `SSH_KNOWN_HOSTS` is missing or out of
  date. Run `ssh-keyscan HOST` again.
- **rsync: command not found:** the webspace has no rsync, and `deploy.php`'s
  upload needs one.
- **The environment variable DEPLOY_HOST is not set:** the variables are missing
  from the `production` environment, or were created as repository variables
  under another name.
- **Error 500 after a deployment:** read
  `~/altera.erpe.de/shared/storage/logs/laravel-*.log`. A missing PHP extension
  shows up there as a Composer platform check.
