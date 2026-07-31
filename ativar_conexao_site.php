<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';

requireLogin();

$mensagem = '';
$erro = '';

$helper = <<<'PHP'
<?php
declare(strict_types=1);

function painelDb(): ?PDO
{
    static $pdo = null;
    static $tentou = false;

    if ($tentou) {
        return $pdo;
    }

    $tentou = true;

    try {
        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=euriany_admin;charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    } catch (PDOException) {
        $pdo = null;
    }

    return $pdo;
}

function painelFoiImportado(string $chave): bool
{
    $pdo = painelDb();

    if (!$pdo) {
        return false;
    }

    try {
        $consulta = $pdo->prepare('SELECT valor FROM configuracoes_admin WHERE chave = ?');
        $consulta->execute([$chave]);
        return $consulta->fetchColumn() === '1';
    } catch (PDOException) {
        return false;
    }
}

function dadosServicosPainel(): array
{
    $pdo = painelDb();
    $resultado = ['carro' => [], 'moto' => []];

    if (!$pdo || !painelFoiImportado('servicos_importados')) {
        return $resultado;
    }

    $sql = 'SELECT s.*, p.porte, p.valor FROM servicos s LEFT JOIN servico_precos p ON p.servico_id = s.id WHERE s.ativo = 1 ORDER BY s.tipo_veiculo, s.ordem, s.nome, FIELD(p.porte, "P", "M", "G", "GG")';

    foreach ($pdo->query($sql, PDO::FETCH_ASSOC) as $linha) {
        $tipo = $linha['tipo_veiculo'] === 'moto' ? 'moto' : 'carro';
        $id = (int) $linha['id'];

        if (!isset($resultado[$tipo][$id])) {
            $resultado[$tipo][$id] = [
                'id' => $id,
                'slug' => $linha['slug'],
                'nome' => $linha['nome'],
                'categoria' => $linha['categoria'],
                'categoria_nome' => $linha['categoria_nome'],
                'numero' => '',
                'destaque' => (bool) $linha['destaque'],
                'orcamento' => (bool) $linha['orcamento'],
                'descricao' => $linha['descricao'],
                'indicacao' => $linha['indicacao'],
                'inclui' => $linha['detalhes'] ? preg_split('/\R/u', $linha['detalhes'], -1, PREG_SPLIT_NO_EMPTY) : [],
                'precos' => [],
            ];
        }

        if ($linha['porte'] !== null) {
            $resultado[$tipo][$id]['precos'][$linha['porte']] = (float) $linha['valor'];
        }
    }

    foreach ($resultado as $tipo => $servicos) {
        $resultado[$tipo] = array_values($servicos);
        foreach ($resultado[$tipo] as $indice => &$servico) {
            $servico['numero'] = str_pad((string) ($indice + 1), 2, '0', STR_PAD_LEFT);
        }
        unset($servico);
    }

    return $resultado;
}

