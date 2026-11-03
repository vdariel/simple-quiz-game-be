<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require '/var/www/html/vendor/autoload.php';

$environmentFile = $argv[1] ?? null;
$outputDirectory = $argv[2] ?? null;

if ($environmentFile === null || $outputDirectory === null) {
    fwrite(STDERR, "Usage: export-runtime-secrets <environment-file> <output-directory>\n");
    exit(1);
}

$contents = file_get_contents($environmentFile);

if ($contents === false) {
    fwrite(STDERR, "Unable to read the decrypted environment file.\n");
    exit(1);
}

$environment = Dotenv::parse($contents);

$secretFiles = [
    'DB_DATABASE' => 'postgres-database',
    'DB_PASSWORD' => 'postgres-password',
    'DB_USERNAME' => 'postgres-username',
    'REDIS_PASSWORD' => 'redis-password',
];

foreach ($secretFiles as $variable => $filename) {
    $value = $environment[$variable] ?? null;

    if (! is_string($value) || $value === '') {
        fwrite(STDERR, "The {$variable} value is required.\n");
        exit(1);
    }

    if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
        fwrite(STDERR, "The {$variable} value may not contain control characters.\n");
        exit(1);
    }

    $path = $outputDirectory.'/'.$filename;

    if (file_put_contents($path, $value, LOCK_EX) === false) {
        fwrite(STDERR, "Unable to write the {$filename} runtime secret.\n");
        exit(1);
    }

    chmod($path, 0444);
}

$redisPassword = $environment['REDIS_PASSWORD'];
$encodedRedisPassword = json_encode(
    $redisPassword,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
);
$redisConfiguration = <<<CONFIG
bind * -::*
protected-mode yes
port 6379
dir /data
appendonly yes
requirepass {$encodedRedisPassword}
CONFIG;

$redisConfigurationPath = $outputDirectory.'/redis.conf';

if (file_put_contents($redisConfigurationPath, $redisConfiguration, LOCK_EX) === false) {
    fwrite(STDERR, "Unable to write the Redis configuration.\n");
    exit(1);
}

chmod($redisConfigurationPath, 0444);
