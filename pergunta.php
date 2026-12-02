<?php
session_start();
require 'conectar.php';

// 1. Restaura a sessão pelo cookie
if (!isset($_SESSION['usuario_id']) && isset($_COOKIE['dbverse_uid'])) {
    $_SESSION['usuario_id'] = (int)$_COOKIE['dbverse_uid'];
}

$codigo = trim($_GET['codigo'] ?? '');

// 2. Verifica cadastro
if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php?voltar_codigo=" . urlencode($codigo) . "&msg=" . urlencode("Cadastre seu nome primeiro para responder!"));
    exit;
}

if (empty($codigo)) {
    header("Location: index1.php?msg=" . urlencode("Nenhum código informado!"));
    exit;
}

// 3. Busca dados da banca
$stmt = $pdo->prepare("SELECT banca, nome_banca, valor, pergunta, opcao_a, opcao_b, opcao_c, opcao_d, resposta_correta FROM qrcodes WHERE codigo = ?");
$stmt->execute([$codigo]);
$dados = $stmt->fetch();

if (!$dados) {
    header("Location: index1.php?msg=" . urlencode("QR Code inválido!"));
    exit;
}

// 4. Verifica se o usuário JÁ RESGATOU ou JÁ FOI BLOQUEADO nessa banca
$stmt = $pdo->prepare("SELECT status FROM usuarios_has_qrcodes WHERE usuarios_id = ? AND qrcodes_banca = ?");
$stmt->execute([$_SESSION['usuario_id'], $dados['banca']]);
$registro = $stmt->fetch();

if ($registro) {
    if ($registro['status'] === 'bloqueado') {
        header("Location: index1.php?msg=" . urlencode("Acesso bloqueado! Você já gastou suas 2 chances na " . $dados['nome_banca'] . "."));
    } else {
        header("Location: index1.php?msg=" . urlencode("Você já resgatou as moedas da " . $dados['nome_banca'] . "!"));
    }
    exit;
}

// Inicializa o contador de tentativas para esta banca específica na sessão
$chave_tentativa = 'tentativas_banca_' . $dados['banca'];
if (!isset($_SESSION[$chave_tentativa])) {
    $_SESSION[$chave_tentativa] = 0;
}

// 5. Processa a resposta
$erro = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resposta_usuario = strtoupper(trim($_POST['resposta'] ?? ''));

    if ($resposta_usuario === strtoupper($dados['resposta_correta'])) {
        // ACERTOU: Limpa contador e libera o resgate
        unset($_SESSION[$chave_tentativa]);
        $_SESSION['autorizado_resgate'] = $codigo;
        header("Location: resgatar.php?codigo=" . urlencode($codigo));
        exit;
    } else {
        // ERROU: Soma +1 tentativa
        $_SESSION[$chave_tentativa]++;

        if ($_SESSION[$chave_tentativa] >= 2) {
            // ESGOTOU AS 2 CHANCES: Grava o bloqueio permanente no banco para este usuário

            $stmtBlock = $pdo->prepare("
            INSERT INTO usuarios_has_qrcodes
            (usuarios_id, qrcodes_banca, status)
            VALUES (?, ?, 'bloqueado')
            ON DUPLICATE KEY UPDATE
            status = 'bloqueado'
            ");

            $stmtBlock->execute([
            $_SESSION['usuario_id'],
            $dados['banca']
            ]);

            unset($_SESSION[$chave_tentativa]);

            // Redireciona preso para o painel (index1.php) com o aviso
            header("Location: index1.php?msg=" . urlencode("Você errou as 2 tentativas! Este QR Code foi bloqueado para você."));
            exit;
        } else {
            // Ainda resta 1 chance
            $erro = "Resposta incorreta! Preste atenção na apresentação, você tem apenas mais 1 chance!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Desafio - <?= htmlspecialchars($dados['nome_banca']) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            background-color: #5c1623;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .card-pergunta {
            background-color: #ffffff;
            width: 100%;
            max-width: 450px;
            padding: 35px 25px;
            border: 5px solid gray;
            border-radius: 16px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.35);
        }
        .topo-banca {
            text-align: center;
            margin-bottom: 20px;
        }
        .topo-banca h2 {
            color: #5c1623;
            font-size: 22px;
        }
        .badge-valor {
            display: inline-block;
            background: #ffe8ec;
            color: #5c1623;
            font-weight: bold;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            margin-top: 6px;
        }
        .erro {
            background-color: #ffe8ec;
            color: #721c24;
            border: 1px solid #f5c6cb;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
            text-align: center;
            font-weight: bold;
        }
        .enunciado {
            font-size: 17px;
            color: #2b2b2b;
            font-weight: 600;
            margin-bottom: 20px;
            line-height: 1.4;
        }
        .opcao {
            display: flex;
            align-items: center;
            background: #f8f8fa;
            border: 2px solid #ddd;
            border-radius: 10px;
            padding: 12px 15px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .opcao:hover {
            border-color: #5c1623;
            background: #fff5f7;
        }
        .opcao input[type="radio"] {
            margin-right: 12px;
            accent-color: #5c1623;
            transform: scale(1.2);
        }
        .btn-responder {
            width: 100%;
            background-color: #5c1623;
            color: white;
            border: none;
            padding: 14px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
        }
        .btn-responder:hover { background-color: #7a1e2f; }
    </style>
</head>
<body>
    <div class="card-pergunta">
        <div class="topo-banca">
            <h2><?= htmlspecialchars($dados['nome_banca']) ?></h2>
            <span class="badge-valor">Vale +<?= htmlspecialchars($dados['valor']) ?> infor coins</span>
        </div>

        <?php if (!empty($erro)): ?>
            <div class="erro"><?= htmlspecialchars($erro) ?></div>
        <?php endif; ?>

        <p class="enunciado"><?= htmlspecialchars($dados['pergunta']) ?></p>

        <form method="POST">
            <label class="opcao">
                <input type="radio" name="resposta" value="A" required>
                <span><strong>A)</strong> <?= htmlspecialchars($dados['opcao_a']) ?></span>
            </label>

            <label class="opcao">
                <input type="radio" name="resposta" value="B" required>
                <span><strong>B)</strong> <?= htmlspecialchars($dados['opcao_b']) ?></span>
            </label>

            <label class="opcao">
                <input type="radio" name="resposta" value="C" required>
                <span><strong>C)</strong> <?= htmlspecialchars($dados['opcao_c']) ?></span>
            </label>

            <label class="opcao">
                <input type="radio" name="resposta" value="D" required>
                <span><strong>D)</strong> <?= htmlspecialchars($dados['opcao_d']) ?></span>
            </label>

            <button type="submit" class="btn-responder">Confirmar Resposta</button>
        </form>
    </div>
</body>
</html>
