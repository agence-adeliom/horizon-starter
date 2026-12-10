<?php

namespace Deployer;

require 'recipe/wordpress.php';
require_once __DIR__ . '/vendor/agence-adeliom/horizon-deployer-recipe/recipe/horizon-transfer.php';

set('repository', 'git@github.com:agence-adeliom/si-2024.git');

set('theme', 'adeliom');

// Build des assets du thème et traductions, fournis par horizon-deployer-recipe et lancés
// avant deploy:symlink : npm ci d'après package-lock.json, `npm run build`, envoi de
// public/build dans la release, puis traductions du cœur, des extensions et de Gravity Forms
// dans la langue du site.
set('assets_build', true);
set('language_update', true);

// storage/logs est partagé pour conserver l'historique d'une release à l'autre.
// Volontairement hors de web/ : dans le webroot, les logs seraient
// téléchargeables en HTTP et un .htaccess serait ignoré par Nginx.
set('shared_dirs', ['web/app/uploads', 'web/app/languages', 'web/app/sessions', 'storage/logs']);

set('shared_files', ['web/.htaccess', 'auth.json', '.env']);

set('writable_dirs', ['storage/logs']);

set('writable_mode', 'chmod');
set('writable_recursive', true);

set('bin/composer', function () {
    run('cd {{release_path}} && curl -sS https://getcomposer.org/installer | {{bin/php}}');
    $composer = '{{bin/php}} {{release_path}}/composer.phar';
    return $composer;
});

// Hosts
import('.inventory.yml');

// Task to reset the W3 Total Cache plugin
task('reset:cache', static function (): void {
    within('{{release_or_current_path}}', function () {
        if (!test('{{bin/wp}} core is-installed 2>/dev/null')) {
            warning('WordPress n\'est pas installé dans le répertoire actuel.');
        } else {
            if (!test('{{bin/wp}} plugin is-installed w3-total-cache && {{bin/wp}} plugin is-active w3-total-cache')) {
                warning('W3 Total Cache is not installed or active.');
            } else {
                // If installed and active, trigger the cache flush_all command
                run('{{bin/wp}} w3-total-cache flush all');
                info('W3 Total Cache cleared successfully!');
            }
        }
    });
});

task('install:theme', function () {
    run('cd {{release_or_current_path}}/web/app/themes/adeliom && {{bin/composer}} install');
});

task('cache:icons', static function (): void {
    within('{{release_or_current_path}}', function () {
        run('{{bin/wp}} acorn icons:cache');
        info('✅ Les icones Blade ont été mis en cache avec succès!');
    });
});

option('command', null, \Symfony\Component\Console\Input\InputOption::VALUE_OPTIONAL, 'Command arguments if required');

task('wp-cli', function () {
    $wpCliCommand = input()->getOption('command');

    while (empty($wpCliCommand)) {
        $wpCliCommand = ask('Quelle commande lancer sur l’environnement {{stage}} ?');
    }

    info('Téléchargement de WP-CLI');
    run('cd {{release_or_current_path}}/web && curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar');

    info('Lancement de la commande WP-CLI : ' . $wpCliCommand);
    // Sortie en temps réel (utile pour les commandes longues type `media regenerate`)
    // et timeout désactivé (le défaut de 300s tuerait ces mêmes commandes).
    run('cd {{release_or_current_path}}/web && {{bin/php}} wp-cli.phar ' . $wpCliCommand, timeout: 0, forceOutput: true);

    info('Suppression de WP-CLI');
    run('cd {{release_or_current_path}}/web && rm wp-cli.phar');
});

task('acorn', function () {
    $acornCommand = input()->getOption('command');

    while (empty($acornCommand)) {
        $acornCommand = ask('Quelle commande lancer sur l’environnement {{stage}} ?');
    }

    info('Téléchargement de WP-CLI');
    run('cd {{release_or_current_path}}/web && curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar');

    info('Lancement de la commande Acorn : ' . $acornCommand);
    // Sortie en temps réel et timeout désactivé (cf. tâche wp-cli) : indispensable
    // pour les commandes longues (import Apimo, régénération de médias...).
    run('cd {{release_or_current_path}}/web && {{bin/php}} wp-cli.phar acorn ' . $acornCommand, timeout: 0, forceOutput: true);

    info('Suppression de WP-CLI');
    run('cd {{release_or_current_path}}/web && rm wp-cli.phar');
});

fail('wp-cli', function () {
    info('Suppression de WP-CLI');
    run('cd {{release_or_current_path}}/web && rm wp-cli.phar');
});

fail('acorn', function () {
    info('Suppression de WP-CLI');
    run('cd {{release_or_current_path}}/web && rm wp-cli.phar');
});

// Define deployment flow
before('deploy:vendors', 'deploy:shared');
after('deploy:update_code', 'deploy:vendors');
after('deploy:vendors', 'install:theme');
after('deploy:symlink', 'reset:cache');
after('reset:cache', 'cache:icons');
after('deploy:failed', 'deploy:unlock');
