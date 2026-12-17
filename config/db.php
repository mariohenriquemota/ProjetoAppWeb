<?php
declare(strict_types=1);

$dataDir = __DIR__ . '/../data';
if (!is_dir($dataDir) && !mkdir($dataDir, 0755, true) && !is_dir($dataDir)) {
    http_response_code(500); exit('Não foi possível criar a pasta da base de dados.');
}
$dbFile = $dataDir . '/ninho_darara.sqlite';
try {
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS quartos (
        slug TEXT PRIMARY KEY, nome TEXT NOT NULL, preco_noite REAL NOT NULL,
        capacidade INTEGER NOT NULL DEFAULT 2, preco_alta REAL, preco_baixa REAL,
        ativo INTEGER NOT NULL DEFAULT 1,
        descricao TEXT NOT NULL DEFAULT '', imagem TEXT NOT NULL DEFAULT '', ordem INTEGER NOT NULL DEFAULT 0,
        epoca_ativa TEXT NOT NULL DEFAULT 'baixa' CHECK (epoca_ativa IN ('alta','baixa'))
    )");
    $roomCols = array_column($pdo->query('PRAGMA table_info(quartos)')->fetchAll(), 'name');
    foreach ([
        'preco_alta' => 'REAL',
        'preco_baixa' => 'REAL',
        'ativo' => 'INTEGER NOT NULL DEFAULT 1',
        'descricao' => "TEXT NOT NULL DEFAULT ''",
        'imagem' => "TEXT NOT NULL DEFAULT ''",
        'ordem' => 'INTEGER NOT NULL DEFAULT 0',
        'epoca_ativa' => "TEXT NOT NULL DEFAULT 'baixa' CHECK (epoca_ativa IN ('alta','baixa'))",
    ] as $col => $type) {
        if (!in_array($col, $roomCols, true)) $pdo->exec("ALTER TABLE quartos ADD COLUMN $col $type");
    }
    $seed = $pdo->prepare('INSERT OR IGNORE INTO quartos (slug,nome,preco_noite,capacidade,preco_alta,preco_baixa,ativo) VALUES (?,?,?,?,?,?,1)');
    foreach ([
        ['quarto-duplo','Quarto Duplo Rústico',85,2,105,85],
        ['suite-jardim','Suite Jardim com Terraço',110,2,135,110],
        ['quarto-familiar','Quarto Familiar Arara',135,4,160,135],
        ['bungalow-panoramico','Bungalow Panorâmico',150,4,180,150],
    ] as $q) $seed->execute($q);
    // Preserve legacy room prices as the low-season price on first migration.
    $pdo->exec('UPDATE quartos SET preco_baixa = preco_noite WHERE preco_baixa IS NULL');
    $pdo->exec('UPDATE quartos SET preco_alta = ROUND(preco_noite * 1.20, 2) WHERE preco_alta IS NULL');

    $pdo->exec("CREATE TABLE IF NOT EXISTS quarto_imagens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        quarto_slug TEXT NOT NULL,
        caminho TEXT NOT NULL,
        ordem INTEGER NOT NULL DEFAULT 0,
        UNIQUE (quarto_slug, caminho),
        FOREIGN KEY (quarto_slug) REFERENCES quartos(slug) ON DELETE CASCADE ON UPDATE CASCADE
    )");
    $conteudoQuartos = [
        ['quarto-duplo', 'Wi-Fi · Vista Natureza · WC Privativo', 'imagens/quarto1/1-e1793725221915.jpg', [
            'imagens/quarto1/1-e1793725221915.jpg', 'imagens/quarto1/7-e1793725389231.jpg',
            'imagens/quarto1/IMG_0308-1-scaled.jpeg', 'imagens/quarto1/IMG_0314-1-scaled.jpeg',
        ]],
        ['suite-jardim', 'Wi-Fi · Terraço Privado · Pequeno-almoço', 'imagens/quarto2/1-1-e1793725641682.jpg', [
            'imagens/quarto2/1-1-e1793725641682.jpg', 'imagens/quarto2/2-1-e1793725704469.jpg',
            'imagens/quarto2/3-1-e1793725715819.jpg', 'imagens/quarto2/5-1-e1793725778732.jpg',
            'imagens/quarto2/IMG_0278-scaled.jpeg',
        ]],
        ['quarto-familiar', 'Wi-Fi · Vista Natureza · Capacidade para 4', 'imagens/quarto3/1-2-e1793726767896.jpg', [
            'imagens/quarto3/1-2-e1793726767896.jpg', 'imagens/quarto3/3-2-e1793727019955.jpg',
            'imagens/quarto3/6-2-e1793727053540.jpg', 'imagens/quarto3/7-2-e1793727070580.jpg',
            'imagens/quarto3/9-2-e1793727111536.jpg',
        ]],
        ['bungalow-panoramico', 'Wi-Fi · Varanda Panorâmica · Vista Rio', 'imagens/quarto4/1-3-e1793727313172.jpg', [
            'imagens/quarto4/1-3-e1793727313172.jpg', 'imagens/quarto4/2-3-e1793727336482.jpg',
            'imagens/quarto4/3-3-e1793727349147.jpg',
        ]],
    ];
    $atualizaConteudo = $pdo->prepare("UPDATE quartos SET descricao=CASE WHEN descricao='' THEN ? ELSE descricao END, imagem=CASE WHEN imagem='' THEN ? ELSE imagem END WHERE slug=?");
    $adicionaImagem = $pdo->prepare('INSERT OR IGNORE INTO quarto_imagens (quarto_slug,caminho,ordem) VALUES (?,?,?)');
    foreach ($conteudoQuartos as [$slugConteudo, $descricao, $imagemPrincipal, $imagens]) {
        $atualizaConteudo->execute([$descricao, $imagemPrincipal, $slugConteudo]);
        foreach ($imagens as $ordem => $caminho) {
            $adicionaImagem->execute([$slugConteudo, $caminho, $ordem]);
        }
    }
    $ordensQuartos = ['quarto-duplo' => 1, 'suite-jardim' => 2, 'quarto-familiar' => 3, 'bungalow-panoramico' => 4];
    $ordemStmt = $pdo->prepare('UPDATE quartos SET ordem=? WHERE slug=? AND ordem=0');
    foreach ($ordensQuartos as $slugOrdem => $ordem) $ordemStmt->execute([$ordem, $slugOrdem]);

    $temTabelaEpocas = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='configuracao_precos'")->fetchColumn() > 0;
    if ($temTabelaEpocas) {
        $epocaAnterior = $pdo->query('SELECT epoca_ativa FROM configuracao_precos WHERE id=1')->fetchColumn();
        $pdo->beginTransaction();
        if (in_array($epocaAnterior, ['alta', 'baixa'], true)) {
            $guardarEpoca = $pdo->prepare('UPDATE quartos SET epoca_ativa=?');
            $guardarEpoca->execute([$epocaAnterior]);
        }
        $pdo->exec('DROP TABLE configuracao_precos');
        $pdo->commit();
    }

    $reservationSql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='reservas'")->fetchColumn();
    $resCols = array_column($pdo->query('PRAGMA table_info(reservas)')->fetchAll(), 'name');
    if (!$reservationSql || !in_array('codigo_pagamento', $resCols, true)) {
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE reservas_nova (
            id INTEGER PRIMARY KEY AUTOINCREMENT, codigo_reserva TEXT NOT NULL UNIQUE,
            nome TEXT NOT NULL, email TEXT NOT NULL, telefone TEXT NOT NULL,
            quarto_slug TEXT NOT NULL, checkin TEXT NOT NULL, checkout TEXT NOT NULL,
            noites INTEGER NOT NULL, adultos INTEGER NOT NULL DEFAULT 2, criancas INTEGER NOT NULL DEFAULT 0,
            observacoes TEXT NULL, total_eur REAL NOT NULL,
            metodo_pagamento TEXT NOT NULL CHECK (metodo_pagamento IN (\'codigo\',\'presencial\')),
            estado_pagamento TEXT NOT NULL DEFAULT \'pendente\' CHECK (estado_pagamento IN (\'pago\',\'pendente\')),
            codigo_pagamento TEXT NULL, referencia_pagamento TEXT NOT NULL DEFAULT \'\',
            estado_reserva TEXT NOT NULL DEFAULT \'pendente\' CHECK (estado_reserva IN (\'pendente\',\'confirmada\',\'cancelada\')),
            criada_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (quarto_slug) REFERENCES quartos(slug) ON UPDATE CASCADE
        )');
        if ($reservationSql) {
            $oldRows = $pdo->query('SELECT * FROM reservas')->fetchAll();
            $ins = $pdo->prepare('INSERT INTO reservas_nova (id,codigo_reserva,nome,email,telefone,quarto_slug,checkin,checkout,noites,adultos,criancas,observacoes,total_eur,metodo_pagamento,estado_pagamento,codigo_pagamento,referencia_pagamento,estado_reserva,criada_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($oldRows as $r) {
                $oldMethod = (string)($r['metodo_pagamento'] ?? '');
                $method = $oldMethod === 'multibanco' ? 'codigo' : (($oldMethod === 'mbway' || $oldMethod === 'cartao') ? 'codigo' : 'presencial');
                $paid = in_array((string)($r['estado_pagamento'] ?? ''), ['pago_simulado','pago'], true);
                $ins->execute([
                    $r['id'],$r['codigo_reserva'],$r['nome'],$r['email'],$r['telefone'],$r['quarto_slug'],
                    $r['checkin'],$r['checkout'],$r['noites'],$r['adultos'],$r['criancas'],$r['observacoes'],
                    $r['total_eur'],$method,$paid?'pago':'pendente',null,
                    (string)($r['referencia_pagamento'] ?? ''),$r['estado_reserva'],$r['criada_em']
                ]);
            }
            $pdo->exec('DROP TABLE reservas');
        }
        $pdo->exec('ALTER TABLE reservas_nova RENAME TO reservas');
        $pdo->commit();
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_reservas_quarto_datas ON reservas(quarto_slug,checkin,checkout,estado_reserva)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INTEGER PRIMARY KEY AUTOINCREMENT, utilizador TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL, criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
        $a=$pdo->prepare('INSERT INTO admins (utilizador,password_hash) VALUES (?,?)');
        $a->execute(['admin',password_hash('AraraAdmin2026!', PASSWORD_DEFAULT)]);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500); exit('Erro de ligação ou atualização da base de dados SQLite: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

function epocaAtiva(PDO $pdo): string {
    $epoca = $pdo->query('SELECT epoca_ativa FROM quartos ORDER BY ordem,slug LIMIT 1')->fetchColumn();
    return in_array($epoca, ['alta', 'baixa'], true) ? (string)$epoca : 'baixa';
}
function precoQuarto(array $quarto, string $epoca): float {
    return (float)($epoca === 'alta' ? $quarto['preco_alta'] : $quarto['preco_baixa']);
}
