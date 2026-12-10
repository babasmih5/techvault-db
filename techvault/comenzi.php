<?php
require __DIR__ . '/inc.php';
admin_required();

$a = $_GET['a'] ?? 'list';
const STATUSE = ['In asteptare', 'Confirmata', 'Expediata', 'Livrata', 'Anulata'];
const PLATI   = ['Card', 'Ramburs', 'Ordin de plata'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $back = 'comenzi.php';
    $act  = $_POST['act'] ?? '';

    try {
        switch ($act) {
            case 'accept':
                $idCom = (int)($_POST['id'] ?? 0);
                $st = $pdo->prepare("UPDATE COMENZI SET status = 'Confirmata' WHERE id_comanda = ? AND status = 'In asteptare'");
                $st->execute([$idCom]);
                flash($st->rowCount() > 0 ? "Comanda #$idCom a fost acceptata (Confirmata)." : "Comanda #$idCom nu era in asteptare.");
                break;

            case 'delete':
                $idCom = (int)($_POST['id'] ?? 0);
                $pdo->beginTransaction();
                $stCom = $pdo->prepare("SELECT status FROM COMENZI WHERE id_comanda = ? FOR UPDATE");
                $stCom->execute([$idCom]);
                $statusCom = $stCom->fetchColumn();

                if ($statusCom !== false && $statusCom !== 'Anulata') {
                    $stLinii = $pdo->prepare("SELECT id_produs, cantitate FROM DETALII_COMANDA WHERE id_comanda = ?");
                    $stLinii->execute([$idCom]);
                    $stRefac = $pdo->prepare("UPDATE PRODUSE SET stoc = stoc + ? WHERE id_produs = ?");
                    foreach ($stLinii->fetchAll() as $l) {
                        $stRefac->execute([(int)$l['cantitate'], (int)$l['id_produs']]);
                    }
                }

                $pdo->prepare('DELETE FROM COMENZI WHERE id_comanda = ?')->execute([$idCom]);
                $pdo->commit();
                flash('Comanda stearsa.');
                break;

            case 'save':
                $idClient = (int)($_POST['id_client'] ?? 0);
                $status   = $_POST['status'] ?? 'In asteptare';
                $plata    = $_POST['metoda_plata'] ?? 'Card';
                if (!in_array($status, STATUSE, true) || !in_array($plata, PLATI, true)) {
                    throw new InvalidArgumentException('Status sau metoda de plata invalida.');
                }

                if (!empty($_POST['id'])) {
                    $idCom = (int)$_POST['id'];
                    $pdo->beginTransaction();
                    $stOld = $pdo->prepare("SELECT status FROM COMENZI WHERE id_comanda = ? FOR UPDATE");
                    $stOld->execute([$idCom]);
                    $oldStatus = $stOld->fetchColumn();
                    if ($oldStatus === false) {
                        throw new RuntimeException('Comanda nu exista.');
                    }

                    $pdo->prepare('UPDATE COMENZI SET id_client=?, status=?, metoda_plata=? WHERE id_comanda=?')
                        ->execute([$idClient, $status, $plata, $idCom]);

                    // Daca trece in 'Anulata' dintr-o stare activa, refacem stocul; daca iese din 'Anulata', il scadem din nou
                    $stLinii = $pdo->prepare("SELECT id_produs, cantitate FROM DETALII_COMANDA WHERE id_comanda = ?");
                    $stLinii->execute([$idCom]);
                    $linii = $stLinii->fetchAll();

                    if ($oldStatus !== 'Anulata' && $status === 'Anulata') {
                        $stRefac = $pdo->prepare("UPDATE PRODUSE SET stoc = stoc + ? WHERE id_produs = ?");
                        foreach ($linii as $l) {
                            $stRefac->execute([(int)$l['cantitate'], (int)$l['id_produs']]);
                        }
                    } elseif ($oldStatus === 'Anulata' && $status !== 'Anulata') {
                        $stProd = $pdo->prepare("SELECT nume_produs, stoc FROM PRODUSE WHERE id_produs = ? FOR UPDATE");
                        $stScade = $pdo->prepare("UPDATE PRODUSE SET stoc = stoc - ? WHERE id_produs = ?");
                        foreach ($linii as $l) {
                            $stProd->execute([(int)$l['id_produs']]);
                            $p = $stProd->fetch();
                            if (!$p || (int)$p['stoc'] < (int)$l['cantitate']) {
                                throw new RuntimeException("Stoc insuficient la reactivarea comenzii pentru produsul #{$l['id_produs']}.");
                            }
                            $stScade->execute([(int)$l['cantitate'], (int)$l['id_produs']]);
                        }
                    }

                    $pdo->commit();
                    flash('Comanda modificata.');
                } else {
                    $pdo->prepare('INSERT INTO COMENZI (id_client, status, metoda_plata) VALUES (?, ?, ?)')
                        ->execute([$idClient, $status, $plata]);
                    flash('Comanda adaugata. Adauga acum liniile comenzii.');
                    $back = 'comenzi.php?a=view&id=' . $pdo->lastInsertId();
                }
                break;

            case 'add_line':
                $idCom    = (int)$_POST['id_comanda'];
                $idProd   = (int)$_POST['id_produs'];
                $cant     = (int)$_POST['cantitate'];
                $discount = (float)($_POST['discount'] ?: 0);
                $back     = 'comenzi.php?a=view&id=' . $idCom;

                if ($cant < 1 || $discount < 0 || $discount > 100) {
                    throw new InvalidArgumentException('Cantitate sau discount invalid.');
                }

                $pdo->beginTransaction();
                $stCom = $pdo->prepare("SELECT status FROM COMENZI WHERE id_comanda = ? FOR UPDATE");
                $stCom->execute([$idCom]);
                $statusCom = $stCom->fetchColumn();
                if ($statusCom === false) {
                    throw new RuntimeException('Comanda nu exista.');
                }

                $stProd = $pdo->prepare("SELECT nume_produs, pret, stoc FROM PRODUSE WHERE id_produs = ? FOR UPDATE");
                $stProd->execute([$idProd]);
                $prod = $stProd->fetch();
                if (!$prod) {
                    throw new RuntimeException('Produsul nu exista.');
                }
                if ($statusCom !== 'Anulata' && (int)$prod['stoc'] < $cant) {
                    throw new RuntimeException("Stoc insuficient pentru {$prod['nume_produs']} (disponibil: {$prod['stoc']}).");
                }

                $pdo->prepare(
                    'INSERT INTO DETALII_COMANDA (id_comanda, id_produs, cantitate, pret_unitar, discount)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                         cantitate = cantitate + VALUES(cantitate),
                         discount = VALUES(discount)'
                )->execute([$idCom, $idProd, $cant, (float)$prod['pret'], $discount]);

                if ($statusCom !== 'Anulata') {
                    $pdo->prepare('UPDATE PRODUSE SET stoc = stoc - ? WHERE id_produs = ?')->execute([$cant, $idProd]);
                }

                $pdo->commit();
                flash('Linie adaugata.');
                break;

            case 'del_line':
                $idCom  = (int)$_POST['id_comanda'];
                $idProd = (int)$_POST['id_produs'];
                $back   = 'comenzi.php?a=view&id=' . $idCom;

                $pdo->beginTransaction();
                $stCom = $pdo->prepare("SELECT status FROM COMENZI WHERE id_comanda = ? FOR UPDATE");
                $stCom->execute([$idCom]);
                $statusCom = $stCom->fetchColumn();

                $stLin = $pdo->prepare("SELECT cantitate FROM DETALII_COMANDA WHERE id_comanda = ? AND id_produs = ?");
                $stLin->execute([$idCom, $idProd]);
                $cant = (int)$stLin->fetchColumn();

                $pdo->prepare('DELETE FROM DETALII_COMANDA WHERE id_comanda=? AND id_produs=?')->execute([$idCom, $idProd]);
                if ($cant > 0 && $statusCom !== false && $statusCom !== 'Anulata') {
                    $pdo->prepare('UPDATE PRODUSE SET stoc = stoc + ? WHERE id_produs = ?')->execute([$cant, $idProd]);
                }
                $pdo->commit();
                flash('Linie stearsa.');
                break;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Eroare: ' . $e->getMessage(), 'err');
        if ($act === 'save') {
            $back = 'comenzi.php?a=' . (empty($_POST['id']) ? 'new' : 'edit&id=' . (int)$_POST['id']);
        }
    }
    go($back);
}

if ($a === 'new' || $a === 'edit') {
    $r = ['id_comanda' => '', 'id_client' => '', 'status' => 'In asteptare', 'metoda_plata' => 'Card'];
    if ($a === 'edit') {
        $st = $pdo->prepare('SELECT * FROM COMENZI WHERE id_comanda = ?');
        $st->execute([$_GET['id'] ?? 0]);
        $r = $st->fetch() ?: go('comenzi.php');
    }
    $cl = $pdo->query("SELECT id_client, CONCAT(nume,' ',prenume) AS n FROM CLIENTI ORDER BY nume")->fetchAll();
    $opt = fn($arr, $sel) => implode('', array_map(fn($x) => '<option' . ($x === $sel ? ' selected' : '') . '>' . h($x) . '</option>', $arr));
    head($a === 'new' ? 'Comanda noua' : 'Modifica comanda');
    ?>
    <form method="post" class="f">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="id" value="<?= h($r['id_comanda']) ?>">
      <label>Client</label><select name="id_client" required><?= options($cl, 'id_client', 'n', $r['id_client']) ?></select>
      <label>Status</label><select name="status"><?= $opt(STATUSE, $r['status']) ?></select>
      <label>Metoda plata</label><select name="metoda_plata"><?= $opt(PLATI, $r['metoda_plata']) ?></select>
      <button type="submit">Salveaza</button> <a class="btn silver" href="comenzi.php">Anuleaza</a>
    </form>
    <?php foot(); exit;
}

if ($a === 'view') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT c.*, CONCAT(cl.nume,' ',cl.prenume) AS client FROM COMENZI c JOIN CLIENTI cl USING(id_client) WHERE id_comanda = ?");
    $st->execute([$id]);
    $o = $st->fetch() ?: go('comenzi.php');

    $st = $pdo->prepare('SELECT d.*, p.nume_produs, p.sku FROM DETALII_COMANDA d JOIN PRODUSE p USING(id_produs) WHERE d.id_comanda = ?');
    $st->execute([$id]);
    $lines = $st->fetchAll();

    $prod = $pdo->query('SELECT id_produs, CONCAT(sku," - ",nume_produs," (stoc: ",stoc,")") AS n FROM PRODUSE ORDER BY sku')->fetchAll();
    head('Comanda #' . $id);
    $total = 0;
    ?>
    <p>
      Client: <b><?= h($o['client']) ?></b> |
      Data: <?= h($o['data_comanda']) ?> |
      Status: <b><?= h($o['status']) ?></b> |
      Plata: <?= h($o['metoda_plata']) ?>
      <?php if ($o['status'] === 'In asteptare'): ?>
        <form method="post" class="inline" style="margin-left:10px;">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="act" value="accept">
          <input type="hidden" name="id" value="<?= (int)$o['id_comanda'] ?>">
          <button type="submit" style="margin-top:0;">Accepta comanda</button>
        </form>
      <?php endif; ?>
    </p>
    <table>
    <tr><th>Produs</th><th>SKU</th><th>Cantitate</th><th>Pret unitar</th><th>Discount (%)</th><th>Subtotal</th><th></th></tr>
    <?php foreach ($lines as $l): $sub = $l['cantitate'] * $l['pret_unitar'] * (1 - $l['discount'] / 100); $total += $sub; ?>
    <tr>
      <td><?= h($l['nume_produs']) ?></td>
      <td><?= h($l['sku']) ?></td>
      <td><?= (int)$l['cantitate'] ?></td>
      <td><?= h($l['pret_unitar']) ?></td>
      <td><?= h($l['discount']) ?></td>
      <td><?= number_format($sub, 2) ?></td>
      <td><?= del_form($l['id_produs'], 'id_produs', '<input type="hidden" name="id_comanda" value="' . $id . '"><input type="hidden" name="act" value="del_line">') ?></td>
    </tr>
    <?php endforeach; ?>
    <tr><th colspan="5">Total</th><th><?= number_format($total, 2) ?></th><th></th></tr>
    </table>

    <h3>Adauga linie</h3>
    <form method="post" class="f">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="act" value="add_line">
      <input type="hidden" name="id_comanda" value="<?= $id ?>">
      <label>Produs</label><select name="id_produs" required><?= options($prod, 'id_produs', 'n') ?></select>
      <label>Cantitate</label><input type="number" name="cantitate" min="1" value="1" required>
      <label>Discount (%)</label><input type="number" step="0.01" min="0" max="100" name="discount" value="0">
      <button type="submit">Adauga</button>
    </form>
    <p><a class="btn silver" href="comenzi.php">&larr; Inapoi</a></p>
    <?php foot(); exit;
}

