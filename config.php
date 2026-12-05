<?php
// Ajuste os dados de conexão de acordo com a instalação local do MySQL.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'eventos_escolares';
const DB_USER = 'root';
const DB_PASS = '';

function conectarBanco(): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
