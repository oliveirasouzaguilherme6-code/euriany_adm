<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$pdo = db();
$erro = '';
$edicao = null;
$portes = ['P', 'M', 'G', 'GG'];

/* Atualização segura: mantém a base compatível com o painel. */
$colunas = $pdo->query('SHOW COLUMNS FROM servicos')->fetchAll(PDO::FETCH_COLUMN);

if (!in_array('tipo_veiculo', $colunas, true)) {
    $pdo->exec("ALTER TABLE servicos ADD COLUMN tipo_veiculo ENUM('carro', 'moto') NOT NULL DEFAULT 'carro' AFTER slug");
}

if (!in_array('detalhes', $colunas, true)) {
    $pdo->exec('ALTER TABLE servicos ADD COLUMN detalhes TEXT NULL AFTER indicacao');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'remover') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if ($id) {
                $pdo->prepare('DELETE FROM servicos WHERE id = ?')->execute([$id]);
            }
            header('Location: servicos.php?mensagem=removido');
            exit;
        }

        if ($acao === 'status') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if ($id) {
                $pdo->prepare('UPDATE servicos SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?')->execute([$id]);
            }
            header('Location: servicos.php?mensagem=status');
            exit;
        }

        if ($acao === 'salvar') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $categoria = trim((string) ($_POST['categoria'] ?? ''));
            $categoriaNome = trim((string) ($_POST['categoria_nome'] ?? ''));
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $indicacao = trim((string) ($_POST['indicacao'] ?? ''));
            $detalhes = trim((string) ($_POST['detalhes'] ?? ''));
            $tipoVeiculo = ($_POST['tipo_veiculo'] ?? 'carro') === 'moto' ? 'moto' : 'carro';
            $ordem = max(0, (int) ($_POST['ordem'] ?? 0));
            $destaque = isset($_POST['destaque']) ? 1 : 0;
            $orcamento = isset($_POST['orcamento']) ? 1 : 0;
            $ativo = isset($_POST['ativo']) ? 1 : 0;

            if ($nome === '' || $categoria === '' || $categoriaNome === '' || $descricao === '') {
                $erro = 'Preencha nome, categoria, título da categoria e descrição.';
            } else {
                $slugBase = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $nome))));
                $slug = trim($slugBase, '-') . '-' . substr(bin2hex(random_bytes(4)), 0, 6);

                if ($id) {
                    $pdo->prepare('UPDATE servicos SET nome = ?, tipo_veiculo = ?, categoria = ?, categoria_nome = ?, descricao = ?, indicacao = ?, detalhes = ?, destaque = ?, orcamento = ?, ativo = ?, ordem = ? WHERE id = ?')
                        ->execute([$nome, $tipoVeiculo, $categoria, $categoriaNome, $descricao, $indicacao ?: null, $detalhes ?: null, $destaque, $orcamento, $ativo, $ordem, $id]);
                    $servicoId = $id;
                } else {
                    $pdo->prepare('INSERT INTO servicos (nome, slug, tipo_veiculo, categoria, categoria_nome, descricao, indicacao, detalhes, destaque, orcamento, ativo, ordem) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$nome, $slug, $tipoVeiculo, $categoria, $categoriaNome, $descricao, $indicacao ?: null, $detalhes ?: null, $destaque, $orcamento, $ativo, $ordem]);
                    $servicoId = (int) $pdo->lastInsertId();
                }

                $pdo->prepare('DELETE FROM servico_precos WHERE servico_id = ?')->execute([$servicoId]);
                $inserirPreco = $pdo->prepare('INSERT INTO servico_precos (servico_id, porte, valor) VALUES (?, ?, ?)');
                foreach ($portes as $porte) {
                    $valor = str_replace(',', '.', trim((string) ($_POST['preco'][$porte] ?? '')));
                    if ($valor !== '' && is_numeric($valor) && (float) $valor >= 0) {
                        $inserirPreco->execute([$servicoId, $porte, $valor]);
                    }
                }

                header('Location: servicos.php?mensagem=salvo');
                exit;
            }
        }
    }
}

