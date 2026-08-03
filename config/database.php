<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = 'sql301.infinityfree.com';
$database = 'if0_42568005_euriany';
$user = 'if0_42568005';
$password = 'COLE_AQUI_A_SENHA_QUE_VOCE_CRIOU';

    if ($password === false) {
        $password = '';
    }

    $connection = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $connection;
}
