<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
    $senha = (string) ($_POST['senha'] ?? '');

    $stmt = db()->prepare('SELECT id, nome, senha_hash FROM usuarios_admin WHERE email = ? LIMIT 1');
    $stmt->execute([$email ?: '']);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($senha, $admin['senha_hash'])) {
        $erro = 'E-mail ou senha inválidos.';
    } else {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_nome'] = $admin['nome'];
        header('Location: index.php');
        exit;
    }
}
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Entrar | Euriany Admin</title><link rel="stylesheet" href="assets/css/setup.css"></head><body><main class="setup-page"><div class="setup-light setup-light--pink"></div><div class="setup-light setup-light--blue"></div><section class="setup-card" data-setup-card><header class="setup-brand"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><div><strong>Euriany Admin</strong><span>Painel administrativo</span></div></header><p class="setup-eyebrow">Acesso seguro</p><h1>Bem-vindo de volta.</h1><p class="setup-copy">Entre para administrar os conteúdos do site.</p><?php if($erro): ?><p class="setup-error"><?=htmlspecialchars($erro,ENT_QUOTES,'UTF-8')?></p><?php endif; ?><form method="post"><label for="email">E-mail</label><input id="email" type="email" name="email" autocomplete="email" required autofocus><label for="senha">Senha</label><input id="senha" type="password" name="senha" autocomplete="current-password" required><button type="submit">Entrar no painel <span>↗</span></button></form><footer>Euriany Campos · Estética Automotiva</footer></section></main><script src="assets/js/setup.js" defer></script></body></html>