if (isset($_GET['editar'])) {
    $id = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
    if ($id) {
        $consulta = $pdo->prepare('SELECT * FROM servicos WHERE id = ?');
        $consulta->execute([$id]);
        $edicao = $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($edicao) {
            $precos = $pdo->prepare('SELECT porte, valor FROM servico_precos WHERE servico_id = ?');
            $precos->execute([$id]);
            $edicao['precos'] = $precos->fetchAll(PDO::FETCH_KEY_PAIR);
        }
    }
}

$servicos = $pdo->query('SELECT s.*, GROUP_CONCAT(CONCAT(p.porte, ": R$ ", FORMAT(p.valor, 2, "pt_BR")) ORDER BY FIELD(p.porte, "P", "M", "G", "GG") SEPARATOR " · ") AS precos FROM servicos s LEFT JOIN servico_precos p ON p.servico_id = s.id GROUP BY s.id ORDER BY s.ativo DESC, s.ordem ASC, s.nome ASC')->fetchAll(PDO::FETCH_ASSOC);
$mensagens = ['salvo' => 'Serviço salvo com sucesso.', 'removido' => 'Serviço removido.', 'status' => 'Visibilidade do serviço atualizada.'];
$mensagem = $mensagens[$_GET['mensagem'] ?? ''] ?? '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Serviços | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/servicos.css">
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="index.php">
            <img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos">
            <span>Euriany<br><small>Admin</small></span>
        </a>
        <nav>
            <a href="index.php">Visão geral</a>
            <a class="active" href="servicos.php">Serviços</a>
            <a href="galeria.php">Galeria</a>
        </nav>
        <a class="logout" href="logout.php">Sair do painel</a>
    </aside>

    <main class="admin-main services-main">
        <header class="admin-header">
            <div>
                <p class="eyebrow">CATÁLOGO DE SERVIÇOS</p>
                <h1>Serviços e valores.</h1>
            </div>
            <a class="soft-button" href="#formulario">+ Novo serviço</a>
        </header>

        <?php if ($mensagem): ?>
            <p class="notice success"><?= e($mensagem); ?></p>
        <?php endif; ?>
        <?php if ($erro): ?>
            <p class="notice error"><?= e($erro); ?></p>
        <?php endif; ?>

        <section class="service-intro reveal">
            <div>
                <p class="eyebrow">CONTROLE COMPLETO</p>
                <h2>Atualize seu catálogo<br><span>sem mexer no site.</span></h2>
            </div>
            <p>Cadastre descrições, preços por porte, destaque e visibilidade. Os dados ficam preparados para serem exibidos na página pública.</p>
        </section>

        <section class="service-grid reveal" aria-label="Serviços cadastrados">
            <?php if (!$servicos): ?>
                <div class="empty-state"><b>Seu catálogo está vazio.</b><span>Cadastre o primeiro serviço no formulário abaixo.</span></div>
            <?php endif; ?>
            <?php foreach ($servicos as $servico): ?>
                <article class="service-card <?= $servico['ativo'] ? '' : 'is-hidden'; ?>">
                    <div class="card-top"><span><?= e($servico['categoria_nome']); ?></span><small><?= $servico['ativo'] ? 'Publicado' : 'Oculto'; ?></small></div>
                    <h3><?= e($servico['nome']); ?></h3>
                    <p><?= e($servico['descricao']); ?></p>
                    <div class="price-line"><?= e($servico['precos'] ?: 'Valores sob consulta'); ?></div>
                    <div class="card-actions">
                        <a href="servicos.php?editar=<?= (int) $servico['id']; ?>#formulario">Editar</a>
                        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int) $servico['id']; ?>"><button type="submit"><?= $servico['ativo'] ? 'Ocultar' : 'Publicar'; ?></button></form>
                        <form method="post" data-delete-form><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="remover"><input type="hidden" name="id" value="<?= (int) $servico['id']; ?>"><button class="delete" type="submit">Excluir</button></form>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <section id="formulario" class="service-form-wrap reveal">
            <div class="form-title"><p class="eyebrow"><?= $edicao ? 'EDITANDO SERVIÇO' : 'NOVO SERVIÇO'; ?></p><h2><?= $edicao ? 'Ajuste os detalhes.' : 'Adicione ao catálogo.'; ?></h2></div>
            <form class="service-form" method="post">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>">
                <input type="hidden" name="acao" value="salvar">
                <input type="hidden" name="id" value="<?= (int) ($edicao['id'] ?? 0); ?>">
                <label>Nome do serviço<input name="nome" required value="<?= e($edicao['nome'] ?? ''); ?>" placeholder="Ex.: Lavagem detalhada"></label>
                <label>Tipo de veículo<select name="tipo_veiculo"><option value="carro" <?= ($edicao['tipo_veiculo'] ?? 'carro') === 'carro' ? 'selected' : ''; ?>>Carro</option><option value="moto" <?= ($edicao['tipo_veiculo'] ?? '') === 'moto' ? 'selected' : ''; ?>>Moto</option></select></label>
                <label>Ordem de exibição<input type="number" name="ordem" min="0" value="<?= (int) ($edicao['ordem'] ?? 0); ?>"><small>Menor número aparece primeiro.</small></label>
                <label>Identificador da categoria<input name="categoria" required value="<?= e($edicao['categoria'] ?? 'limpeza'); ?>" placeholder="Ex.: limpeza"></label>
                <label>Título da categoria<input name="categoria_nome" required value="<?= e($edicao['categoria_nome'] ?? 'Limpeza'); ?>" placeholder="Ex.: Limpeza"></label>
                <label class="full">Descrição<textarea name="descricao" required rows="4" placeholder="Explique o que está incluso no serviço."><?= e($edicao['descricao'] ?? ''); ?></textarea></label>
                <label class="full">Indicação <small>(opcional)</small><input name="indicacao" value="<?= e($edicao['indicacao'] ?? ''); ?>" placeholder="Ex.: Ideal para manutenção periódica."></label>
                <label class="full">O que está incluso <small>(um item por linha)</small><textarea name="detalhes" rows="5" placeholder="Ex.: Limpeza de rodas e pneus&#10;Secagem com microfibra"><?= e($edicao['detalhes'] ?? ''); ?></textarea></label>
                <div class="prices full"><span>Valores por porte</span><div><?php foreach ($portes as $porte): ?><label><?= $porte ?><input name="preco[<?= $porte; ?>]" inputmode="decimal" placeholder="0,00" value="<?= e(isset($edicao['precos'][$porte]) ? number_format((float) $edicao['precos'][$porte], 2, ',', '') : ''); ?>"></label><?php endforeach; ?></div></div>
                <div class="checks full"><label><input type="checkbox" name="ativo" <?= !isset($edicao) || !empty($edicao['ativo']) ? 'checked' : ''; ?>> Publicar no catálogo</label><label><input type="checkbox" name="destaque" <?= !empty($edicao['destaque']) ? 'checked' : ''; ?>> Marcar como destaque</label><label><input type="checkbox" name="orcamento" <?= !empty($edicao['orcamento']) ? 'checked' : ''; ?>> Exibir “sob orçamento”</label></div>
                <div class="form-buttons full"><button class="primary-button" type="submit"><?= $edicao ? 'Salvar alterações' : 'Cadastrar serviço'; ?> ↗</button><?php if ($edicao): ?><a href="servicos.php#formulario">Cancelar edição</a><?php endif; ?></div>
            </form>
        </section>
    </main>
</div>
<script src="assets/js/dashboard.js" defer></script>
<script src="assets/js/servicos.js" defer></script>
</body>
</html>
