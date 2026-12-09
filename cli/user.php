<?php

declare(strict_types=1);

/**
 * Manage dashboard users from the command line.
 *
 *   php cli/user.php create "Rahul Vivaan" you@example.com   create a user (prompts for a password)
 *   php cli/user.php reset-password you@example.com           set a new password (prompts)
 *   php cli/user.php list                                      list users
 *
 * Set CLICKTRACK_PASSWORD to skip the prompt (useful in scripts).
 */

use Clicktrack\Bootstrap;
use Clicktrack\Database;
use Clicktrack\Repositories\UserRepository;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
Bootstrap::boot(false);
Database::ensureSchema();

$users = new UserRepository();
$command = $argv[1] ?? 'help';
$minLength = (int) config('security.min_password_length', 10);

$askPassword = static function () use ($minLength): string {
    $password = (string) getenv('CLICKTRACK_PASSWORD');
    if ($password === '') {
        fwrite(STDOUT, "New password (min {$minLength} characters): ");
        if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) @shell_exec('stty -echo');
        $password = trim((string) fgets(STDIN));
        if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) @shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    if (strlen($password) < $minLength) {
        fwrite(STDERR, "Password must be at least {$minLength} characters.\n");
        exit(1);
    }
    return $password;
};

switch ($command) {
    case 'create':
        $name = trim((string) ($argv[2] ?? ''));
        $email = strtolower(trim((string) ($argv[3] ?? '')));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fwrite(STDERR, "Usage: php cli/user.php create \"Full Name\" email@example.com\n");
            exit(1);
        }
        if ($users->findByEmail($email)) {
            fwrite(STDERR, "A user with that email already exists.\n");
            exit(1);
        }
        $users->create($name, $email, $askPassword());
        fwrite(STDOUT, "Created user {$email}.\n");
        break;

    case 'reset-password':
        $email = strtolower(trim((string) ($argv[2] ?? '')));
        $user = $users->findByEmail($email);
        if (!$user) {
            fwrite(STDERR, "No user found with email {$email}.\n");
            exit(1);
        }
        $users->updatePassword((int) $user['id'], $askPassword());
        fwrite(STDOUT, "Password updated for {$email}.\n");
        break;

    case 'list':
        foreach (Database::connection()->query('SELECT id, name, email, last_login_at FROM users ORDER BY id') as $row) {
            fwrite(STDOUT, sprintf("#%d  %-24s %-32s last login: %s\n", $row['id'], $row['name'], $row['email'], $row['last_login_at'] ?? 'never'));
        }
        break;

    default:
        fwrite(STDOUT, "Commands: create \"Name\" email | reset-password email | list\n");
}