$rows = $pdo->query("SELECT c.*, CONCAT(cl.nume,' ',cl.prenume) AS client,
    COALESCE(SUM(d.cantitate*d.pret_unitar*(1-d.discount/100)),0) AS total
    FROM COMENZI c JOIN CLIENTI cl USING(id_client) LEFT JOIN DETALII_COMANDA d USING(id_comanda)
    GROUP BY c.id_comanda ORDER BY c.id_comanda DESC")->fetchAll();
head('Comenzi');
?>
<div class="tools"><a class="btn" href="comenzi.php?a=new">+ Comanda noua</a></div>
<table>
<tr><th>ID</th><th>Client</th><th>Data</th><th>Status</th><th>Plata</th><th>Total</th><th>Actiuni</th></tr>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?= (int)$r['id_comanda'] ?></td>
  <td><?= h($r['client']) ?></td>
  <td><?= h($r['data_comanda']) ?></td>
  <td><?= h($r['status']) ?></td>
  <td><?= h($r['metoda_plata']) ?></td>
  <td><?= number_format((float)$r['total'], 2) ?></td>
  <td>
    <a href="comenzi.php?a=view&id=<?= (int)$r['id_comanda'] ?>">Detalii</a>
    <?php if ($r['status'] === 'In asteptare'): ?>
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="act" value="accept">
        <input type="hidden" name="id" value="<?= (int)$r['id_comanda'] ?>">
        <button type="submit" style="margin-top:0; padding:5px 10px;">Accepta</button>
      </form>
    <?php endif; ?>
    <a href="comenzi.php?a=edit&id=<?= (int)$r['id_comanda'] ?>">Modifica</a>
    <?= del_form($r['id_comanda']) ?>
  </td>
</tr>
<?php endforeach; ?>
</table>
<?php foot(); ?>