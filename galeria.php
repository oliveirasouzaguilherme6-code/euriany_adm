<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$pdo = db();
$erro = '';
$edicao = null;
$pastaUpload = dirname(__DIR__) . '/euriany/assets/img/galeria';
$urlPublica = '../euriany/assets/img/galeria/';

function slugGaleria(string $titulo): string
{
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT', $titulo);
    $texto = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $texto));
    return trim($texto, '-') ?: 'trabalho';
}

function apagarImagemGaleria(string $caminho): void
{
    if (!str_starts_with($caminho, 'assets/img/galeria/')) {
        return;
    }

    $arquivo = dirname(__DIR__) . '/euriany/' . ltrim($caminho, '/');
    if (is_file($arquivo)) {
        unlink($arquivo);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $acao = $_POST['acao'] ?? '';
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;

        if ($acao === 'remover' && $id) {
            $buscar = $pdo->prepare('SELECT imagem FROM galeria WHERE id = ?');
            $buscar->execute([$id]);
            $imagem = $buscar->fetchColumn();
            $pdo->prepare('DELETE FROM galeria WHERE id = ?')->execute([$id]);
            if (is_string($imagem)) {
                apagarImagemGaleria($imagem);
            }
            header('Location: galeria.php?mensagem=removido');
            exit;
        }

        if ($acao === 'status' && $id) {
            $pdo->prepare('UPDATE galeria SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?')->execute([$id]);
            header('Location: galeria.php?mensagem=status');
            exit;
        }

        if ($acao === 'salvar') {
            $titulo = trim((string) ($_POST['titulo'] ?? ''));
            $categoria = trim((string) ($_POST['categoria'] ?? ''));
            $descricao = trim((string) ($_POST['descricao'] ?? ''));
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            $ordem = max(0, (int) ($_POST['ordem'] ?? 0));
            $imagemAtual = trim((string) ($_POST['imagem_atual'] ?? ''));

            if ($titulo === '' || $categoria === '' || $descricao === '') {
                $erro = 'Preencha título, categoria e descrição.';
            } else {
                $novaImagem = $imagemAtual;
                $arquivoEnviado = $_FILES['imagem'] ?? null;

                if (is_array($arquivoEnviado) && $arquivoEnviado['error'] !== UPLOAD_ERR_NO_FILE) {
                    $tiposPermitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    $mime = $arquivoEnviado['error'] === UPLOAD_ERR_OK && is_uploaded_file($arquivoEnviado['tmp_name'])
                        ? (new finfo(FILEINFO_MIME_TYPE))->file($arquivoEnviado['tmp_name']) : '';

                    if ($arquivoEnviado['error'] !== UPLOAD_ERR_OK || !isset($tiposPermitidos[$mime])) {
                        $erro = 'Envie uma imagem JPG, PNG ou WEBP válida.';
                    } elseif ($arquivoEnviado['size'] > 5 * 1024 * 1024) {
                        $erro = 'A imagem deve ter no máximo 5 MB.';
                    } else {
                        if (!is_dir($pastaUpload) && !mkdir($pastaUpload, 0755, true) && !is_dir($pastaUpload)) {
                            $erro = 'Não foi possível criar a pasta das imagens.';
                        } else {
                            $nomeArquivo = date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $tiposPermitidos[$mime];
                            $destino = $pastaUpload . '/' . $nomeArquivo;
                            if (!move_uploaded_file($arquivoEnviado['tmp_name'], $destino)) {
                                $erro = 'Não foi possível salvar a imagem enviada.';
                            } else {
                                $novaImagem = 'assets/img/galeria/' . $nomeArquivo;
                            }
                        }
                    }
                }

                if ($erro === '' && $novaImagem === '') {
                    $erro = 'Escolha uma imagem para o trabalho.';
                }

                if ($erro === '') {
                    $slug = slugGaleria($titulo) . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
                    if ($id) {
                        $pdo->prepare('UPDATE galeria SET titulo = ?, categoria = ?, slug = ?, imagem = ?, descricao = ?, ativo = ?, ordem = ? WHERE id = ?')
                            ->execute([$titulo, $categoria, $slug, $novaImagem, $descricao, $ativo, $ordem, $id]);
                        if ($imagemAtual !== '' && $imagemAtual !== $novaImagem) {
                            apagarImagemGaleria($imagemAtual);
                        }
                    } else {
                        $pdo->prepare('INSERT INTO galeria (titulo, categoria, slug, imagem, descricao, ativo, ordem) VALUES (?, ?, ?, ?, ?, ?, ?)')
                            ->execute([$titulo, $categoria, $slug, $novaImagem, $descricao, $ativo, $ordem]);
                    }
                    header('Location: galeria.php?mensagem=salvo');
                    exit;
                }
            }
        }
    }
}

