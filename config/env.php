<?php

function load_app_environment()
{
    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';

    if (!is_file($envFile) || !is_readable($envFile)) {
        throw new RuntimeException('The application .env file is missing or unreadable.');
    }

    $variables = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if ($variables === false) {
        throw new RuntimeException('The application .env file could not be parsed.');
    }

    foreach ($variables as $name => $value) {
        if (getenv($name) === false) {
            putenv($name . '=' . $value);
        }
    }
}

function app_env($name)
{
    $value = getenv($name);
    if ($value === false) {
        throw new RuntimeException('Required environment variable is missing: ' . $name);
    }

    return $value;
}

load_app_environment();
