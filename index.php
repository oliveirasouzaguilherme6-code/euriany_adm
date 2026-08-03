<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$pdo = db();
$totais = [
    'servicos' => (int) $pdo->query('SELECT COUNT(*) FROM servicos WHERE ativo = 1')->fetchColumn(),
    'galeria' => (int) $pdo->query('SELECT COUNT(*) FROM galeria WHERE ativo = 1')->fetchColumn(),
    'destaques' => (int) $pdo->query('SELECT COUNT(*) FROM servicos WHERE destaque = 1 AND ativo = 1')->fetchColumn(),
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Painel | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="index.php"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><span>Euriany<br><small>Admin</small></span></a>
        <nav><a class="active" href="index.php">Visão geral</a><a href="servicos.php">Serviços</a><a href="galeria.php">Galeria</a><a href="configuracoes.php">Configurações</a></nav>
        <a class="logout" href="logout.php">Sair do painel</a>
    </aside>
    <main class="admin-main">
        <header class="admin-header"><div><p class="eyebrow">PAINEL ADMINISTRATIVO</p><h1>Olá, <?= e($_SESSION['admin_nome'] ?? ''); ?>.</h1></div><div class="admin-user">EC</div></header>
        <section class="admin-hero reveal"><p>Visão geral</p><h2>Cuide do seu site<br><span>em cada detalhe.</span></h2><a href="servicos.php">Gerenciar serviços <b>↗</b></a></section>
        <section class="metrics"><article class="metric reveal"><small>Serviços ativos</small><strong><?= $totais['servicos']; ?></strong><span>Catálogo público</span></article><article class="metric reveal"><small>Galeria publicada</small><strong><?= $totais['galeria']; ?></strong><span>Trabalhos visíveis</span></article><article class="metric reveal"><small>Em destaque</small><strong><?= $totais['destaques']; ?></strong><span>Serviços principais</span></article></section>
        <section class="admin-actions reveal"><div><p class="eyebrow">ATUALIZAÇÕES RÁPIDAS</p><h3>O que você quer fazer?</h3></div><div class="action-links"><a href="servicos.php"><b>+</b><span><strong>Novo serviço</strong><small>Valores, descrição e ordem</small></span><i>↗</i></a><a href="galeria.php"><b>+</b><span><strong>Nova imagem</strong><small>Galeria de resultados</small></span><i>↗</i></a></div></section>
    </main>
</div>
<script src="assets/js/dashboard.js" defer></script>
</body>
</html>