function dadosGaleriaPainel(): array
{
    $pdo = painelDb();

    if (!$pdo || !painelFoiImportado('galeria_importada')) {
        return [];
    }

    return $pdo->query('SELECT id, titulo, categoria, slug, imagem, descricao FROM galeria WHERE ativo = 1 ORDER BY ordem, criado_em DESC', PDO::FETCH_ASSOC)->fetchAll();
}
PHP;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $site = dirname(__DIR__) . '/euriany';
        $arquivoHelper = $site . '/includes/dados_painel.php';
        $arquivoServicos = $site . '/pages/servicos.php';
        $arquivoGaleria = $site . '/pages/galeria.php';

        if (!is_file($arquivoServicos) || !is_file($arquivoGaleria)) {
            $erro = 'Não encontrei as páginas públicas do site.';
        } else {
            try {
                $servicos = file_get_contents($arquivoServicos);
                $galeria = file_get_contents($arquivoGaleria);

                if ($servicos === false || $galeria === false) {
                    throw new RuntimeException();
                }

                if (!str_contains($servicos, 'CONEXAO-PAINEL-SERVICOS')) {
                    $trechoServicos = "\n/* CONEXAO-PAINEL-SERVICOS */\nrequire_once __DIR__ . '/../includes/dados_painel.php';\n\$servicosDoPainel = dadosServicosPainel();\nif (\$servicosDoPainel['carro']) { \$servicosCarros = \$servicosDoPainel['carro']; }\nif (\$servicosDoPainel['moto']) { \$servicosMotos = \$servicosDoPainel['moto']; }\n\n";
                    $servicos = str_replace('function precoBR', $trechoServicos . 'function precoBR', $servicos, $totalServicos);
                    if ($totalServicos !== 1) {
                        throw new RuntimeException();
                    }
                }

                if (!str_contains($galeria, 'CONEXAO-PAINEL-GALERIA')) {
                    $trechoGaleria = "\n/* CONEXAO-PAINEL-GALERIA */\nrequire_once __DIR__ . '/../includes/dados_painel.php';\n\$trabalhosDoPainel = dadosGaleriaPainel();\nif (\$trabalhosDoPainel) { \$trabalhos = \$trabalhosDoPainel; }\n\n";
                    $galeria = str_replace('$totalTrabalhos = count($trabalhos);', $trechoGaleria . '$totalTrabalhos = count($trabalhos);', $galeria, $totalGaleria);
                    if ($totalGaleria !== 1) {
                        throw new RuntimeException();
                    }
                }

                if (file_put_contents($arquivoHelper, $helper, LOCK_EX) === false || file_put_contents($arquivoServicos, $servicos, LOCK_EX) === false || file_put_contents($arquivoGaleria, $galeria, LOCK_EX) === false) {
                    throw new RuntimeException();
                }

                $mensagem = 'Conexão ativada. O painel agora alimenta as páginas públicas após as importações.';
            } catch (Throwable) {
                $erro = 'Não foi possível ativar automaticamente. Verifique se as pastas do site permitem gravação.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Conectar site | Euriany Admin</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <style>.connect-main{max-width:850px}.connect-card{margin-top:38px;padding:38px;border:1px solid var(--line);border-radius:24px;background:#fff}.connect-card h2{margin:10px 0 13px;font-size:clamp(30px,5vw,47px);letter-spacing:-1.8px;line-height:.98}.connect-card h2 span{color:transparent;background:var(--grad);background-clip:text}.connect-card p{max-width:580px;color:var(--muted);line-height:1.65}.connect-button{border:0;border-radius:999px;padding:14px 21px;background:#1b171e;color:#fff;font-weight:800;cursor:pointer}.notice{margin-top:20px;padding:13px 15px;border-radius:12px;font-weight:700}.success{color:#315d48;background:#ebf8f0}.error{color:#982f45;background:#fff0f2}@media(max-width:600px){.connect-card{padding:27px 21px}}</style>
</head>
<body>
<div class="admin-shell"><aside class="admin-sidebar"><a class="admin-brand" href="index.php"><img src="../euriany/assets/img/logo-euriany.png" alt="Euriany Campos"><span>Euriany<br><small>Admin</small></span></a><nav><a class="active" href="index.php">Visão geral</a><a href="servicos.php">Serviços</a><a href="galeria.php">Galeria</a></nav><a class="logout" href="logout.php">Sair do painel</a></aside><main class="admin-main connect-main"><header class="admin-header"><div><p class="eyebrow">PUBLICAÇÃO</p><h1>Conectar ao site.</h1></div><a class="soft-button" href="index.php">Voltar</a></header><?php if ($mensagem): ?><p class="notice success"><?= e($mensagem); ?></p><?php endif; ?><?php if ($erro): ?><p class="notice error"><?= e($erro); ?></p><?php endif; ?><section class="connect-card reveal"><p class="eyebrow">ETAPA FINAL</p><h2>Faça o painel<br><span>alimentar o site.</span></h2><p>Esta ação cria a conexão entre o dashboard e as páginas de Serviços e Galeria. O visual do site não será alterado.</p><form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()); ?>"><button class="connect-button" type="submit">Ativar conexão ↗</button></form></section></main></div><script src="assets/js/dashboard.js" defer></script></body>
</html>
