<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$mensagem = '';
$erro = '';

$consulta = $pdo->prepare('SELECT id, nome, email, senha_hash FROM usuarios_admin WHERE id = ?');
$consulta->execute([$adminId]);
$admin = $consulta->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } elseif (($_POST['acao'] ?? '') === 'perfil') {
        $nome = trim((string) ($_POST['nome'] ?? ''));

        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 100) {
            $erro = 'Informe um nome entre 2 e 100 caracteres.';
        } else {
            $pdo->prepare('UPDATE usuarios_admin SET nome = ? WHERE id = ?')->execute([$nome, $adminId]);
            $_SESSION['admin_nome'] = $nome;
            $admin['nome'] = $nome;
            $mensagem = 'Nome atualizado com sucesso.';
        }
    } elseif (($_POST['acao'] ?? '') === 'senha') {
        $senhaAtual = (string) ($_POST['senha_atual'] ?? '');
        $novaSenha = (string) ($_POST['nova_senha'] ?? '');
        $confirmacao = (string) ($_POST['confirmar_senha'] ?? '');

        if (!password_verify($senhaAtual, $admin['senha_hash'])) {
            $erro = 'A senha atual não confere.';
        } elseif (strlen($novaSenha) < 8) {
            $erro = 'A nova senha precisa ter pelo menos 8 caracteres.';
        } elseif (!hash_equals($novaSenha, $confirmacao)) {
            $erro = 'A confirmação da nova senha não confere.';
        } else {
            $hash = password_hash($novaSenha, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE usuarios_admin SET senha_hash = ? WHERE id = ?')->execute([$hash, $adminId]);
            $admin['senha_hash'] = $hash;
            $mensagem = 'Senha atualizada com segurança.';
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Configurações | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <style>.settings-main{max-width:940px}.settings-intro{margin:32px 0 20px;padding:34px;border-radius:24px;background:linear-gradient(115deg,#fff2f5,#f8f7fc 55%,#eff7ff)}.settings-intro h2{margin:10px 0 0;font-size:clamp(31px,5vw,48px);letter-spacing:-1.8px;line-height:.98}.settings-intro h2 span{color:transparent;background:var(--grad);background-clip:text}.settings-intro p{max-width:560px;color:var(--muted);line-height:1.65}.settings-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.settings-card{padding:27px;border:1px solid var(--line);border-radius:19px;background:#fff}.settings-card h3{margin:8px 0 19px;font-size:22px}.settings-form{display:grid;gap:14px}.settings-form label{display:grid;gap:7px;font-size:12px;font-weight:800}.settings-form input{padding:12px 13px;border:1px solid #ded7e1;border-radius:10px;outline:0;font:14px Inter,Arial,sans-serif}.settings-form input:focus{border-color:#b58ae8;box-shadow:0 0 0 3px #b58ae824}.save-button{justify-self:start;border:0;border-radius:999px;padding:13px 18px;background:#1b171e;color:#fff;font-weight:800;cursor:pointer}.notice{margin:20px 0;padding:13px 15px;border-radius:12px;font-weight:700}.success{color:#315d48;background:#ebf8f0}.error{color:#982f45;background:#fff0f2}@media(max-width:700px){.settings-grid{grid-template-columns:1fr}.settings-intro,.settings-card{padding:26px 20px}}</style>
</head>
<body>
<div class="admin-shell"><aside class="admin-sidebar"><a class="admin-brand" href="index.php"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><span>Euriany<br><small>Admin</small></span></a><nav><a href="index.php">Visão geral</a><a href="servicos.php">Serviços</a><a href="galeria.php">Galeria</a><a class="active" href="configuracoes.php">Configurações</a></nav><a class="logout" href="logout.php">Sair do painel</a></aside><main class="admin-main settings-main"><header class="admin-header"><div><p class="eyebrow">SEGURANÇA E PERFIL</p><h1>Configurações.</h1></div><div class="admin-user">EC</div></header><?php if ($mensagem): ?><p class="notice success"><?= e($mensagem); ?></p><?php endif; ?><?php if ($erro): ?><p class="notice error"><?= e($erro); ?></p><?php endif; ?><section class="settings-intro reveal"><p class="eyebrow">SEU ACESSO</p><h2>Controle o painel<br><span>com segurança.</span></h2><p>Mantenha o nome e a senha atualizados, especialmente antes de publicar o sistema online.</p></section><section class="settings-grid reveal"><article class="settings-card"><p class="eyebrow">PERFIL</p><h3>Dados do administrador</h3><form class="settings-form" method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="perfil"><label>Nome<input name="nome" required maxlength="100" value="<?= e($admin['nome']); ?>"></label><label>E-mail<input value="<?= e($admin['email']); ?>" disabled></label><button class="save-button" type="submit">Salvar nome ↗</button></form></article><article class="settings-card"><p class="eyebrow">SENHA</p><h3>Trocar senha</h3><form class="settings-form" method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="senha"><label>Senha atual<input type="password" name="senha_atual" required autocomplete="current-password"></label><label>Nova senha<input type="password" name="nova_senha" required minlength="8" autocomplete="new-password"></label><label>Confirmar nova senha<input type="password" name="confirmar_senha" required minlength="8" autocomplete="new-password"></label><button class="save-button" type="submit">Atualizar senha ↗</button></form></article></section></main></div><script src="assets/js/dashboard.js" defer></script></body>
</html>