if (isset($_GET['editar'])) {
    $id = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM galeria WHERE id = ?');
        $stmt->execute([$id]);
        $edicao = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

$itens = $pdo->query('SELECT * FROM galeria ORDER BY ativo DESC, ordem ASC, criado_em DESC')->fetchAll(PDO::FETCH_ASSOC);
$mensagens = ['salvo' => 'Imagem salva com sucesso.', 'removido' => 'Imagem removida.', 'status' => 'Visibilidade da imagem atualizada.'];
$mensagem = $mensagens[$_GET['mensagem'] ?? ''] ?? '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Galeria | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/galeria.css">
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="index.php"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><span>Euriany<br><small>Admin</small></span></a>
        <nav><a href="index.php">Visão geral</a><a href="servicos.php">Serviços</a><a class="active" href="galeria.php">Galeria</a></nav>
        <a class="logout" href="logout.php">Sair do painel</a>
    </aside>

    <main class="admin-main gallery-main">
        <header class="admin-header"><div><p class="eyebrow">PORTFÓLIO VISUAL</p><h1>Galeria de trabalhos.</h1></div><a class="soft-button" href="#formulario">+ Nova imagem</a></header>

        <?php if ($mensagem): ?><p class="notice success"><?= e($mensagem); ?></p><?php endif; ?>
        <?php if ($erro): ?><p class="notice error"><?= e($erro); ?></p><?php endif; ?>

        <section class="gallery-intro reveal"><div><p class="eyebrow">ANTES DE PUBLICAR</p><h2>Mostre os detalhes<br><span>do seu trabalho.</span></h2></div><p>Envie imagens de boa qualidade, dê um título e escolha a categoria. Você pode ocultar qualquer publicação quando quiser.</p></section>

        <section class="gallery-grid reveal" aria-label="Imagens cadastradas">
            <?php if (!$itens): ?><div class="empty-state"><b>Sua galeria está vazia.</b><span>Envie o primeiro resultado usando o formulário abaixo.</span></div><?php endif; ?>
            <?php foreach ($itens as $item): ?>
                <article class="gallery-card <?= $item['ativo'] ? '' : 'is-hidden'; ?>">
                    <img src="<?= e($urlPublica . basename($item['imagem'])); ?>" alt="<?= e($item['titulo']); ?>">
                    <div class="gallery-card-content"><div class="card-top"><span><?= e($item['categoria']); ?></span><small><?= $item['ativo'] ? 'Publicado' : 'Oculto'; ?></small></div><h3><?= e($item['titulo']); ?></h3><p><?= e($item['descricao']); ?></p><div class="card-actions"><a href="galeria.php?editar=<?= (int) $item['id']; ?>#formulario">Editar</a><form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int) $item['id']; ?>"><button type="submit"><?= $item['ativo'] ? 'Ocultar' : 'Publicar'; ?></button></form><form method="post" data-delete-form><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="remover"><input type="hidden" name="id" value="<?= (int) $item['id']; ?>"><button class="delete" type="submit">Excluir</button></form></div></div>
                </article>
            <?php endforeach; ?>
        </section>

        <section id="formulario" class="gallery-form-wrap reveal"><div class="form-title"><p class="eyebrow"><?= $edicao ? 'EDITANDO IMAGEM' : 'NOVA IMAGEM'; ?></p><h2><?= $edicao ? 'Atualize a publicação.' : 'Adicione um resultado.'; ?></h2></div><form class="gallery-form" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="<?= (int) ($edicao['id'] ?? 0); ?>"><input type="hidden" name="imagem_atual" value="<?= e($edicao['imagem'] ?? ''); ?>"><label>Título<input name="titulo" required value="<?= e($edicao['titulo'] ?? ''); ?>" placeholder="Ex.: Polimento em veículo preto"></label><label>Categoria<input name="categoria" required value="<?= e($edicao['categoria'] ?? 'Polimento'); ?>" placeholder="Ex.: Polimento"></label><label>Ordem de exibição<input type="number" name="ordem" min="0" value="<?= (int) ($edicao['ordem'] ?? 0); ?>"><small>Menor número aparece primeiro.</small></label><label class="full upload-zone">Imagem <small>JPG, PNG ou WEBP — até 5 MB<?= $edicao ? ' (deixe vazio para manter a atual)' : ''; ?></small><input name="imagem" type="file" accept="image/jpeg,image/png,image/webp" <?= $edicao ? '' : 'required'; ?> data-image-input><span data-file-name>Selecionar imagem</span></label><label class="full">Descrição<textarea name="descricao" rows="4" required placeholder="Conte brevemente o que foi realizado."><?= e($edicao['descricao'] ?? ''); ?></textarea></label><label class="publish-check full"><input type="checkbox" name="ativo" <?= !isset($edicao) || !empty($edicao['ativo']) ? 'checked' : ''; ?>> Publicar esta imagem na galeria do site</label><div class="form-buttons full"><button class="primary-button" type="submit"><?= $edicao ? 'Salvar alterações' : 'Adicionar à galeria'; ?> ↗</button><?php if ($edicao): ?><a href="galeria.php#formulario">Cancelar edição</a><?php endif; ?></div></form></section>
    </main>
</div>
<script src="assets/js/dashboard.js" defer></script>
<script src="assets/js/galeria.js" defer></script>
</body>
</html>
