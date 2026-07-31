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
        $pdo = new PDO('mysql:host=127.0.0.1;dbname=euriany_admin;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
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
            $resultado[$tipo][$id] = ['id' => $id, 'slug' => $linha['slug'], 'nome' => $linha['nome'], 'categoria' => $linha['categoria'], 'categoria_nome' => $linha['categoria_nome'], 'numero' => '', 'destaque' => (bool) $linha['destaque'], 'orcamento' => (bool) $linha['orcamento'], 'descricao' => $linha['descricao'], 'indicacao' => $linha['indicacao'], 'inclui' => $linha['detalhes'] ? preg_split('/\R/u', $linha['detalhes'], -1, PREG_SPLIT_NO_EMPTY) : [], 'precos' => []];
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
