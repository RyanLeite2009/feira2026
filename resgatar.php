<?php
session_start();
require 'conectar.php';

if (!isset($_SESSION['usuario_id']) && isset($_COOKIE['dbverse_uid'])) {
    $_SESSION['usuario_id'] = (int)$_COOKIE['dbverse_uid'];
}

$codigo = trim($_GET['codigo'] ?? '');

if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php?voltar_codigo=" . urlencode($codigo) . "&msg=" . urlencode("Cadastre seu nome primeiro para resgatar!"));
    exit;
}

$usuario_id = $_SESSION['usuario_id'];

if (empty($codigo)) {
    header("Location: index1.php?msg=" . urlencode("Nenhum código informado!"));
    exit;
}

// --- NOVA TRAVA DE SEGURANÇA ---
// Impede que o usuário acesse resgatar.php direto sem passar pela pergunta
if (!isset($_SESSION['autorizado_resgate']) || $_SESSION['autorizado_resgate'] !== $codigo) {
    header("Location: pergunta.php?codigo=" . urlencode($codigo));
    exit;
}
// Apaga a autorização imediatamente para não ser reutilizada
unset($_SESSION['autorizado_resgate']);
// -------------------------------

// 1. Busca o QR Code no banco
$stmt = $pdo->prepare("SELECT banca, nome_banca, valor FROM qrcodes WHERE codigo = ?");
$stmt->execute([$codigo]);
$qrcode = $stmt->fetch();

if (!$qrcode) {
    header("Location: index1.php?msg=" . urlencode("QR Code inválido!"));
    exit;
}

// 2. Verifica se o usuário já resgatou essa banca
$stmt = $pdo->prepare("SELECT 1 FROM usuarios_has_qrcodes WHERE usuarios_id = ? AND qrcodes_banca = ?");
$stmt->execute([$usuario_id, $qrcode['banca']]);

if ($stmt->fetch()) {
    header("Location: index1.php?msg=" . urlencode("Você já resgatou as moedas da " . $qrcode['nome_banca'] . "!"));
    exit;
}

// 3. Registra o resgate e soma o saldo com transação
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("INSERT INTO usuarios_has_qrcodes (usuarios_id, qrcodes_banca) VALUES (?, ?)");
    $stmt->execute([$usuario_id, $qrcode['banca']]);

    $stmt = $pdo->prepare("UPDATE usuarios SET saldo = saldo + ? WHERE id = ?");
    $stmt->execute([$qrcode['valor'], $usuario_id]);

    $pdo->commit();
    header("Location: index1.php?msg=" . urlencode("Parabéns! +" . $qrcode['valor'] . " moedas da " . $qrcode['nome_banca'] . "!"));
    exit;
} catch (Exception $e) {
    $pdo->rollBack();
    header("Location: index1.php?msg=" . urlencode("Erro ao processar resgate."));
    exit;
}