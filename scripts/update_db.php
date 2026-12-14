<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
chdir($root);

if (!is_file($root . '/config/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found. Copy config/config.php.example first.\n");
    exit(1);
}

require_once $root . '/config/config.php';

// Locate psql executable (PATH or standard Windows PostgreSQL install folders)
$psql = trim((string)shell_exec('where psql 2>NUL'));
if ($psql !== '') {
    $psql = preg_split('/\R/', $psql)[0];
} else {
    $matches = glob('C:\\Program Files\\PostgreSQL\\*\\bin\\psql.exe') ?: [];
    rsort($matches);
    $psql = $matches[0] ?? '';
}

if ($psql === '' || !is_file($psql)) {
    fwrite(STDERR, "ERROR: psql.exe not found. Make sure PostgreSQL is installed.\n");
    exit(1);
}

$host = DB_HOST === 'localhost' ? '127.0.0.1' : explode(',', DB_HOST)[0];
$port = explode(',', (string)DB_PORT)[0];

$env = getenv();
$env['PGPASSWORD'] = DB_PASS;

$runSql = static function (string $file) use ($psql, $host, $port, $env, $root): void {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        echo "Skipping missing file: $file\n";
        return;
    }
    echo "Running $file...\n";
    $cmd = sprintf(
        '%s -v ON_ERROR_STOP=1 -h %s -p %s -U %s -d %s -f %s',
        escapeshellarg($psql),
        escapeshellarg($host),
        escapeshellarg($port),
        escapeshellarg(DB_USER),
        escapeshellarg(DB_NAME),
        escapeshellarg($path)
    );
    $proc = proc_open($cmd, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root, $env);
    $code = proc_close($proc);
    if ($code !== 0) {
        fwrite(STDERR, "\nFAILED on $file (exit code $code).\n");
        exit($code);
    }
};

$pdo = db();
$hasCoreTables = (bool)$pdo->query(
    "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'students'"
)->fetchColumn();

if (!$hasCoreTables) {
    echo "Fresh database detected. Loading base schema (database.sql)...\n";
    $runSql('database.sql');
}

$scripts = [
    'migrations.sql',
    'sql/update_status_workflow.sql',
    'sql/update_send_update.sql',
    'sql/feature_updates_2026.sql',
    'sql/triggers.sql',
    'sql/functions.sql',
    'sql/procedures.sql',
    'sql/indexes_and_benchmarks.sql',
    'sql/roles.sql',
];

foreach ($scripts as $file) {
    $runSql($file);
}

$logCount = (int)$pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();
if ($logCount < 1000000) {
    echo "Seeding 1,000,000+ records (sql/seed_1m.sql)... this may take ~30-60s...\n";
    $runSql('sql/seed_1m.sql');
} else {
    echo "1M+ records already present ($logCount activity_log rows). Skipping seed_1m.sql.\n";
}

echo "\nDatabase update complete!\n";
