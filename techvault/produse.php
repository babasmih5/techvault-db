<?php
require __DIR__ . '/inc.php';
login_required();
$a = $_GET['a'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'order' && !is_admin()) {
        try {
            $idProdus    = (int)($_POST['id_produs'] ?? 0);
            $cantitate   = (int)($_POST['cantitate'] ?? 1);
            $metodaPlata = (string)($_POST['metoda_plata'] ?? 'Ramburs');

            $idComanda = place_single_product_order($pdo, $_SESSION['user'], $idProdus, $cantitate, $metodaPlata);
            flash("Comanda #$idComanda a fost trimisa si este in stadiul 'In asteptare' pana la confirmarea administratorului.");
        } catch (Throwable $e) {
            flash($e->getMessage(), 'err');
        }
        go('produse.php');
    }

    admin_required();
    try {
        if ($act === 'delete') {
            $pdo->prepare('DELETE FROM PRODUSE WHERE id_produs = ?')->execute([$_POST['id']]);
            flash('Produs sters.');
        } else {
            $p = [
                $_POST['id_categorie'],
                $_POST['id_producator'],
                $_POST['id_furnizor'],
                trim($_POST['nume_produs']),
                trim($_POST['sku']),
                $_POST['pret'],
                $_POST['stoc'],
                $_POST['garantie_luni']
            ];
            if (!empty($_POST['id'])) {
                $pdo->prepare('UPDATE PRODUSE SET id_categorie=?,id_producator=?,id_furnizor=?,nume_produs=?,sku=?,pret=?,stoc=?,garantie_luni=? WHERE id_produs=?')
                    ->execute(array_merge($p, [$_POST['id']]));
                flash('Produs modificat.');
            } else {
                $pdo->prepare('INSERT INTO PRODUSE (id_categorie,id_producator,id_furnizor,nume_produs,sku,pret,stoc,garantie_luni) VALUES (?,?,?,?,?,?,?,?)')->execute($p);
                flash('Produs adaugat.');
            }
        }
    } catch (PDOException $e) {
        flash('Eroare BD: ' . $e->getMessage(), 'err');
        if ($act !== 'delete') go('produse.php?a=' . (empty($_POST['id']) ? 'new' : 'edit&id=' . (int)$_POST['id']));
    }
    go('produse.php');
}

if ($a === 'new' || $a === 'edit') {
    admin_required();
    $r = ['id_produs' => '', 'id_categorie' => '', 'id_producator' => '', 'id_furnizor' => '', 'nume_produs' => '', 'sku' => '', 'pret' => '', 'stoc' => 0, 'garantie_luni' => 24];
    if ($a === 'edit') {
        $st = $pdo->prepare('SELECT * FROM PRODUSE WHERE id_produs = ?'); $st->execute([$_GET['id'] ?? 0]);
        $r = $st->fetch() ?: go('produse.php');
    }
    $cat = $pdo->query('SELECT * FROM CATEGORII ORDER BY nume_categorie')->fetchAll();
    $prod = $pdo->query('SELECT * FROM PRODUCATORI ORDER BY nume_producator')->fetchAll();
    $fur = $pdo->query('SELECT * FROM FURNIZORI ORDER BY nume_furnizor')->fetchAll();
    head($a === 'new' ? 'Produs nou' : 'Modifica produs');
    ?>
    <form method="post" class="f">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= h($r['id_produs']) ?>">
      <label>Denumire</label><input name="nume_produs" maxlength="150" required value="<?= h($r['nume_produs']) ?>">
      <label>SKU</label><input name="sku" maxlength="50" required value="<?= h($r['sku']) ?>">
      <label>Categorie</label><select name="id_categorie" required><?= options($cat, 'id_categorie', 'nume_categorie', $r['id_categorie']) ?></select>
      <label>Producator</label><select name="id_producator" required><?= options($prod, 'id_producator', 'nume_producator', $r['id_producator']) ?></select>
      <label>Furnizor</label><select name="id_furnizor" required><?= options($fur, 'id_furnizor', 'nume_furnizor', $r['id_furnizor']) ?></select>
      <label>Pret</label><input type="number" step="0.01" name="pret" required value="<?= h($r['pret']) ?>">
      <label>Stoc</label><input type="number" name="stoc" required value="<?= h($r['stoc']) ?>">
      <label>Garantie (luni)</label><input type="number" name="garantie_luni" required value="<?= h($r['garantie_luni']) ?>">
      <button type="submit">Salveaza</button> <a class="btn silver" href="produse.php">Anuleaza</a>
    </form>
    <?php foot(); exit;
}

$rows = $pdo->query('SELECT p.*, c.nume_categorie, pr.nume_producator, f.nume_furnizor FROM PRODUSE p
    JOIN CATEGORII c USING(id_categorie) JOIN PRODUCATORI pr USING(id_producator) JOIN FURNIZORI f USING(id_furnizor) ORDER BY p.id_produs')->fetchAll();
head('Produse');
if (is_admin()) echo '<div class="tools"><a class="btn" href="produse.php?a=new">+ Produs nou</a></div>';
?>
<table>
<tr>
  <th>ID</th><th>Denumire</th><th>SKU</th><th>Categorie</th><th>Producator</th><th>Furnizor</th><th>Pret</th><th>Stoc</th><th>Garantie</th>
  <th><?= is_admin() ? 'Actiuni' : 'Comanda' ?></th>
</tr>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?= (int)$r['id_produs'] ?></td>
  <td><?= h($r['nume_produs']) ?></td>
  <td><?= h($r['sku']) ?></td>
  <td><?= h($r['nume_categorie']) ?></td>
  <td><?= h($r['nume_producator']) ?></td>
  <td><?= h($r['nume_furnizor']) ?></td>
  <td><?= h($r['pret']) ?></td>
  <td><?= (int)$r['stoc'] ?></td>
  <td><?= (int)$r['garantie_luni'] ?> luni</td>
  <td>
    <?php if (is_admin()): ?>
      <a href="produse.php?a=edit&id=<?= (int)$r['id_produs'] ?>">Modifica</a> <?= del_form($r['id_produs']) ?>
    <?php elseif ((int)$r['stoc'] > 0): ?>
      <form method="post" class="inline" style="display:inline-flex; gap:6px; align-items:center;">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="act" value="order">
        <input type="hidden" name="id_produs" value="<?= (int)$r['id_produs'] ?>">
        <input type="number" name="cantitate" value="1" min="1" max="<?= (int)$r['stoc'] ?>" style="width:64px; padding:5px 7px;">
        <select name="metoda_plata" style="width:auto; padding:5px 7px;">
          <option value="Ramburs">Ramburs</option>
          <option value="Card">Card</option>
          <option value="Ordin de plata">Ordin de plata</option>
        </select>
        <button type="submit" style="margin-top:0; padding:6px 11px;">Comanda</button>
      </form>
    <?php else: ?>
      <span class="muted">Stoc epuizat</span>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</table>
<?php foot(); ?>