<?php
session_start();
require __DIR__ . '/config.php';

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Eroare de conectare la baza de date. Verifica config.php.');
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function login_required() { if (empty($_SESSION['user'])) { header('Location: login.php'); exit; } }
function is_admin() { return ($_SESSION['rol'] ?? '') === 'Administrator'; }
function admin_required() { login_required(); if (!is_admin()) { http_response_code(403); die('Acces interzis (doar admin).'); } }
function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_check() { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) die('Token CSRF invalid.'); }
function flash($msg, $type = 'ok') { $_SESSION['flash'] = [$type, $msg]; }
function go($url) { header('Location: ' . $url); exit; }

function head($title) {
    echo '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . ' - TechVault</title><link rel="stylesheet" href="style.css"></head><body>';
    if (!empty($_SESSION['user'])) {
        echo '<nav><b>TechVault</b><a href="index.php">Acasa</a><a href="produse.php">Produse</a>';
        if (is_admin()) {
            echo '<a href="clienti.php">Clienti</a><a href="comenzi.php">Comenzi</a>';
        }
        echo '<span class="r">' . h($_SESSION['user']) . ' (' . (is_admin() ? 'admin' : 'user') . ') <a href="logout.php">Iesire</a></span></nav>';
    }
    echo '<main><h1>' . h($title) . '</h1>';
    if (!empty($_SESSION['flash'])) {
        [$t, $m] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="msg ' . h($t) . '">' . h($m) . '</div>';
    }
}

function foot() { echo '</main></body></html>'; }

function options($rows, $idk, $namek, $sel = null) {
    $o = '';
    foreach ($rows as $r) {
        $o .= '<option value="' . h($r[$idk]) . '"' . ((string)$r[$idk] === (string)$sel ? ' selected' : '') . '>' . h($r[$namek]) . '</option>';
    }
    return $o;
}

function del_form($id, $idname = 'id', $extra = '') {
    return '<form method="post" class="inline" onsubmit="return confirm(\'Sigur stergi?\')"><input type="hidden" name="csrf" value="' . csrf() . '">'
        . '<input type="hidden" name="act" value="delete"><input type="hidden" name="' . h($idname) . '" value="' . h($id) . '">' . $extra
        . '<button type="submit">Sterge</button></form>';
}

function get_or_create_client_id(PDO $pdo, string $username): int {
    $st = $pdo->prepare("
        SELECT c.id_client
        FROM CLIENTI c
        JOIN UTILIZATORI u ON u.id_utilizator = c.id_utilizator
        WHERE u.username = ?
        LIMIT 1
    ");
    $st->execute([$username]);
    $idClient = $st->fetchColumn();
    if ($idClient) {
        return (int)$idClient;
    }

    $stU = $pdo->prepare("SELECT id_utilizator, username FROM UTILIZATORI WHERE username = ? LIMIT 1");
    $stU->execute([$username]);
    $u = $stU->fetch();
    if (!$u) {
        throw new RuntimeException('Utilizatorul curent nu a fost gasit.');
    }

    $email = $u['username'] . '@techvault.local';
    $ins = $pdo->prepare("
        INSERT INTO CLIENTI (id_utilizator, nume, prenume, email)
        VALUES (?, 'Client', ?, ?)
    ");
    $ins->execute([(int)$u['id_utilizator'], ucfirst($u['username']), $email]);
    return (int)$pdo->lastInsertId();
}

function place_single_product_order(PDO $pdo, string $username, int $idProdus, int $cantitate, string $metodaPlata): int {
    $metodeValide = ['Card', 'Ramburs', 'Ordin de plata'];
    if ($idProdus <= 0 || $cantitate < 1 || !in_array($metodaPlata, $metodeValide, true)) {
        throw new InvalidArgumentException('Date invalide pentru comanda.');
    }

    $idClient = get_or_create_client_id($pdo, $username);

    $pdo->beginTransaction();
    try {
        $stProd = $pdo->prepare("SELECT nume_produs, pret, stoc FROM PRODUSE WHERE id_produs = ? FOR UPDATE");
        $stProd->execute([$idProdus]);
        $prod = $stProd->fetch();

        if (!$prod) {
            throw new RuntimeException('Produsul nu exista.');
        }
        if ((int)$prod['stoc'] < $cantitate) {
            throw new RuntimeException("Stoc insuficient pentru {$prod['nume_produs']} (disponibil: {$prod['stoc']}).");
        }

        $stCom = $pdo->prepare("INSERT INTO COMENZI (id_client, status, metoda_plata) VALUES (?, 'In asteptare', ?)");
        $stCom->execute([$idClient, $metodaPlata]);
        $idComanda = (int)$pdo->lastInsertId();

        $stDet = $pdo->prepare("
            INSERT INTO DETALII_COMANDA (id_comanda, id_produs, cantitate, pret_unitar, discount)
            VALUES (?, ?, ?, ?, 0.00)
        ");
        $stDet->execute([$idComanda, $idProdus, $cantitate, (float)$prod['pret']]);

        $stUpd = $pdo->prepare("UPDATE PRODUSE SET stoc = stoc - ? WHERE id_produs = ?");
        $stUpd->execute([$cantitate, $idProdus]);

        $pdo->commit();
        return $idComanda;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}