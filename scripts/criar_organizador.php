<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
if (PHP_SAPI !== 'cli') {
    exit("Execute este arquivo pelo terminal.\n");
}
$pdo = conectarBanco();
$nome = trim((string) readline('Nome do organizador: '));
$email = strtolower(trim((string) readline('E-mail: ')));
$senha = (string) readline('Senha (mínimo 8 caracteres): ');
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 8) {
    exit("Dados inválidos. Confira nome, e-mail e senha.\n");
}
$stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (?, ?, ?, 'organizador')");
$stmt->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
echo "Conta de organizador criada. Apague ou mantenha este script apenas em ambiente local controlado.\n";
