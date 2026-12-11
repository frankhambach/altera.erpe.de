<?php

namespace Deployer;

require 'recipe/laravel.php';

/*
 * Deploys the site to an Ionos webspace.
 *
 * The release is built in CI and uploaded from there: Composer installs the
 * production packages and Vite builds the assets on the runner, then rsync
 * copies the result into a new release directory. The webspace therefore
 * needs neither Node nor Composer, nor access to GitHub.
 *
 * The host comes from the environment, so the same file serves the workflow
 * and a manual run:
 *
 *   DEPLOY_HOST  SSH host of the webspace, e.g. access-5012345678.webspace-host.com
 *   DEPLOY_USER  SSH user, e.g. u12345678
 *   DEPLOY_PATH  directory of the deployment, default ~/altera.erpe.de
 *   DEPLOY_PHP   PHP CLI binary, default /usr/bin/php8.6-cli
 *
 * World data is not part of a release. The database and storage/app/public
 * (flags and the map's GeoJSON) live outside the releases and are
 * transferred separately; see DEPLOYMENT.md.
 */

function environment(string $name, ?string $default = null): string
{
    $value = getenv($name);

    if ($value !== false && $value !== '') {
        return $value;
    }

    if ($default === null) {
        throw new \RuntimeException("The environment variable {$name} is not set.");
    }

    return $default;
}

set('application', 'altera');
set('keep_releases', 5);

// PHP runs as the SSH user on Ionos webhosting, so whatever the deployment
// creates is already writable by the site.
set('writable_mode', 'skip');

// Paths not to upload from the build. storage is shared between releases
// and created on the server; .env is shared too.
set('upload_exclude', [
    '/.claude',
    '/.env',
    '/.git',
    '/.github',
    '/.idea',
    '/.impeccable',
    '/.phpunit.cache',
    '/deployer.phar',
    '/docs',
    '/manifest.json',
    '/node_modules',
    '/public/hot',
    '/public/storage',
    '/storage',
    '/tests',
]);

host('production')
    ->set('hostname', environment('DEPLOY_HOST'))
    ->set('remote_user', environment('DEPLOY_USER'))
    ->set('deploy_path', environment('DEPLOY_PATH', '~/altera.erpe.de'))
    ->set('bin/php', environment('DEPLOY_PHP', '/usr/bin/php8.6-cli'));

desc('Checks that the shared .env exists and holds an application key');
task('deploy:check_env', function () {
    $dotenv = '{{deploy_path}}/shared/.env';

    if (! test("[ -s {$dotenv} ]")) {
        throw error("{$dotenv} is missing or empty. Create it before the first deployment.");
    }

    if (! test("grep -q '^APP_KEY=base64:' {$dotenv}")) {
        throw error("{$dotenv} has no APP_KEY.");
    }
});

desc('Uploads the build prepared in CI');
task('deploy:update_code', function () {
    $exclude = array_map(fn (string $path) => "--exclude={$path}", get('upload_exclude'));

    upload(__DIR__.'/', '{{release_path}}', [
        'flags' => '-rlz',
        'options' => $exclude,
        'progress_bar' => false,
    ]);

    $revision = getenv('GITHUB_SHA') ?: runLocally('git rev-parse HEAD');
    run('echo '.quote($revision).' > {{release_path}}/REVISION');
});

desc('Creates the directories Laravel expects in the shared storage');
task('deploy:storage', function () {
    foreach ([
        'app/public',
        'framework/cache/data',
        'framework/sessions',
        'framework/views',
        'logs',
    ] as $directory) {
        run("mkdir -p {{deploy_path}}/shared/storage/{$directory}");
    }
});

// The recipe's version runs artisan storage:link, whose link is absolute
// and whose --relative option needs symfony/filesystem. Link it relatively
// with ln instead, so the link holds whatever path Apache sees the
// webspace under.
desc('Links public/storage to storage/app/public');
task('artisan:storage:link', function () {
    run('{{bin/symlink}} {{release_path}}/storage/app/public {{release_path}}/public/storage');
});

// The recipe's flow, without the steps this deployment does not need:
// deploy:vendors (Composer ran in CI), deploy:env (.env is shared and
// checked), deploy:writable (see writable_mode) and artisan:reload (there
// are no queue workers or other long-running services).
desc('Deploys the site');
task('deploy', [
    'deploy:info',
    'deploy:setup',
    'deploy:check_env',
    'deploy:lock',
    'deploy:release',
    'deploy:update_code',
    'deploy:shared',
    'deploy:storage',
    'artisan:storage:link',
    'artisan:optimize',
    'artisan:migrate',
    'deploy:publish',
]);

after('deploy:failed', 'deploy:unlock');
