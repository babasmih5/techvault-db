<?php
require __DIR__ . '/inc.php';
if (empty($_SESSION['user'])) go('login.php');

head('Acasa');

if (is_admin()):
    $venit = (float)$pdo->query("
        SELECT COALESCE(SUM(total), 0) FROM VW_COMENZI_TOTAL WHERE status <> 'Anulata'
    ")->fetchColumn();

    $comenziAsteptare = (int)$pdo->query("
        SELECT COUNT(*) FROM COMENZI WHERE status = 'In asteptare'
    ")->fetchColumn();

    $comenziActive = (int)$pdo->query("
        SELECT COUNT(*) FROM COMENZI WHERE status IN ('In asteptare', 'Confirmata', 'Expediata')
    ")->fetchColumn();

    $stocCritic = (int)$pdo->query("SELECT COUNT(*) FROM PRODUSE WHERE stoc <= 5")->fetchColumn();
    $stocZero   = (int)$pdo->query("SELECT COUNT(*) FROM PRODUSE WHERE stoc = 0")->fetchColumn();
    $totalClienti = (int)$pdo->query("SELECT COUNT(*) FROM CLIENTI")->fetchColumn();

    $ultimeleComenzi = $pdo->query("
        SELECT id_comanda, client, status, metoda_plata,
               DATE_FORMAT(data_comanda, '%d.%m.%Y %H:%i') AS data_fmt
        FROM VW_COMENZI_TOTAL
        ORDER BY id_comanda DESC
        LIMIT 3
    ")->fetchAll();
?>
    <div class="info-box">
      <div class="info-row">
        <span class="info-k">Comenzi sub asteptare:</span>
        <span class="info-v <?= $comenziAsteptare > 0 ? 'warn' : '' ?>"><?= $comenziAsteptare ?></span>
      </div>
      <div class="info-row">
        <span class="info-k">Comenzi in curs de procesare:</span>
        <span class="info-v"><?= $comenziActive ?></span>
      </div>
      <div class="info-row">
        <span class="info-k">Venituri valide (fara anulate):</span>
        <span class="info-v"><?= number_format($venit, 2, '.', ' ') ?> RON</span>
      </div>
      <div class="info-row">
        <span class="info-k">Produse cu stoc critic (&le; 5 buc.):</span>
        <span class="info-v <?= $stocCritic > 0 ? 'warn' : '' ?>"><?= $stocCritic ?></span>
      </div>
      <div class="info-row">
        <span class="info-k">Produse cu stoc epuizat (0 buc.):</span>
        <span class="info-v <?= $stocZero > 0 ? 'warn' : '' ?>"><?= $stocZero ?></span>
      </div>
      <div class="info-row">
        <span class="info-k">Clienti inregistrati:</span>
        <span class="info-v"><?= $totalClienti ?></span>
      </div>
    </div>

    <h2 class="sub">Ultimele comenzi</h2>
    <table>
      <thead>
        <tr><th>#</th><th>Client</th><th>Data</th><th>Plata</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php foreach ($ultimeleComenzi as $c): ?>
          <tr>
            <td>#<?= (int)$c['id_comanda'] ?></td>
            <td><?= h($c['client']) ?></td>
            <td><?= h($c['data_fmt']) ?></td>
            <td><?= h($c['metoda_plata']) ?></td>
            <td><?= h($c['status']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

<?php else:
    $inStoc = (int)$pdo->query("SELECT COUNT(*) FROM PRODUSE WHERE stoc > 0")->fetchColumn();
    $categorii = (int)$pdo->query("SELECT COUNT(*) FROM CATEGORII")->fetchColumn();

    $recomandate = $pdo->query("
        SELECT nume_produs, nume_categorie, pret, stoc, garantie_luni, nota
        FROM VW_PRODUSE_RECOMANDATE
        ORDER BY nota DESC, id_produs ASC
        LIMIT 3
    ")->fetchAll();

    $stMele = $pdo->prepare("
        SELECT id_comanda, DATE_FORMAT(data_comanda, '%d.%m.%Y %H:%i') AS data_fmt,
               metoda_plata, status, total, produse
        FROM VW_CLIENT_COMENZI
        WHERE username = ?
        ORDER BY id_comanda DESC
    ");
    $stMele->execute([$_SESSION['user']]);
    $comenzileMele = $stMele->fetchAll();
?>
    <div class="info-box">
      <div class="info-row">
        <span class="info-k">Produse disponibile in stoc:</span>
        <span class="info-v"><?= $inStoc ?></span>
      </div>
      <div class="info-row">
        <span class="info-k">Categorii disponibile:</span>
        <span class="info-v"><?= $categorii ?></span>
      </div>
    </div>

    <h2 class="sub">Comenzile mele</h2>
    <table>
      <thead>
        <tr><th>#</th><th>Produse</th><th>Data</th><th>Plata</th><th>Total</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php if (empty($comenzileMele)): ?>
          <tr><td colspan="6">Nu ai plasat inca nicio comanda.</td></tr>
        <?php else: ?>
          <?php foreach ($comenzileMele as $cm): ?>
            <tr>
              <td>#<?= (int)$cm['id_comanda'] ?></td>
              <td><?= h($cm['produse'] ?: '-') ?></td>
              <td><?= h($cm['data_fmt']) ?></td>
              <td><?= h($cm['metoda_plata']) ?></td>
              <td><?= number_format((float)$cm['total'], 2, '.', ' ') ?> RON</td>
              <td><?= h($cm['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <h2 class="sub">Produse recomandate</h2>
    <table>
      <thead>
        <tr><th>Produs</th><th>Categorie</th><th>Pret</th><th>Stoc</th><th>Garantie</th><th>Rating</th></tr>
      </thead>
      <tbody>
        <?php foreach ($recomandate as $p): ?>
          <tr>
            <td><?= h($p['nume_produs']) ?></td>
            <td><?= h($p['nume_categorie']) ?></td>
            <td><?= number_format((float)$p['pret'], 2, '.', ' ') ?> RON</td>
            <td><?= (int)$p['stoc'] ?> buc.</td>
            <td><?= (int)$p['garantie_luni'] ?> luni</td>
            <td><?= $p['nota'] ? h($p['nota']) . ' / 5' : 'Nou' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
<?php endif;

foot();