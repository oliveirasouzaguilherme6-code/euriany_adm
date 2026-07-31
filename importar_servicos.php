<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$pdo = db();
$mensagem = '';
$erro = '';

$pdo->exec('CREATE TABLE IF NOT EXISTS configuracoes_admin (chave VARCHAR(100) PRIMARY KEY, valor VARCHAR(255) NOT NULL) ENGINE=InnoDB');

$colunas = $pdo->query('SHOW COLUMNS FROM servicos')->fetchAll(PDO::FETCH_COLUMN);

if (!in_array('tipo_veiculo', $colunas, true)) {
    $pdo->exec("ALTER TABLE servicos ADD COLUMN tipo_veiculo ENUM('carro', 'moto') NOT NULL DEFAULT 'carro' AFTER slug");
}

if (!in_array('detalhes', $colunas, true)) {
    $pdo->exec('ALTER TABLE servicos ADD COLUMN detalhes TEXT NULL AFTER indicacao');
}

function carregarCatalogoAtual(string $arquivo): array
{
    ob_start();
    require $arquivo;
    ob_end_clean();

    return [
        'carro' => $servicosCarros ?? [],
        'moto' => $servicosMotos ?? [],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $arquivoCatalogo = dirname(__DIR__) . '/euriany/pages/servicos.php';

        if (!is_file($arquivoCatalogo)) {
            $erro = 'Não encontrei o arquivo pages/servicos.php do site público.';
        } else {
            try {
                $catalogo = carregarCatalogoAtual($arquivoCatalogo);
                $inserirServico = $pdo->prepare('INSERT INTO servicos (nome, slug, tipo_veiculo, categoria, categoria_nome, descricao, indicacao, detalhes, destaque, orcamento, ativo, ordem) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)');
                $inserirPreco = $pdo->prepare('INSERT INTO servico_precos (servico_id, porte, valor) VALUES (?, ?, ?)');
                $buscarServico = $pdo->prepare('SELECT id FROM servicos WHERE slug = ? LIMIT 1');
                $ordem = 0;
                $importados = 0;
                $ignorados = 0;

                $pdo->beginTransaction();

                foreach ($catalogo as $tipoVeiculo => $servicos) {
                    foreach ($servicos as $servico) {
                        $ordem++;
                        $buscarServico->execute([$servico['slug']]);

                        if ($buscarServico->fetchColumn()) {
                            $ignorados++;
                            continue;
                        }

                        $detalhes = $servico['inclui'] ?? $servico['beneficios'] ?? [];
                        $inserirServico->execute([
                            $servico['nome'],
                            $servico['slug'],
                            $tipoVeiculo,
                            $servico['categoria'],
                            $servico['categoria_nome'],
                            $servico['descricao'],
                            $servico['indicacao'] ?? null,
                            $detalhes ? implode("\n", $detalhes) : null,
                            !empty($servico['destaque']) ? 1 : 0,
                            !empty($servico['orcamento']) ? 1 : 0,
                            $ordem,
                        ]);

                        $servicoId = (int) $pdo->lastInsertId();

                        foreach (($servico['precos'] ?? []) as $porte => $valor) {
                            if (in_array($porte, ['P', 'M', 'G', 'GG'], true)) {
                                $inserirPreco->execute([$servicoId, $porte, $valor]);
                            }
                        }

                        $importados++;
                    }
                }

                $pdo->commit();
                $pdo->prepare('REPLACE INTO configuracoes_admin (chave, valor) VALUES (?, ?)')->execute(['servicos_importados', '1']);
                $mensagem = $importados . ' serviço(s) importado(s). ' . $ignorados . ' já existiam e foram mantidos.';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $erro = 'Não foi possível importar os serviços. Nenhum dado foi salvo.';
            }
        }
    }
}

$quantidade = (int) $pdo->query('SELECT COUNT(*) FROM servicos')->fetchColumn();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Importar catálogo | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <style>
        .import-main { max-width: 850px; }
        .import-card { margin-top: 38px; padding: 38px; border: 1px solid var(--line); border-radius: 24px; background: #fff; }
        .import-card h2 { margin: 10px 0 13px; font-size: clamp(30px, 5vw, 47px); letter-spacing: -1.8px; line-height: .98; }
        .import-card h2 span { color: transparent; background: var(--grad); background-clip: text; }
        .import-card p { max-width: 580px; color: var(--muted); line-height: 1.65; }
        .import-info { margin: 25px 0; padding: 16px; border-radius: 13px; background: #faf8fc; color: #51465a; }
        .import-button { border: 0; border-radius: 999px; padding: 14px 21px; background: #1b171e; color: #fff; font-weight: 800; cursor: pointer; }
        .import-button:disabled { opacity: .5; cursor: not-allowed; }
        .notice { margin-top: 20px; padding: 13px 15px; border-radius: 12px; font-weight: 700; }
        .success { color: #315d48; background: #ebf8f0; }.error { color: #982f45; background: #fff0f2; }
        @media (max-width: 600px) { .import-card { padding: 27px 21px; } }
    </style>
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="index.php"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><span>Euriany<br><small>Admin</small></span></a>
        <nav><a href="index.php">Visão geral</a><a class="active" href="servicos.php">Serviços</a><a href="galeria.php">Galeria</a></nav>
        <a class="logout" href="logout.php">Sair do painel</a>
    </aside>
    <main class="admin-main import-main">
        <header class="admin-header"><div><p class="eyebrow">CONFIGURAÇÃO ÚNICA</p><h1>Importar catálogo.</h1></div><a class="soft-button" href="servicos.php">Voltar</a></header>
        <?php if ($mensagem): ?><p class="notice success"><?= e($mensagem); ?></p><?php endif; ?>
        <?php if ($erro): ?><p class="notice error"><?= e($erro); ?></p><?php endif; ?>
        <section class="import-card reveal">
            <p class="eyebrow">SERVIÇOS JÁ CRIADOS</p>
            <h2>Leve o catálogo atual<br><span>para o painel.</span></h2>
            <p>Esta ação lê os serviços de carros e motos que já estão no site, preserva os valores e permite editar tudo no dashboard a partir de agora.</p>
            <div class="import-info"><strong><?= $quantidade; ?></strong> serviço(s) no banco de dados. Os que já estiverem cadastrados serão mantidos.</div>
            <form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><button class="import-button" type="submit">Importar catálogo atual ↗</button></form>
        </section>
    </main>
</div>
<script src="assets/js/dashboard.js" defer></script>
</body>
</html>
