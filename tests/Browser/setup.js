import { execFileSync } from 'node:child_process';

// Fresh demo data in the browser database before every run.
export default function setup() {
    const php = process.env.PHP_BINARY ?? 'php';
    const env = { ...process.env, DB_DATABASE: 'dinein_test_browser', APP_ENV: 'local', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array' };
    execFileSync(php, ['-r', `
        $env = parse_ini_file('.env', false, INI_SCANNER_RAW);
        $pdo = new PDO('mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? '3306'), $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '');
        $pdo->exec('create database if not exists dinein_test_browser character set utf8mb4 collate utf8mb4_0900_ai_ci');
    `], { env, stdio: 'inherit' });
    execFileSync(php, ['artisan', 'migrate:fresh', '--seed', '--seeder=DemoSeeder', '--force'], { env, stdio: 'inherit' });
}
