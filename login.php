<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$pdo = db();
$erro = '';

$pdo->exec('CREATE TABLE IF NOT EXISTS tentativas_login_admin (ip VARCHAR(45) PRIMARY KEY, tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0, bloqueado_ate DATETIME NULL, atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB');

function loginBloqueado(PDO $pdo, string $ip): bool
{
    $pdo->prepare('UPDATE tentativas_login_admin SET tentativas = 0, bloqueado_ate = NULL WHERE ip = ? AND bloqueado_ate IS NOT NULL AND bloqueado_ate <= NOW()')->execute([$ip]);
    $consulta = $pdo->prepare('SELECT bloqueado_ate FROM tentativas_login_admin WHERE ip = ?');
    $consulta->execute([$ip]);
    $bloqueadoAte = $consulta->fetchColumn();
    return is_string($bloqueadoAte) && $bloqueadoAte !== '';
}

function registrarFalhaLogin(PDO $pdo, string $ip): void
{
    $sql = 'INSERT INTO tentativas_login_admin (ip, tentativas, bloqueado_ate) VALUES (?, 1, NULL)
            ON DUPLICATE KEY UPDATE tentativas = tentativas + 1,
            bloqueado_ate = IF(tentativas + 1 >= 5, DATE_ADD(NOW(), INTERVAL 15 MINUTE), bloqueado_ate)';
    $pdo->prepare($sql)->execute([$ip]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = adminClientIp();

    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Atualize a página e tente novamente.';
    } elseif (loginBloqueado($pdo, $ip)) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos antes de tentar de novo.';
    } else {
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $senha = (string) ($_POST['senha'] ?? '');
        $stmt = $pdo->prepare('SELECT id, nome, senha_hash FROM usuarios_admin WHERE email = ? LIMIT 1');
        $stmt->execute([$email ?: '']);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($senha, $admin['senha_hash'])) {
            registrarFalhaLogin($pdo, $ip);
            $erro = 'E-mail ou senha inválidos.';
        } else {
            $pdo->prepare('DELETE FROM tentativas_login_admin WHERE ip = ?')->execute([$ip]);

            if (password_needs_rehash($admin['senha_hash'], PASSWORD_DEFAULT)) {
                $novoHash = password_hash($senha, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE usuarios_admin SET senha_hash = ? WHERE id = ?')->execute([$novoHash, $admin['id']]);
            }

            session_regenerate_id(true);
            unset($_SESSION['csrf']);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_nome'] = $admin['nome'];
            $_SESSION['login_started'] = time();
            $_SESSION['last_activity'] = time();
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/setup.css">
</head>
<body>
<main class="setup-page">
    <div class="setup-light setup-light--pink"></div>
    <div class="setup-light setup-light--blue"></div>
    <section class="setup-card" data-setup-card>
        <header class="setup-brand"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><div><strong>Euriany Admin</strong><span>Painel administrativo</span></div></header>
        <p class="setup-eyebrow">Acesso seguro</p>
        <h1>Bem-vindo de volta.</h1>
        <p class="setup-copy">Entre para administrar os conteúdos do site.</p>
        <?php if ($erro): ?><p class="setup-error"><?= e($erro); ?></p><?php endif; ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><label for="email">E-mail</label><input id="email" type="email" name="email" autocomplete="email" required autofocus><label for="senha">Senha</label><input id="senha" type="password" name="senha" autocomplete="current-password" required><button type="submit">Entrar no painel <span>↗</span></button></form>
        <footer>Euriany Campos · Estética Automotiva</footer>
    </section>
</main>
<script src="assets/js/setup.js" defer></script>
</body>
</html>
