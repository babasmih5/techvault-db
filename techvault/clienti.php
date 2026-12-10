<?php
require __DIR__ . '/inc.php';
login_required();
$a = $_GET['a'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_required(); csrf_check();
    try {
        if ($_POST['act'] === 'delete') {
            $pdo->prepare('DELETE FROM CLIENTI WHERE id_client = ?')->execute([$_POST['id']]);
            flash('Client sters.');
        } else {
            $p = [trim($_POST['nume']), trim($_POST['prenume']), trim($_POST['email']), trim($_POST['telefon']) ?: null, trim($_POST['oras']) ?: null];
            if (!empty($_POST['id'])) {
                $pdo->prepare('UPDATE CLIENTI SET nume=?,prenume=?,email=?,telefon=?,oras=? WHERE id_client=?')->execute(array_merge($p, [$_POST['id']]));
                flash('Client modificat.');
            } else {
                $pdo->prepare('INSERT INTO CLIENTI (nume,prenume,email,telefon,oras) VALUES (?,?,?,?,?)')->execute($p);
                flash('Client adaugat.');
            }
        }
    } catch (PDOException $e) {
        flash('Eroare BD: ' . $e->getMessage(), 'err');
        if ($_POST['act'] !== 'delete') go('clienti.php?a=' . (empty($_POST['id']) ? 'new' : 'edit&id=' . (int)$_POST['id']));
    }
    go('clienti.php');
}

if ($a === 'new' || $a === 'edit') {
    admin_required();
    $r = ['id_client' => '', 'nume' => '', 'prenume' => '', 'email' => '', 'telefon' => '', 'oras' => ''];
    if ($a === 'edit') {
        $st = $pdo->prepare('SELECT * FROM CLIENTI WHERE id_client = ?'); $st->execute([$_GET['id'] ?? 0]);
        $r = $st->fetch() ?: go('clienti.php');
    }
    head($a === 'new' ? 'Client nou' : 'Modifica client');
    ?>
    <form method="post" class="f">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= h($r['id_client']) ?>">
      <label>Nume</label><input name="nume" maxlength="50" required value="<?= h($r['nume']) ?>">
      <label>Prenume</label><input name="prenume" maxlength="50" required value="<?= h($r['prenume']) ?>">
      <label>Email</label><input type="email" name="email" maxlength="100" required value="<?= h($r['email']) ?>">
      <label>Telefon</label><input name="telefon" maxlength="20" value="<?= h($r['telefon']) ?>">
      <label>Oras</label><input name="oras" maxlength="50" value="<?= h($r['oras']) ?>">
      <button>Salveaza</button> <a href="clienti.php">Anuleaza</a>
    </form>
    <?php foot(); exit;
}

$rows = $pdo->query('SELECT * FROM CLIENTI ORDER BY id_client')->fetchAll();
head('Clienti');
if (is_admin()) echo '<div class="tools"><a class="btn" href="clienti.php?a=new">+ Client nou</a></div>';
?>
<table>
<tr><th>ID</th><th>Nume</th><th>Prenume</th><th>Email</th><th>Telefon</th><th>Oras</th><?= is_admin() ? '<th>Actiuni</th>' : '' ?></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?= $r['id_client'] ?></td><td><?= h($r['nume']) ?></td><td><?= h($r['prenume']) ?></td><td><?= h($r['email']) ?></td><td><?= h($r['telefon']) ?></td><td><?= h($r['oras']) ?></td>
<?php if (is_admin()): ?><td><a href="clienti.php?a=edit&id=<?= $r['id_client'] ?>">Modifica</a> <?= del_form($r['id_client']) ?></td><?php endif; ?></tr>
<?php endforeach; ?>
</table>
<?php foot();
